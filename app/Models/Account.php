<?php

namespace App\Models;

use App\Models\Concerns\HasRouteId;
use Brick\Math\BigInteger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Account extends Model
{
    use HasRouteId;

    protected $fillable = [
        'name',
        'opening_balance',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * Adds income_total and expense_total, summed by the database, so a list of accounts needs one query.
     *
     * @param  Builder<Account>  $query
     */
    public function scopeWithActivityTotals(Builder $query): void
    {
        $query
            ->withSum(['transactions as income_total' => fn (Builder $q) => $q->where('type', Transaction::TYPE_INCOME)], 'amount')
            ->withSum(['transactions as expense_total' => fn (Builder $q) => $q->where('type', Transaction::TYPE_EXPENSE)], 'amount');
    }

    /**
     * Opening balance plus income minus expenses, in exact whole yen. Needs withActivityTotals(): without the totals
     * it fails instead of quietly returning the opening balance.
     */
    public function currentBalance(): string
    {
        $attributes = $this->getAttributes();

        if (! array_key_exists('income_total', $attributes) || ! array_key_exists('expense_total', $attributes)) {
            throw new LogicException('Load the account with withActivityTotals() before reading its current balance.');
        }

        return (string) BigInteger::of($this->opening_balance)
            ->plus(self::wholeYen($attributes['income_total']))
            ->minus(self::wholeYen($attributes['expense_total']));
    }

    /**
     * A database sum is NULL when there are no rows, an integer on SQLite, and a numeric string on PostgreSQL.
     * BigInteger::of() rejects anything with a fraction or exponent, so a float never slips through.
     */
    private static function wholeYen(mixed $sum): BigInteger
    {
        return $sum === null ? BigInteger::zero() : BigInteger::of((string) $sum);
    }

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:0',
        ];
    }
}
