<?php

namespace App\Http\Requests\Transactions;

use App\Models\Category;
use App\Models\Transaction;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The rules for a transaction's own fields, shared by recording and editing, so the two forms can never accept
 * different values.
 */
trait TransactionFieldRules
{
    public const CATEGORY_UNKNOWN_MESSAGE = 'Choose one of your categories, or no category.';

    public const CATEGORY_TYPE_MESSAGE = 'Choose an %s category, or no category.';

    public const CATEGORY_ARCHIVED_MESSAGE = 'This category is archived. Restore it on the Categories page, or choose another.';

    /** The submitted category, once it is confirmed to be usable. Null for no category. */
    private ?Category $resolvedCategory = null;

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
            // Optional. Only the shape is checked here: ownership, type and archive state are checked after the other
            // rules, by checkCategory(). A string or an integer only: the regex rule alone would accept the float 12.0 as
            // "12", and the integer rule would accept true.
            'category_id' => [
                'bail',
                'nullable',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) && ! is_int($value)) {
                        $fail(self::CATEGORY_UNKNOWN_MESSAGE);
                    }
                },
                'regex:/\A[1-9][0-9]{0,18}\z/',
            ],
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
            'category_id.regex' => self::CATEGORY_UNKNOWN_MESSAGE,
        ];
    }

    /**
     * Accepts the submitted category only if it is one of the signed-in user's own, has the transaction's type, and is
     * not archived. On an edit, the transaction's current category stays allowed after it was archived, so an old
     * transaction can still be saved unchanged. A missing id and another user's id get the same message, so the answer
     * never tells whether a category exists. Runs as an after() hook, only when type and category_id passed their rules.
     */
    protected function checkCategory(Validator $validator, ?int $currentCategoryId = null): void
    {
        $this->resolvedCategory = null;

        if ($validator->errors()->hasAny(['type', 'category_id'])) {
            return;
        }

        // validated() would run validation (and this callback) again, so read the input that has just passed.
        $submitted = $this->input('category_id');

        if ($submitted === null) {
            return;
        }

        $id = filter_var((string) $submitted, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $category = $id === false ? null : $this->user()->categories()->find($id);
        $type = (string) $this->input('type');

        if ($category === null) {
            $validator->errors()->add('category_id', self::CATEGORY_UNKNOWN_MESSAGE);
        } elseif ($category->type !== $type) {
            $validator->errors()->add('category_id', sprintf(self::CATEGORY_TYPE_MESSAGE, $type));
        } elseif ($category->isArchived() && $category->id !== $currentCategoryId) {
            $validator->errors()->add('category_id', self::CATEGORY_ARCHIVED_MESSAGE);
        } else {
            $this->resolvedCategory = $category;
        }
    }

    /**
     * The validated fields in a fixed order, with an empty note stored as NULL and the category as the id that
     * checkCategory() accepted.
     *
     * @return array{type: string, amount: string, transaction_date: string, note: string|null, category_id: int|null}
     */
    public function details(): array
    {
        $validated = $this->validated();

        return [
            'type' => $validated['type'],
            'amount' => $validated['amount'],
            'transaction_date' => $validated['transaction_date'],
            'note' => $validated['note'] ?? null,
            'category_id' => $this->resolvedCategory?->id,
        ];
    }
}
