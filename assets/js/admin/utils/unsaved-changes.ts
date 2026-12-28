/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

// The list and the editor can render in separate React trees, so the state lives outside them.
let hasUnsavedChanges = false;

const onBeforeUnload = (event: BeforeUnloadEvent) => {
	event.preventDefault();
};

/**
 * Records whether the open editor has unsaved changes, and warns before the
 * page unloads while it does.
 */
export const setUnsavedChanges = (isUnsaved: boolean) => {
	if (isUnsaved === hasUnsavedChanges) {
		return;
	}

	hasUnsavedChanges = isUnsaved;

	if (isUnsaved) {
		window.addEventListener('beforeunload', onBeforeUnload);
	} else {
		window.removeEventListener('beforeunload', onBeforeUnload);
	}
};

/**
 * Runs an action that closes or replaces the editor, asking first when it has
 * unsaved changes.
 */
export const discardChangesAnd = (action: () => void) => {
	if (
		hasUnsavedChanges &&
		// eslint-disable-next-line no-alert
		!window.confirm(__('Discard unsaved changes?', 'wp-content-connect'))
	) {
		return;
	}

	setUnsavedChanges(false);
	action();
};
