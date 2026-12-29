/**
 * External dependencies
 */
import React from 'react';

/**
 * WordPress dependencies
 */
import { useSelect } from '@wordpress/data';
import { store as editorStore, PluginDocumentSettingPanel } from '@wordpress/editor';

/**
 * Internal dependencies
 */
import { LAYOUT_POST_TYPES } from '../../layout-post-types';
import { store } from '../../store';
import { RelationshipManager } from '../RelationshipManager';

export function RelationshipsPanel() {
	const { postId, relationships } = useSelect((select) => {
		const postId = select(editorStore).getCurrentPostId();
		const postType = select(editorStore).getCurrentPostType();
		const hasRelationships = postId && !LAYOUT_POST_TYPES.includes(postType);
		const relationships = hasRelationships ? select(store).getRelationships(postId) : null;

		return {
			postId,
			relationships,
		};
	}, []);

	if (!relationships || Object.keys(relationships).length === 0) {
		return null;
	}

	const enabledRelationships = Object.values(relationships).filter(
		(relationship) => relationship.enable_ui === true
	);

	if (enabledRelationships.length === 0) {
		return null;
	}

	return (
		<>
			{enabledRelationships.map((relationship) => (
				<PluginDocumentSettingPanel
					key={relationship.rel_key}
					name={`content-connect-relationship-${relationship.rel_key}`}
					title={relationship.labels.name}
				>
					<RelationshipManager
						postId={postId}
						relationship={relationship}
					/>
				</PluginDocumentSettingPanel>
			))}
		</>
	);
}
