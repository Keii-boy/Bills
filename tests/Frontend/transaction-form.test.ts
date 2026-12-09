import assert from 'node:assert/strict';
import test from 'node:test';
import { createIdempotencyKey, initialTransactionForm } from '../../resources/js/lib/transaction-form.ts';

const UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

test('a new form starts as an expense on the given date with an empty string amount', () => {
    const form = initialTransactionForm('2026-12-09', () => 'synthetic-key');

    assert.deepEqual(form, {
        type: 'expense',
        amount: '',
        transaction_date: '2026-12-09',
        note: '',
        idempotency_key: 'synthetic-key',
    });
    assert.equal(typeof form.amount, 'string');
});

test('each opened form asks for exactly one submission key', () => {
    let calls = 0;
    const form = initialTransactionForm('2026-12-09', () => `synthetic-key-${++calls}`);

    assert.equal(calls, 1);
    assert.equal(form.idempotency_key, 'synthetic-key-1');
    assert.equal(initialTransactionForm('2026-12-09', () => `synthetic-key-${++calls}`).idempotency_key, 'synthetic-key-2');
});

test('the default key is a fresh random version 4 UUID', () => {
    const first = initialTransactionForm('2026-12-09').idempotency_key;
    const second = initialTransactionForm('2026-12-09').idempotency_key;

    assert.match(first, UUID_V4);
    assert.match(second, UUID_V4);
    assert.notEqual(first, second);
});

test('pages without crypto.randomUUID still get a random version 4 UUID from getRandomValues', () => {
    // Only getRandomValues, as on a plain-HTTP page where randomUUID is missing.
    const source = { getRandomValues: <T extends ArrayBufferView | null>(array: T): T => globalThis.crypto.getRandomValues(array) };
    const keys = new Set(Array.from({ length: 50 }, () => createIdempotencyKey(source)));

    assert.equal(keys.size, 50);

    for (const key of keys) {
        assert.match(key, UUID_V4);
    }

    const fixed = {
        getRandomValues: <T extends ArrayBufferView | null>(array: T): T => {
            if (array instanceof Uint8Array) {
                array.fill(0xff);
            }

            return array;
        },
    };
    assert.equal(createIdempotencyKey(fixed), 'ffffffff-ffff-4fff-bfff-ffffffffffff');
});
