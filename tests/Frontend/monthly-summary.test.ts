import assert from 'node:assert/strict';
import test from 'node:test';
import { barWidth, categoryLabel, netSign } from '../../resources/js/lib/monthly-summary.ts';

test('a bar is as wide as its share, with a visible minimum and never past full width', () => {
    assert.equal(barWidth(1000), '100%');
    assert.equal(barWidth(264), '26.4%');
    assert.equal(barWidth(5), '0.5%');
    assert.equal(barWidth(0), '0.5%');
    assert.equal(barWidth(-3), '0.5%');
    assert.equal(barWidth(1500), '100%');
    assert.equal(barWidth(Number.NaN), '0.5%');
});

test('only a positive net gets a plus sign, including amounts beyond the JavaScript safe integer range', () => {
    assert.equal(netSign('800'), '+');
    assert.equal(netSign('9007199254740993'), '+');
    assert.equal(netSign('0'), '');
    assert.equal(netSign('-1200'), '');
    assert.equal(netSign('-9007199254740993'), '');
});

test('a category row is named, marked archived, or shown as No category', () => {
    assert.equal(categoryLabel({ name: 'Food', archived: false }), 'Food');
    assert.equal(categoryLabel({ name: 'Old hobby', archived: true }), 'Old hobby (archived)');
    assert.equal(categoryLabel({ name: null, archived: false }), 'No category');
});
