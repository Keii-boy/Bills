import assert from 'node:assert/strict';
import test from 'node:test';
import { toggleSuggestion } from '../../resources/js/lib/category-setup.ts';

test('ticking adds a key once and unticking removes it', () => {
    let ticked = toggleSuggestion([], 'expense.food', true);
    assert.deepEqual(ticked, ['expense.food']);

    ticked = toggleSuggestion(ticked, 'income.salary', true);
    ticked = toggleSuggestion(ticked, 'expense.food', true);
    assert.deepEqual(ticked, ['income.salary', 'expense.food']);

    assert.deepEqual(toggleSuggestion(ticked, 'expense.food', false), ['income.salary']);
    assert.deepEqual(toggleSuggestion([], 'expense.food', false), []);
});
