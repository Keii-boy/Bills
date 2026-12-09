<?php

namespace App\Http\Requests\Transactions;

use App\Models\Transaction;
use Illuminate\Validation\Rule;

/**
 * The rules for a transaction's own fields, shared by recording and editing, so the two forms can never accept
 * different values.
 */
trait TransactionFieldRules
{
    /** @return array<string, array<int, mixed>> */
    protected function transactionFieldRules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(Transaction::TYPES)],
            // A positive whole-yen string. The database would round "1200.5" to 1201, so it must never get that far.
            'amount' => ['bail', 'required', 'string', 'regex:/\A[1-9][0-9]{0,11}\z/'],
            // A real calendar date from 1900 on, and not later than today in Japan, where the yen amounts are spent.
            // Without a lower bound, "0000-01-01" passes PHP's date check but PostgreSQL rejects it with a server error.
            'transaction_date' => [
                // The shape check comes first, so a NUL byte never reaches PHP's date parser, which throws on one.
                'bail', 'required', 'string', 'regex:/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', 'date_format:Y-m-d',
                'after_or_equal:'.Transaction::EARLIEST_DATE, 'before_or_equal:'.Transaction::today(),
            ],
            // Valid UTF-8 without control characters other than tab and line breaks. PostgreSQL refuses a NUL byte, and
            // invalid UTF-8 cannot be hashed, so both are answered with a validation error rather than a server error.
            'note' => ['bail', 'nullable', 'string', 'regex:/\A[^\x00-\x08\x0B\x0C\x0E-\x1F\x7F]*\z/u', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    protected function transactionFieldMessages(): array
    {
        return [
            'amount.string' => 'Enter the amount as a whole-yen string.',
            'amount.regex' => 'Enter a whole-yen amount from 1 to 999999999999, without commas, signs, decimals, or leading zeros.',
            'note.regex' => 'Enter the note as plain text without control characters.',
            'transaction_date.regex' => 'Enter a real date in the format YYYY-MM-DD.',
            'transaction_date.date_format' => 'Enter a real date in the format YYYY-MM-DD.',
            'transaction_date.after_or_equal' => 'The date cannot be earlier than 1 January 1900.',
            'transaction_date.before_or_equal' => 'The date cannot be later than today in Japan.',
        ];
    }

    /**
     * The validated fields in a fixed order, with an empty note stored as NULL.
     *
     * @param  array<string, mixed>  $validated
     * @return array{type: string, amount: string, transaction_date: string, note: string|null}
     */
    protected static function transactionDetails(array $validated): array
    {
        return [
            'type' => $validated['type'],
            'amount' => $validated['amount'],
            'transaction_date' => $validated['transaction_date'],
            'note' => $validated['note'] ?? null,
        ];
    }
}
