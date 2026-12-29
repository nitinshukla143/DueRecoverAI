<?php

namespace App\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ListPages
{
    /** Keep full data for totals, exports and pickers while paging the displayed rows. */
    public static function slice(Collection $rows, string $key, int $size = 15): LengthAwarePaginator
    {
        $last = max(1, (int) ceil($rows->count() / $size));
        $page = min($last, LengthAwarePaginator::resolveCurrentPage($key));

        return new LengthAwarePaginator($rows->forPage($page, $size), $rows->count(), $size, $page, ['path' => request()->url(), 'pageName' => $key]);
    }
}
