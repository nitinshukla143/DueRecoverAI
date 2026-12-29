<?php

namespace App\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ListPages
{
    /** Keep full data for totals, exports and pickers while paging the displayed rows. */
    public static function slice(Collection $rows, string $key, int $size = 15, bool $reverse = false): LengthAwarePaginator
    {
        $last = max(1, (int) ceil($rows->count() / $size));
        $page = min($last, LengthAwarePaginator::resolveCurrentPage($key));

        $end = $rows->count() - ($page - 1) * $size;
        $items = $reverse ? $rows->slice(max(0, $end - $size), min($size, $end))->reverse() : $rows->forPage($page, $size);

        return new LengthAwarePaginator($items, $rows->count(), $size, $page, ['path' => request()->url(), 'pageName' => $key]);
    }
}
