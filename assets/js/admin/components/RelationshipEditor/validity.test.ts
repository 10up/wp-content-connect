/**
 * @jest-environment node
 */
import { FormValues } from '../../types';
import { emptyFormValues } from '../../utils/records';
import { getFields, getSections, withChosenPostTypes } from './fields';
import { getFormValidity } from './validity';

// The custom controls render components that need a browser; validation doesn't use them.
jest.mock('./NameControl', () => ({ NameControl: () => null }));
jest.mock('./PostTypesControl', () => ({ PostTypesControl: () => null }));

const postTypes = [
	{ value: 'car', label: 'Cars' },
	{ value: 'tire', label: 'Tires' },
];

const valid: FormValues = {
	...emptyFormValues(),
	title: 'Cars and tires',
	rel_name: 'car-tires',
	rel_from: 'car',
	rel_to: ['tire'],
};

const invalidFields = (edits: Partial<FormValues>) => {
	const values = { ...valid, ...edits };
	const ids = getSections(values.rel_type, false).flatMap((section) => section.fields);

	return Object.keys(getFormValidity(values, getFields(postTypes), ids) ?? {});
};

describe('getFormValidity', () => {
	it('accepts a complete relationship', () => {
		expect(invalidFields({})).toEqual([]);
	});

	it('requires a label that is more than spaces', () => {
		expect(invalidFields({ title: '   ' })).toEqual(['title']);
	});

	it('checks maximum items only while its panel shows', () => {
		expect(invalidFields({ from_max_items: 0 })).toEqual(['from_max_items']);
		expect(invalidFields({ from_max_items: 0, from_enable_ui: false })).toEqual([]);
		expect(invalidFields({ to_max_items: 0, to_enable_ui: true })).toEqual(['to_max_items']);
		expect(invalidFields({ to_max_items: 0, to_enable_ui: false })).toEqual([]);
	});

	it('requires related post types only for post-to-post', () => {
		expect(invalidFields({ rel_to: [] })).toEqual(['rel_to']);
		expect(invalidFields({ rel_to: [], rel_type: 'post-to-user' })).toEqual([]);
	});
});

describe('withChosenPostTypes', () => {
	it('adds chosen post types the list leaves out', () => {
		expect(
			withChosenPostTypes(postTypes, { rel_from: 'attachment', rel_to: ['tire'] }),
		).toEqual([...postTypes, { value: 'attachment', label: 'attachment' }]);
	});

	it('ignores an empty choice', () => {
		expect(withChosenPostTypes(postTypes, { rel_from: '', rel_to: [] })).toEqual(postTypes);
	});
});
