<?php

namespace App\Support;

use Brick\Math\BigInteger;

final class WholeYen
{
    /**
     * A database sum as exact whole yen. The sum is NULL when there are no rows, an integer on SQLite, and a numeric
     * string on PostgreSQL. BigInteger::of() rejects anything with a fraction or exponent, so a float never slips
     * through.
     */
    public static function fromSum(mixed $sum): BigInteger
    {
        return $sum === null ? BigInteger::zero() : BigInteger::of((string) $sum);
    }
}
