/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';
import type { Field, FormValidity } from '@wordpress/dataviews/wp';

/**
 * Internal dependencies
 */
import { FormValues } from '../../types';

const isEmpty = (value: unknown) =>
	value === undefined || value === null || (typeof value === 'string' && value.trim() === '');

/**
 * Validates the visible fields of the form, from the current values alone.
 *
 * `useFormValidity` validates a field again only when its own value changes, so
 * it misses rules and visibility that depend on another field.
 *
 * @return The invalid fields, or undefined when the form is valid.
 */
export const getFormValidity = (
	values: FormValues,
	fields: Field<FormValues>[],
	fieldIds: string[],
): FormValidity => {
	const validity: NonNullable<FormValidity> = {};

	fields.forEach((field) => {
		if (!fieldIds.includes(field.id) || (field.isVisible && !field.isVisible(values))) {
			return;
		}

		if (field.isValid?.required && isEmpty(values[field.id as keyof FormValues])) {
			validity[field.id] = {
				required: {
					type: 'invalid',
					message: __('This field is required.', 'wp-content-connect'),
				},
			};
			return;
		}

		const custom = field.isValid?.custom as ((item: FormValues) => string | null) | undefined;
		const message = custom?.(values);

		if (message) {
			validity[field.id] = { custom: { type: 'invalid', message } };
		}
	});

	return Object.keys(validity).length > 0 ? validity : undefined;
};
