<?php

namespace App\Models\Concerns;

trait HasRouteId
{
    /**
     * Turns a route segment into a positive id, or answers 404. Use it before any owned-record lookup.
     */
    public static function idFromRoute(mixed $value): int
    {
        $id = is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

        abort_if($id === false, 404);

        return $id;
    }
}
