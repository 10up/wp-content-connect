<?php
/**
 * Tests for QueryBlockIntegration class.
 *
 * @package TenUp\ContentConnect\Tests\QueryIntegration
 */

namespace TenUp\ContentConnect\Tests\QueryIntegration;

use TenUp\ContentConnect\QueryIntegration\QueryBlockIntegration;
use TenUp\ContentConnect\Tests\ContentConnectTestCase;
use function TenUp\ContentConnect\Helpers\get_registry;

/**
 * Test cases for QueryBlockIntegration.
 *
 * These cover the glue layer that maps Query Loop block attributes and REST
 * request params onto WP_Query arguments. The SQL those arguments generate is
 * exercised separately in RelationshipQueryTest and WP_Query_IntegrationTest.
 */
class QueryBlockIntegrationTest extends ContentConnectTestCase {

	/**
	 * The integration instance under test.
	 *
	 * @var QueryBlockIntegration
	 */
	protected $integration;

	/**
	 * The markup from the last render_query_block() call.
	 *
	 * @var string
	 */
	protected $rendered = '';

	/**
	 * Sets up the test environment.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		$this->integration = new QueryBlockIntegration();

		// rest_post_query() only applies relationship params for users who can edit posts.
		$admin_id = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
	}

	/**
	 * Cleans up the test environment.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		wp_set_current_user( 0 );

		parent::tearDown();
	}

	/**
	 * setup() should register the REST bootstrap action and the query loop filter.
	 *
	 * @return void
	 */
	public function test_setup_registers_hooks(): void {
		$this->integration->setup();

		$this->assertNotFalse(
			has_action( 'rest_api_init', array( $this->integration, 'rest_api_init' ) )
		);
		$this->assertNotFalse(
			has_filter( 'query_loop_block_query_vars', array( $this->integration, 'modify_query_loop_query' ) )
		);
		$this->assertNotFalse(
			has_filter( 'get_block_type_variations', array( $this->integration, 'add_related_variation' ) )
		);
	}

	/**
	 * The Query Loop block should expose the "Related Content" variation.
	 *
	 * @return void
	 */
	public function test_query_block_has_related_variation(): void {
		$variations = \WP_Block_Type_Registry::get_instance()->get_registered( 'core/query' )->get_variations();
		$related    = wp_list_filter( $variations, array( 'name' => 'content-connect/related' ) );

		$this->assertCount( 1, $related );

		$related = reset( $related );

		$this->assertTrue( $related['attributes']['showRelated'] );
		$this->assertFalse( $related['attributes']['query']['inherit'] );
		$this->assertTrue( $related['attributes']['query']['relatedToCurrentPost'] );
		$this->assertSame( array( 'inserter' ), $related['scope'] );
		$this->assertSame( array( 'showRelated' ), $related['isActive'] );
	}

	/**
	 * Other block types should not get the variation.
	 *
	 * @return void
	 */
	public function test_related_variation_is_only_added_to_query_block(): void {
		$variations = \WP_Block_Type_Registry::get_instance()->get_registered( 'core/paragraph' )->get_variations();

		$this->assertEmpty( wp_list_filter( $variations, array( 'name' => 'content-connect/related' ) ) );
	}

	/**
	 * rest_api_init() should register the query filter for public post types and skip attachments.
	 *
	 * @return void
	 */
	public function test_rest_api_init_registers_supported_post_types_and_skips_attachment(): void {
		$this->integration->rest_api_init();

		$this->assertNotFalse(
			has_filter( 'rest_post_query', array( $this->integration, 'rest_post_query' ) ),
			'Expected the filter to be registered for the "post" post type.'
		);
		$this->assertFalse(
			has_filter( 'rest_attachment_query', array( $this->integration, 'rest_post_query' ) ),
			'Attachments should be excluded.'
		);
	}

	/**
	 * A relationshipQuery param that is an array should populate the relationship_query arg.
	 *
	 * @return void
	 */
	public function test_rest_post_query_applies_relationship_query(): void {
		$relationship_query = array(
			array(
				'name'            => 'post_to_post_basic',
				'related_to_post' => 5,
			),
		);

		$request = $this->get_request( array( 'relationshipQuery' => $relationship_query ) );

		$args = $this->integration->rest_post_query( array(), $request );

		$this->assertSame( $relationship_query, $args['relationship_query'] );
	}

