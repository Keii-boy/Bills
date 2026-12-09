export type TransactionType = 'income' | 'expense';

/** A transaction's own fields, shared by the record and edit forms. */
export type TransactionFieldValues = {
    type: TransactionType;
    /** Whole yen as typed. It stays a string all the way to the server, so no digit is lost to a JavaScript number. */
    amount: string;
    transaction_date: string;
    note: string;
};

export type TransactionFormData = TransactionFieldValues & {
    /** One random key per opened form. The server records a form with the same key only once. */
    idempotency_key: string;
};

type RandomSource = Pick<Crypto, 'getRandomValues'> & { randomUUID?: () => string };

/**
 * A random version 4 UUID. crypto.randomUUID() exists only on HTTPS and localhost pages, so other pages build the
 * same format from crypto.getRandomValues(). There is no Math.random() fallback: a guessable key is not acceptable.
 */
export function createIdempotencyKey(source: RandomSource = globalThis.crypto): string {
    if (typeof source.randomUUID === 'function') {
        return source.randomUUID();
    }

    const bytes = source.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

/** The starting values for one opened form. Call it once per form, never on every render. */
export function initialTransactionForm(today: string, createKey: () => string = createIdempotencyKey): TransactionFormData {
    return { type: 'expense', amount: '', transaction_date: today, note: '', idempotency_key: createKey() };
}
