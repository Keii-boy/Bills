<?php

namespace App\Http\Requests\Transactions;

use App\Models\Account;
use App\Models\Transaction;
use LogicException;

/**
 * Resolves {account} among the signed-in user's accounts and {transaction} among that account's transactions, before
 * any input is validated. Another user's account or transaction, or a transaction of a different account, answers 404.
 */
trait ResolvesOwnedTransaction
{
    private ?Account $ownedAccount = null;

    private ?Transaction $ownedTransaction = null;

    public function authorize(): bool
    {
        $this->ownedAccount = $this->user()->accounts()->findOrFail(Account::idFromRoute($this->route('account')));
        $this->ownedTransaction = $this->ownedAccount->transactions()->findOrFail(Transaction::idFromRoute($this->route('transaction')));

        return true;
    }

    public function account(): Account
    {
        return $this->ownedAccount ?? throw new LogicException('The account is resolved during authorization.');
    }

    public function ownedTransaction(): Transaction
    {
        return $this->ownedTransaction ?? throw new LogicException('The transaction is resolved during authorization.');
    }

    /** @return array<int, string> */
    protected static function lockVersionRules(): array
    {
        // The version shown when the page was opened. PostgreSQL stores it as a 32-bit integer.
        return ['bail', 'required', 'integer', 'min:0', 'max:2147483647'];
    }
}
