<?php

namespace App\Http\Requests\Transactions;

use Illuminate\Foundation\Http\FormRequest;

class DestroyTransactionRequest extends FormRequest
{
    use ResolvesOwnedTransaction;

    public function rules(): array
    {
        // The version the user confirmed. A transaction changed since then is not deleted.
        return ['lock_version' => self::lockVersionRules()];
    }

    public function messages(): array
    {
        return ['lock_version.*' => 'This form is missing its version. Reload the page and try again.'];
    }

    public function lockVersion(): int
    {
        return (int) $this->validated('lock_version');
    }
}
