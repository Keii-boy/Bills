<?php

namespace App\Http\Requests\Transactions;

use Illuminate\Foundation\Http\FormRequest;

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

    /** @return array{type: string, amount: string, transaction_date: string, note: string|null} */
    public function details(): array
    {
        return self::transactionDetails($this->validated());
    }

    public function lockVersion(): int
    {
        return (int) $this->validated('lock_version');
    }
}
