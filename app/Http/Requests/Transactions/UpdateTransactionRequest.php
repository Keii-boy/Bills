<?php

namespace App\Http\Requests\Transactions;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateTransactionRequest extends FormRequest
{
    use ResolvesOwnedTransaction, TransactionFieldRules;

    public function rules(): array
    {
        return [...$this->transactionFieldRules(), 'lock_version' => self::lockVersionRules()];
    }

    public function messages(): array
    {
        return [
            ...$this->transactionFieldMessages(),
            'lock_version.*' => 'This form is missing its version. Reload the page and try again.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        // The transaction's current category stays allowed even if it was archived since it was chosen.
        return [fn (Validator $validator) => $this->checkCategory($validator, $this->ownedTransaction()->category_id)];
    }

    public function lockVersion(): int
    {
        return (int) $this->validated('lock_version');
    }
}
