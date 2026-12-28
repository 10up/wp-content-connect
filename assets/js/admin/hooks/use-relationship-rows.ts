/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { useEntityRecords } from '@wordpress/core-data';
import { useEffect, useMemo, useState } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { CodeRelationship, CustomRelationshipRecord, Row } from '../types';
import { codeToRow, recordToRow } from '../utils/records';
import { RELATIONSHIP_POST_TYPE } from './use-post-type-elements';

const CUSTOM_RELATIONSHIPS_QUERY = {
	// Every status that holds a relationship key, so none is hidden from the list.
	status: 'publish,future,draft,pending,private',
	per_page: -1,
	context: 'edit',
};

const requestCodeRelationships = async (): Promise<CodeRelationship[]> => {
	const responses = await Promise.all(
		['post-to-post', 'post-to-user'].map((relType) =>
			apiFetch<Record<string, CodeRelationship>>({
				path: `/content-connect/v2/relationships?rel_type=${relType}`,
			}),
		),
	);

	return responses
		.flatMap((response) => Object.values(response ?? {}))
		.filter((relationship) => relationship.source === 'code');
};

let codeRelationshipsRequest: Promise<CodeRelationship[]> | null = null;

/**
 * Fetches the relationships registered from code for both relationship types.
 *
 * They only change on a page load, so the request is shared by every caller.
 */
const fetchCodeRelationships = (): Promise<CodeRelationship[]> => {
	codeRelationshipsRequest ??= requestCodeRelationships();

	return codeRelationshipsRequest;
};

/**
 * Returns every relationship as a list row: custom relationships first, then
 * the ones registered from code.
 */
export function useRelationshipRows(): { isLoading: boolean; hasError: boolean; rows: Row[] } {
	const { records, hasResolved } = useEntityRecords<CustomRelationshipRecord>(
		'postType',
		RELATIONSHIP_POST_TYPE,
		CUSTOM_RELATIONSHIPS_QUERY,
	);

	const [codeRelationships, setCodeRelationships] = useState<CodeRelationship[] | null>(null);
	const [hasCodeError, setHasCodeError] = useState(false);

	useEffect(() => {
		fetchCodeRelationships()
			.then(setCodeRelationships)
			.catch(() => {
				// A failed request is not kept, so the next caller tries again.
				codeRelationshipsRequest = null;
				setHasCodeError(true);
				setCodeRelationships([]);
			});
	}, []);

	const rows = useMemo(
		() => [...(records ?? []).map(recordToRow), ...(codeRelationships ?? []).map(codeToRow)],
		[records, codeRelationships],
	);

	// A failed request resolves without records; an empty list resolves with an empty array.
	const hasRecordsError = hasResolved && !records;

	return {
		isLoading: !hasResolved || codeRelationships === null,
		hasError: hasCodeError || hasRecordsError,
		rows,
	};
}
