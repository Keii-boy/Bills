<?php

namespace App\Http\Requests\Transactions;

use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

class StoreTransactionRequest extends FormRequest
{
    private ?Account $ownedAccount = null;

    /**
     * Runs before validation. The account comes only from the URL and only from the signed-in user's own accounts, so
     * another user's account answers 404 before any input is checked or stored.
     */
    public function authorize(): bool
    {
        $this->ownedAccount = $this->user()->accounts()->findOrFail(Account::idFromRoute($this->route('account')));

        return true;
    }

    public function account(): Account
    {
        return $this->ownedAccount ?? throw new LogicException('The account is resolved during authorization.');
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(Transaction::TYPES)],
            // A positive whole-yen string. The database would round "1200.5" to 1201, so it must never get that far.
            'amount' => ['bail', 'required', 'string', 'regex:/\A[1-9][0-9]{0,11}\z/'],
            // A real calendar date, and not later than today in Japan, where the yen amounts are spent.
            'transaction_date' => ['bail', 'required', 'string', 'date_format:Y-m-d', 'before_or_equal:'.Transaction::today()],
            // Valid UTF-8 without control characters other than tab and line breaks. PostgreSQL refuses a NUL byte, and
            // invalid UTF-8 cannot be hashed, so both are answered with a validation error rather than a server error.
            'note' => ['bail', 'nullable', 'string', 'regex:/\A[^\x00-\x08\x0B\x0C\x0E-\x1F\x7F]*\z/u', 'max:255'],
            // One random key per opened form. Sending the same form twice must record it only once.
            'idempotency_key' => ['bail', 'required', 'string', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.string' => 'Enter the amount as a whole-yen string.',
            'amount.regex' => 'Enter a whole-yen amount from 1 to 999999999999, without commas, signs, decimals, or leading zeros.',
            'note.regex' => 'Enter the note as plain text without control characters.',
            'transaction_date.date_format' => 'Enter a real date in the format YYYY-MM-DD.',
            'transaction_date.before_or_equal' => 'The date cannot be later than today in Japan.',
            'idempotency_key.*' => 'This form is missing its submission key. Reload the page and try again.',
        ];
    }
}