	/**
	 * A non-array relationshipQuery param should be ignored.
	 *
	 * @return void
	 */
	public function test_rest_post_query_ignores_non_array_relationship_query(): void {
		$request = $this->get_request( array( 'relationshipQuery' => 'not-an-array' ) );

		$args = $this->integration->rest_post_query( array(), $request );

		$this->assertArrayNotHasKey( 'relationship_query', $args );
	}

	/**
	 * A truthy orderByRelationship param should set orderby to "relationship".
	 *
	 * @return void
	 */
	public function test_rest_post_query_sets_orderby_when_flag_is_true(): void {
		$request = $this->get_request( array( 'orderByRelationship' => true ) );

		$args = $this->integration->rest_post_query( array(), $request );

		$this->assertSame( 'relationship', $args['orderby'] );
	}

	/**
	 * Without the orderByRelationship param, an existing orderby should be left untouched.
	 *
	 * @return void
	 */
	public function test_rest_post_query_leaves_orderby_when_flag_absent(): void {
		$request = $this->get_request( array() );

		$args = $this->integration->rest_post_query( array( 'orderby' => 'date' ), $request );

		$this->assertSame( 'date', $args['orderby'] );
	}

	/**
	 * Relationship params should be ignored for anonymous visitors.
	 *
	 * @return void
	 */
	public function test_rest_post_query_ignores_relationship_params_for_anonymous_users(): void {
		wp_set_current_user( 0 );

		$request = $this->get_request(
			array(
				'relationshipQuery'   => array(
					array(
						'name'            => 'post_to_post_basic',
						'related_to_post' => 5,
					),
				),
				'orderByRelationship' => true,
			)
		);

		$args = $this->integration->rest_post_query( array( 'post_type' => 'post' ), $request );

		$this->assertArrayNotHasKey( 'relationship_query', $args );
		$this->assertArrayNotHasKey( 'orderby', $args );
	}

	/**
	 * Relationship params should be ignored for users who cannot edit posts of the queried type.
	 *
	 * @return void
	 */
	public function test_rest_post_query_ignores_relationship_params_for_users_who_cannot_edit_posts(): void {
		$subscriber_id = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber_id );

		$request = $this->get_request(
			array(
				'relationshipQuery' => array(
					array(
						'name'            => 'post_to_post_basic',
						'related_to_post' => 5,
					),
				),
			)
		);

		$args = $this->integration->rest_post_query( array( 'post_type' => 'post' ), $request );

