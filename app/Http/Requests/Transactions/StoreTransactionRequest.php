<?php

namespace App\Http\Requests\Transactions;

use App\Models\Account;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use LogicException;

class StoreTransactionRequest extends FormRequest
{
    use TransactionFieldRules;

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
            ...$this->transactionFieldRules(),
            // One random key per opened form. Sending the same form twice must record it only once.
            'idempotency_key' => ['bail', 'required', 'string', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            ...$this->transactionFieldMessages(),
            'idempotency_key.*' => 'This form is missing its submission key. Reload the page and try again.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->checkCategory($validator)];
    }
}
