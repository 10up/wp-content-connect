import { test, expect, TIMEOUTS } from '../fixtures/content-connect';

/**
 * Query Loop (core/query) relationship support.
 *
 * The seeded data wires University 1 to Course 1 and Course 2 (and to nothing
 * else); Course 3 belongs to University 3. So a Query Loop that queries the
 * `course` post type and is filtered to University 1's related entities must
 * show Course 1 and Course 2 while excluding the unrelated Course 3.
 *
 * These specs edit University 1 directly, which makes it the default source
 * post for the block extension (currentPostId), so no source-post picker
 * interaction is required. Nothing is saved: each test reloads a clean editor.
 */
test.describe('Query Loop relationship support', () => {
	const RELATED_TOGGLE = 'Only show related entities';

	/**
	 * Inserts a Query Loop that lists courses, with a Post Template + Post Title
	 * so the previewed posts render their titles in the editor canvas.
	 */
	async function insertCourseQueryLoop(editor: any): Promise<void> {
		await editor.insertBlock({
			name: 'core/query',
			attributes: {
				query: {
					perPage: 10,
					offset: 0,
					postType: 'course',
					order: 'asc',
					orderBy: 'title',
					inherit: false,
				},
			},
			innerBlocks: [
				{
					name: 'core/post-template',
					innerBlocks: [{ name: 'core/post-title' }],
				},
			],
		});
	}

	test('filters the Query Loop preview to related posts', async ({
		admin,
		editor,
		page,
		testData,
	}) => {
		await admin.editPost(testData.posts.university[0]);

		await insertCourseQueryLoop(editor);
		await editor.openDocumentSettingsSidebar();

		// Unfiltered: the unrelated Course 3 is present in the preview.
		await expect(
			editor.canvas.getByText('Course 3', { exact: true }).first()
		).toBeVisible({ timeout: TIMEOUTS.PANEL_VISIBLE });

		// Enable relationship filtering (default source post is University 1).
		await page.getByLabel(RELATED_TOGGLE).check();

		// Related courses remain visible.
		await expect(
			editor.canvas.getByText('Course 1', { exact: true }).first()
		).toBeVisible({ timeout: TIMEOUTS.PANEL_VISIBLE });
		await expect(
			editor.canvas.getByText('Course 2', { exact: true }).first()
		).toBeVisible({ timeout: TIMEOUTS.PANEL_VISIBLE });

		// The unrelated course is filtered out.
		await expect(
			editor.canvas.getByText('Course 3', { exact: true })
		).toHaveCount(0, { timeout: TIMEOUTS.PANEL_VISIBLE });
	});

	test('restores the full list when relationship filtering is disabled', async ({
		admin,
		editor,
		page,
		testData,
	}) => {
		await admin.editPost(testData.posts.university[0]);

		await insertCourseQueryLoop(editor);
		await editor.openDocumentSettingsSidebar();

		const relatedToggle = page.getByLabel(RELATED_TOGGLE);

		// Turn filtering on, confirm the unrelated course is gone.
		await relatedToggle.check();
		await expect(
			editor.canvas.getByText('Course 3', { exact: true })
		).toHaveCount(0, { timeout: TIMEOUTS.PANEL_VISIBLE });

		// Turn filtering off, the unrelated course comes back.
		await relatedToggle.uncheck();
		await expect(
			editor.canvas.getByText('Course 3', { exact: true }).first()
		).toBeVisible({ timeout: TIMEOUTS.PANEL_VISIBLE });
	});

	/**
	 * Inserts the "Related Content" variation from the block inserter.
	 */
	async function insertRelatedContent(page: any): Promise<void> {
		await page.getByRole('button', { name: 'Block Inserter', exact: true }).click();
		await page.getByRole('searchbox', { name: 'Search' }).fill('Related Content');
		await page.getByRole('option', { name: 'Related Content', exact: true }).click();
	}

	test('lists related posts when the Related Content variation is inserted', async ({
		admin,
		editor,
		page,
		testData,
	}) => {
		await admin.editPost(testData.posts.university[0]);
		await insertRelatedContent(page);

		await expect
			.poll(async () => (await editor.getBlocks()).at(-1)?.attributes.query, {
				timeout: TIMEOUTS.PANEL_VISIBLE,
			})
			.toMatchObject({
				relatedToCurrentPost: true,
				relationshipQuery: [
					{
						name: expect.stringMatching(/.+/),
						related_to_post: testData.posts.university[0],
					},
				],
			});

		const block = (await editor.getBlocks()).at(-1);
		expect(block?.attributes.query.postType).not.toBe('post');
		expect(block?.innerBlocks.map(({ name }: any) => name)).toEqual([
			'core/post-template',
			'core/query-no-results',
		]);
	});

	test('does not offer Related Content for post types without relationships', async ({
		admin,
		page,
	}) => {
		await admin.createNewPost({ postType: 'page' });

		const names = await page.evaluate(() =>
			(window as any).wp.blocks
				.getBlockVariations('core/query')
				.map(({ name }: { name: string }) => name)
		);

		expect(names).not.toContain('content-connect/related');
	});

	test('uses the post being viewed on the front end', async ({
		page,
		requestUtils,
		testData,
	}) => {
		const [first, , third] = testData.posts.university;
		const content =
			'<!-- wp:query {"query":{"perPage":10,"postType":"course","inherit":false,"relatedToCurrentPost":true},"showRelated":true} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --></div><!-- /wp:query -->';
		const setContent = (id: number, value: string) =>
			requestUtils.rest<{ slug: string }>({
				method: 'POST',
				path: `/wp/v2/university/${id}`,
				data: { content: value },
			});

		const [firstPost, thirdPost] = await Promise.all([
			setContent(first, content),
			setContent(third, content),
		]);

		try {
			// The theme can add its own Query Loops outside of the post content.
			const titles = page.locator('.entry-content .wp-block-query .wp-block-post-title');

			// These URLs work with every permalink structure and without rewrite rules.
			await page.goto(`/?university=${firstPost.slug}`);
			await expect(titles).toHaveCount(2);
			expect((await titles.allTextContents()).sort()).toEqual(['Course 1', 'Course 2']);

			await page.goto(`/?university=${thirdPost.slug}`);
			await expect(titles).toHaveText(['Course 3']);
		} finally {
			await Promise.all([setContent(first, ''), setContent(third, '')]);
		}
	});
});
