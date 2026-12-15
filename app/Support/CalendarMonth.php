<?php

namespace App\Support;

use App\Models\Transaction;
use Carbon\CarbonImmutable;

/**
 * One calendar month of transaction dates, from 1900-01 up to the current month in Japan. Transaction dates are stored
 * as "Y-m-d" strings, so a month is the range from its first day (inclusive) to the next month's first day (exclusive).
 */
final class CalendarMonth
{
    /** Exactly "YYYY-MM" with a month from 01 to 12. Without the /u flag, \d matches only the ASCII digits 0-9. */
    private const PATTERN = '/\A(\d{4})-(0[1-9]|1[0-2])\z/';

    private function __construct(
        public readonly int $year,
        public readonly int $month,
    ) {}

    /** The current month in Japan. */
    public static function current(): self
    {
        $today = CarbonImmutable::now(Transaction::DATE_TIMEZONE);

        return new self($today->year, $today->month);
    }

    /** The month of Transaction::EARLIEST_DATE. */
    public static function earliest(): self
    {
        $earliest = CarbonImmutable::parse(Transaction::EARLIEST_DATE);

        return new self($earliest->year, $earliest->month);
    }

    /**
     * The month from a ?month= value. Anything that is not exactly a month from the earliest one up to the current one,
     * including text, lists and future months, gives the current month instead of an error. The caller passes the
     * current month it uses elsewhere, so one request never sees two different "current" months around midnight.
     */
    public static function fromQuery(mixed $value, self $current): self
    {
        if (! is_string($value) || preg_match(self::PATTERN, $value, $matches) !== 1) {
            return $current;
        }

        $month = new self((int) $matches[1], (int) $matches[2]);

        return $month->isBefore(self::earliest()) || $current->isBefore($month) ? $current : $month;
    }

    /** "2026-12": the form used in ?month=. */
    public function key(): string
    {
        return sprintf('%04d-%02d', $this->year, $this->month);
    }

    /** "December 2026". */
    public function label(): string
    {
        return $this->firstDayAsDate()->format('F Y');
    }

    /** "2026-12-01": the first date in this month. */
    public function firstDay(): string
    {
        return $this->firstDayAsDate()->toDateString();
    }

    /** "2027-01-01": the first date after this month. */
    public function firstDayOfNext(): string
    {
        return $this->firstDayAsDate()->addMonthNoOverflow()->toDateString();
    }

    /** The month before, or null for the earliest month. */
    public function previous(): ?self
    {
        if ($this->equals(self::earliest())) {
            return null;
        }

        return $this->month === 1 ? new self($this->year - 1, 12) : new self($this->year, $this->month - 1);
    }

    /** The month after. Callers stop at the current month. */
    public function next(): self
    {
        return $this->month === 12 ? new self($this->year + 1, 1) : new self($this->year, $this->month + 1);
    }

    public function equals(self $other): bool
    {
        return $this->year === $other->year && $this->month === $other->month;
    }

    public function isBefore(self $other): bool
    {
        return $this->year * 12 + $this->month < $other->year * 12 + $other->month;
    }

    private function firstDayAsDate(): CarbonImmutable
    {
        return CarbonImmutable::create($this->year, $this->month, 1, 0, 0, 0, 'UTC');
    }
}
