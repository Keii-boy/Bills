import assert from 'node:assert/strict';
import test from 'node:test';
import { describeDeletion, formatSignedYen, formatYen } from '../../resources/js/lib/format-yen.ts';

test('displays whole-yen strings with a currency symbol and digit grouping', () => {
    assert.equal(formatYen('10000'), '¥10,000');
    assert.equal(formatYen('0'), '¥0');
    assert.equal(formatYen('-1200'), '-¥1,200');
});

test('keeps every digit when displaying an amount beyond JavaScript safe integers', () => {
    assert.equal(formatYen('9007199254740993'), '¥9,007,199,254,740,993');
});

test('shows a transaction amount with the direction of the money and every digit', () => {
    assert.equal(formatSignedYen('income', '2000'), '+¥2,000');
    assert.equal(formatSignedYen('expense', '1200'), '-¥1,200');
    assert.equal(formatSignedYen('expense', '999999999999'), '-¥999,999,999,999');
    assert.equal(formatSignedYen('income', '1'), '+¥1');
});

test('describes the balance effect of deleting a transaction with every digit', () => {
    assert.equal(describeDeletion('expense', '1200'), 'Deleting this ¥1,200 expense raises the balance by ¥1,200.');
    assert.equal(describeDeletion('income', '2000'), 'Deleting this ¥2,000 income lowers the balance by ¥2,000.');
    assert.equal(describeDeletion('expense', '999999999999'), 'Deleting this ¥999,999,999,999 expense raises the balance by ¥999,999,999,999.');
});
