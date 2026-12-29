/**
 * @jest-environment node
 */
import { discardChangesAnd, setUnsavedChanges } from './unsaved-changes';

const confirm = jest.fn();

beforeEach(() => {
	confirm.mockReset();
	(globalThis as unknown as { window: unknown }).window = {
		confirm,
		addEventListener: jest.fn(),
		removeEventListener: jest.fn(),
	};
	setUnsavedChanges(false);
});

describe('discardChangesAnd', () => {
	it('runs the action without asking when nothing is unsaved', () => {
		const action = jest.fn();
		discardChangesAnd(action);

		expect(confirm).not.toHaveBeenCalled();
		expect(action).toHaveBeenCalledTimes(1);
	});

	it('keeps the editor when discarding is declined', () => {
		const action = jest.fn();
		confirm.mockReturnValue(false);
		setUnsavedChanges(true);
		discardChangesAnd(action);

		expect(action).not.toHaveBeenCalled();
	});

	it('asks once when discarding is accepted', () => {
		const action = jest.fn();
		confirm.mockReturnValue(true);
		setUnsavedChanges(true);
		discardChangesAnd(action);
		discardChangesAnd(action);

		expect(confirm).toHaveBeenCalledTimes(1);
		expect(action).toHaveBeenCalledTimes(2);
	});
});
