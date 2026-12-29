/* eslint-disable @wordpress/no-unsafe-wp-apis */
/* eslint-disable import/no-extraneous-dependencies */
/* eslint-disable import/extensions */
/**
 * External dependencies
 */
import { ContentPicker } from '@10up/block-components/components/content-picker';
import { registerBlockExtension } from '@10up/block-components/api/register-block-extension';

/**
 * WordPress dependencies
 */
import {
	ToggleControl,
	Notice,
	SelectControl,
	BaseControl,
	__experimentalVStack as VStack,
	__experimentalToolsPanel as ToolsPanel,
	__experimentalToolsPanelItem as ToolsPanelItem,
} from '@wordpress/components';
import { InspectorControls } from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { store as coreStore } from '@wordpress/core-data';
import { store as editorStore } from '@wordpress/editor';
import { useMemo, useEffect, useRef } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { LAYOUT_POST_TYPES } from '../layout-post-types';
import { store } from '../store';

const BlockEdit = ({ setAttributes, attributes }) => {
	const { query, showRelated, relationshipKey, sourcePost, orderByRelationship } = attributes;
	const { postType: queriedPostType } = query;
	const sourcePostId = sourcePost?.[0]?.id;

	const { postTypes, relationships, hasRelationships, hasMultipleRelationships, sourceId, isResolved } =
		useSelect(
			(select) => {
				const { getPostTypes } = select(coreStore);
				const excludedPostTypes = ['attachment'];
				const filteredPostTypes = getPostTypes({ per_page: -1 })?.filter(
					({ viewable, slug }) => viewable && !excludedPostTypes.includes(slug),
				);

				const { getCurrentPostId, getCurrentPostType } = select(editorStore);
				const isLayout = LAYOUT_POST_TYPES.includes(getCurrentPostType());
				const sourceId = sourcePostId || (isLayout ? null : getCurrentPostId()) || null;

				const { getRelationships, hasFinishedResolution, hasResolutionFailed } =
					select(store);
				const postRelationships = sourceId ? getRelationships(sourceId) : {};
				const isResolved =
					!sourceId ||
					(hasFinishedResolution('getRelationships', [sourceId]) &&
						!hasResolutionFailed('getRelationships', [sourceId]));
				const filteredRelationships = Object.values(postRelationships).filter(
					(relationship) =>
						Array.isArray(relationship.post_type) &&
						relationship.post_type.includes(queriedPostType),
				);

				return {
					postTypes: filteredPostTypes,
					relationships: filteredRelationships,
					hasRelationships: filteredRelationships.length > 0,
					hasMultipleRelationships: filteredRelationships.length > 1,
					sourceId,
					isResolved,
				};
			},
			[queriedPostType, sourcePostId],
		);

	const postTypesSlugs = useMemo(() => (postTypes || []).map(({ slug }) => slug), [postTypes]);

	const relationshipsOptions = useMemo(
		() =>
			relationships.map((relationship) => ({
				value: relationship.rel_key,
				label: relationship.labels.name,
			})),
		[relationships],
	);

	const selectedRelationshipKey = useMemo(
		() =>
			relationshipKey && relationships.some((rel) => rel.rel_key === relationshipKey)
				? relationshipKey
				: relationships[0]?.rel_key,
		[relationshipKey, relationships],
	);

	const selectedRelationship = useMemo(
		() =>
			relationships.find((relationship) => relationship.rel_key === selectedRelationshipKey),
		[relationships, selectedRelationshipKey],
	);

	const lastQueryRef = useRef(query);

	const updatedQuery = useMemo(() => {
		if (!showRelated) {
			const {
				relationshipQuery,
				orderByRelationship,
				relatedToCurrentPost,
				...cleanQuery
			} = query;
			return cleanQuery;
		}

		if (!isResolved) {
			return query;
		}

		const newQuery = { ...query };

		// The server replaces the source post with the post being viewed.
		if (sourcePostId) {
			delete newQuery.relatedToCurrentPost;
		} else {
			newQuery.relatedToCurrentPost = true;
		}

		if (sourceId) {
			// An empty name matches no relationship, so the loop lists nothing.
			newQuery.orderByRelationship =
				(orderByRelationship ?? true) && !!selectedRelationship?.sortable;
			newQuery.relationshipQuery = [
				{
					name: selectedRelationship?.rel_name ?? '',
					related_to_post: sourceId,
				},
			];
		} else {
			delete newQuery.orderByRelationship;
			delete newQuery.relationshipQuery;
		}

		return newQuery;
	}, [
		query,
		showRelated,
		orderByRelationship,
		selectedRelationship,
		sourcePostId,
		sourceId,
		isResolved,
	]);

	useEffect(() => {
		if (JSON.stringify(lastQueryRef.current) !== JSON.stringify(updatedQuery)) {
			setAttributes({ query: updatedQuery });
			lastQueryRef.current = updatedQuery;
		}
	}, [updatedQuery, setAttributes]);

	const relationshipsControlLabel = __('Relationship', 'tenup-content-connect');
	const relationshipsControlHelp = __(
		'Select a relationship to determine how related entities are retrieved.',
		'tenup-content-connect',
	);
	const sourcePostControlHelp = __(
		'Choose the post from which related entities will be pulled. Defaults to the current post.',
		'tenup-content-connect',
	);

	const resetAll = () => {
		setAttributes({
			showRelated: false,
			sourcePost: undefined,
			relationshipKey: undefined,
			orderByRelationship: undefined,
		});
	};

	const onShowRelatedChange = (value) => {
		if (!value) {
			resetAll();
		} else {
			// An inherited query ignores the block's own query, relationships included.
			setAttributes({ showRelated: value, query: { ...query, inherit: false } });
		}
	};

	const onSourcePostChange = (ids) => {
		setAttributes({ sourcePost: ids.length ? ids : undefined });
	};

	const onRelationshipChange = (value) => {
		setAttributes({ relationshipKey: value });
	};

	const onOrderByRelationshipChange = (value) => {
		setAttributes({ orderByRelationship: value });
	};

	return (
		<InspectorControls>
			<ToolsPanel label={__('Related', 'tenup-content-connect')} resetAll={resetAll}>
				<ToolsPanelItem
					hasValue={() => !!showRelated}
					label={__('Related entities', 'tenup-content-connect')}
					onDeselect={() => resetAll()}
					isShownByDefault
				>
					<VStack spacing={4}>
						<ToggleControl
							label={__('Only show related entities', 'tenup-content-connect')}
							checked={showRelated}
							onChange={onShowRelatedChange}
							help={__(
								'Show only posts related to the current post, or to the source post if one is selected.',
								'tenup-content-connect',
							)}
						/>
						{showRelated && !sourceId && (
							<Notice spokenMessage={null} status="info" isDismissible={false}>
								{__(
									'The related posts depend on the post being viewed. This preview lists all posts of the selected type.',
									'tenup-content-connect',
								)}
							</Notice>
						)}
						{showRelated && sourceId && isResolved && !hasRelationships && (
							<Notice spokenMessage={null} status="warning" isDismissible={false}>
								{__(
									'No relationships exist for the selected post type or post, so nothing is listed. Try selecting a different post or post type.',
									'tenup-content-connect',
								)}
							</Notice>
						)}
					</VStack>
				</ToolsPanelItem>
				{showRelated && (
					<ToolsPanelItem
						hasValue={() => !!sourcePost}
						label={__('Source post', 'tenup-content-connect')}
						onDeselect={() => setAttributes({ sourcePost: undefined })}
						isShownByDefault
					>
						<BaseControl help={sourcePostControlHelp}>
							<ContentPicker
								onPickChange={onSourcePostChange}
								mode="post"
								content={sourcePost}
								contentTypes={postTypesSlugs}
								maxContentItems={1}
								singlePickedLabel={__('Selected post:', 'tenup-content-connect')}
							/>
						</BaseControl>
					</ToolsPanelItem>
				)}
				{showRelated && hasMultipleRelationships && (
					<ToolsPanelItem
						hasValue={() => !!relationshipKey}
						label={__('Relationship', 'tenup-content-connect')}
						onDeselect={() => setAttributes({ relationshipKey: undefined })}
						isShownByDefault
					>
						<SelectControl
							options={relationshipsOptions}
							value={relationshipKey}
							label={relationshipsControlLabel}
							onChange={onRelationshipChange}
							help={relationshipsControlHelp}
							__nextHasNoMarginBottom
							__next40pxDefaultSize
						/>
					</ToolsPanelItem>
				)}
				{showRelated && selectedRelationship?.sortable && (
					<ToolsPanelItem
						hasValue={() => orderByRelationship !== undefined}
						label={__('Order by relationship', 'tenup-content-connect')}
						onDeselect={() => setAttributes({ orderByRelationship: undefined })}
					>
						<ToggleControl
							__nextHasNoMarginBottom
							label={__('Order by relationship', 'tenup-content-connect')}
							checked={orderByRelationship ?? true}
							onChange={onOrderByRelationshipChange}
							help={__(
								'If enabled, the order of the posts will be determined by the selected relationship. This supersedes any other ordering.',
								'tenup-content-connect',
							)}
						/>
					</ToolsPanelItem>
				)}
			</ToolsPanel>
		</InspectorControls>
	);
};

registerBlockExtension('core/query', {
	extensionName: 'content-connect',
	attributes: {
		showRelated: {
			type: 'boolean',
			default: false,
		},
		sourcePost: {
			type: 'array',
		},
		relationshipKey: {
			type: 'string',
		},
		orderByRelationship: {
			type: 'boolean',
		},
	},
	classNameGenerator: () => '',
	Edit: BlockEdit,
});