		$this->assertArrayNotHasKey( 'relationship_query', $args );
	}

	/**
	 * The tenup_content_connect_rest_relationship_query_allowed filter can allow anonymous visitors.
	 *
	 * @return void
	 */
	public function test_relationship_query_allowed_filter_can_allow_anonymous_users(): void {
		wp_set_current_user( 0 );
		add_filter( 'tenup_content_connect_rest_relationship_query_allowed', '__return_true' );

		$relationship_query = array(
			array(
				'name'            => 'post_to_post_basic',
				'related_to_post' => 5,
			),
		);

		$request = $this->get_request( array( 'relationshipQuery' => $relationship_query ) );

		$args = $this->integration->rest_post_query( array( 'post_type' => 'post' ), $request );

		remove_filter( 'tenup_content_connect_rest_relationship_query_allowed', '__return_true' );

		$this->assertSame( $relationship_query, $args['relationship_query'] );
	}

	/**
	 * The filter should not run when the request carries no relationship params.
	 *
	 * @return void
	 */
	public function test_relationship_query_allowed_filter_skipped_without_relationship_params(): void {
		$filter = new \MockAction();
		add_filter( 'tenup_content_connect_rest_relationship_query_allowed', array( $filter, 'filter' ) );

		$this->integration->rest_post_query( array( 'post_type' => 'post' ), $this->get_request( array() ) );

		remove_filter( 'tenup_content_connect_rest_relationship_query_allowed', array( $filter, 'filter' ) );

		$this->assertSame( 0, $filter->get_call_count() );
	}

	/**
	 * The block's own query context should drive the relationship_query arg.
	 *
	 * @return void
	 */
	public function test_modify_query_loop_query_applies_from_block_context(): void {
		$relationship_query = array(
			array(
				'name'            => 'post_to_post_basic',
				'related_to_post' => 5,
			),
		);

		$block = $this->get_block(
			array(
				'relationshipQuery'   => $relationship_query,
				'orderByRelationship' => true,
			)
		);

		$args = $this->integration->modify_query_loop_query( array(), $block );

		$this->assertSame( $relationship_query, $args['relationship_query'] );
		$this->assertSame( 'relationship', $args['orderby'] );
	}

	/**
	 * A non-array relationshipQuery in block context should be ignored.
	 *
	 * @return void
	 */
	public function test_modify_query_loop_query_ignores_non_array_relationship_query(): void {
		$block = $this->get_block( array( 'relationshipQuery' => 'not-an-array' ) );

		$args = $this->integration->modify_query_loop_query( array(), $block );

		$this->assertArrayNotHasKey( 'relationship_query', $args );
	}

	/**
	 * A block without a query context should return the args unchanged.
	 *
	 * @return void
	 */
	public function test_modify_query_loop_query_without_context_returns_args_unchanged(): void {
		$block = (object) array( 'context' => array() );

		$original = array( 'post_type' => 'post' );
		$args     = $this->integration->modify_query_loop_query( $original, $block );

		$this->assertSame( $original, $args );
	}

	/**
	 * The variation should list a post type that the edited post can be related to.
	 *
	 * @return void
	 */
	public function test_related_variation_defaults_to_a_related_post_type(): void {
		register_post_type( 'cc_source', array( 'public' => true ) );
		register_post_type( 'cc_target', array( 'public' => true ) );
		get_registry()->define_post_to_post( 'cc_source', 'cc_target', 'default-type' );

		$post_id = self::factory()->post->create( array( 'post_type' => 'cc_source' ) );

		$this->assertSame( 'cc_target', $this->get_editor_variation( $post_id )['attributes']['query']['postType'] );
	}

	/**
	 * Editors that do not load the relationship panel should not get the variation.
	 *
	 * @return void
	 */
	public function test_related_variation_is_not_added_for_post_types_without_relationships(): void {
		$post_id = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$this->assertNull( $this->get_editor_variation( $post_id ) );
	}

	/**
	 * The loop should list the posts related to the post being viewed, and ignore the stored source post.
	 *
	 * @return void
	 */
	public function test_related_to_current_post_uses_the_viewed_post(): void {
		$this->add_post_relations();

		$query = array(
			'relatedToCurrentPost' => true,
			'relationshipQuery'    => array(
				array(
					'name'            => 'complex',
					'related_to_post' => 2,
				),
			),
		);

		$this->go_to( '/?p=1' );
		$this->assertSame( array( 3, 4 ), $this->render_query_block( $query ) );

		$this->go_to( '/?p=3' );
		$this->assertSame( array( 1 ), $this->render_query_block( $query ) );
	}

	/**
	 * The flag alone should be enough, since blocks can be written outside the editor.
	 *
	 * @return void
	 */
	public function test_related_to_current_post_works_without_a_relationship_query(): void {
		$this->add_post_relations();
		$this->go_to( '/?p=1' );

		$this->assertSame( array( 2, 3 ), $this->render_query_block( array( 'relatedToCurrentPost' => true ) ) );
	}

	/**
	 * Posts without related posts or relationships should give an empty loop.
	 *
	 * @return void
	 */
	public function test_related_to_current_post_lists_nothing_without_a_match(): void {
		$this->add_post_relations();

		$this->go_to( '/?p=5' );
		$this->assertSame( array(), $this->render_query_block( array( 'relatedToCurrentPost' => true ) ) );
		$this->assertStringContainsString( 'Nothing related', $this->rendered );

		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( "/?page_id={$page_id}" );
		$this->assertSame( array(), $this->render_query_block( array( 'relatedToCurrentPost' => true ) ) );
	}

	/**
	 * Outside of an archive's loop there is no post being viewed.
	 *
	 * @return void
	 */
	public function test_related_to_current_post_lists_nothing_outside_the_archive_loop(): void {
		$this->add_post_relations();
		$this->go_to( '/' );

		$GLOBALS['wp_query']->posts = array( get_post( 1 ) );
		$GLOBALS['wp_query']->post  = get_post( 1 );
		$GLOBALS['post']            = get_post( 1 );

		$this->assertSame( array(), $this->render_query_block( array( 'relatedToCurrentPost' => true ) ) );

		$GLOBALS['wp_query']->in_the_loop = true;

		$this->assertSame( array( 2, 3 ), $this->render_query_block( array( 'relatedToCurrentPost' => true ) ) );
	}

	/**
	 * Sticky posts should only be listed when they are related.
	 *
	 * @return void
	 */
	public function test_related_loop_does_not_add_sticky_posts(): void {
		$this->add_post_relations();
		stick_post( 7 );
		$this->go_to( '/?p=1' );

		$this->assertSame( array( 2, 3 ), $this->render_query_block( array( 'relatedToCurrentPost' => true ) ) );
	}

	/**
	 * A fixed source post should be used on every post, and an unknown one should give an empty loop.
	 *
	 * @return void
	 */
	public function test_fixed_source_post(): void {
		$this->add_post_relations();
		$this->go_to( '/?p=5' );

		$segment = array(
			'name'            => 'basic',
			'related_to_post' => 1,
		);

		$this->assertSame( array( 2, 3 ), $this->render_query_block( array( 'relationshipQuery' => array( $segment ) ) ) );

		$segment['related_to_post'] = 999999;

		$this->assertSame( array(), $this->render_query_block( array( 'relationshipQuery' => array( $segment ) ) ) );
	}

	/**
	 * Sortable relationships should keep their order unless the block turns it off.
	 *
	 * @return void
	 */
	public function test_related_to_current_post_orders_sortable_relationships(): void {
		get_registry()->define_post_to_post( 'post', 'post', 'sorted', array( 'from' => array( 'sortable' => true ) ) );
		$this->go_to( '/?p=1' );

		$query = array(
			'relatedToCurrentPost' => true,
			'relationshipQuery'    => array( array( 'name' => 'sorted' ) ),
		);

		$args = $this->integration->modify_query_loop_query( array( 'post_type' => 'post' ), $this->get_block( $query ) );
		$this->assertSame( 'sorted', $args['relationship_query'][0]['name'] );
		$this->assertSame( 'relationship', $args['orderby'] );

		$query['orderByRelationship'] = false;

		$args = $this->integration->modify_query_loop_query( array( 'post_type' => 'post' ), $this->get_block( $query ) );
		$this->assertArrayNotHasKey( 'orderby', $args );
	}

	/**
	 * Gets the variation as the editor of the given post gets it.
	 *
	 * @param int $post_id The post ID.
	 * @return array|null The variation, or null when it is not available.
	 */
	private function get_editor_variation( $post_id ) {
		set_current_screen( 'post' );
		$GLOBALS['post'] = get_post( $post_id );

		$variations = \WP_Block_Type_Registry::get_instance()->get_registered( 'core/query' )->get_variations();

		set_current_screen( 'front' );
		unset( $GLOBALS['post'], $GLOBALS['current_screen'] );

		$related = wp_list_filter( $variations, array( 'name' => 'content-connect/related' ) );

		return $related ? reset( $related ) : null;
	}

	/**
	 * Renders a Query Loop block and gets the IDs of the listed posts.
	 *
	 * @param array $query Values to add to the block's query attribute.
	 * @return int[] Sorted post IDs.
	 */
	private function render_query_block( $query ) {
		$attributes = array(
			'query' => array_merge(
				array(
					'perPage'  => 20,
					'postType' => 'post',
					'inherit'  => false,
				),
				$query
			),
		);

		$this->rendered = do_blocks(
			'<!-- wp:query ' . wp_json_encode( $attributes ) . ' --><div class="wp-block-query">'
			. '<!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template -->'
			. '<!-- wp:query-no-results --><!-- wp:paragraph --><p>Nothing related</p><!-- /wp:paragraph --><!-- /wp:query-no-results -->'
			. '</div><!-- /wp:query -->'
		);

		preg_match_all( '/wp-block-post post-(\d+)/', $this->rendered, $matches );

		$ids = array_map( 'intval', $matches[1] );
		sort( $ids );

		return $ids;
	}

	/**
	 * Builds a WP_REST_Request populated with the given params.
	 *
	 * @param array $params The request params.
	 * @return \WP_REST_Request
	 */
	private function get_request( $params ) {
		$request = new \WP_REST_Request();

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $request;
	}

	/**
	 * Builds a lightweight stand-in for the WP_Block passed to the
	 * query_loop_block_query_vars filter, exposing only the query context the
	 * integration reads.
	 *
	 * @param array $query_context The value stored under context['query'].
	 * @return object
	 */
	private function get_block( $query_context ) {
		return (object) array(
			'context' => array(
				'query' => $query_context,
			),
		);
	}
}
