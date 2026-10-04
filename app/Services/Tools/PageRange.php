<?php

namespace App\Services\Tools;

use App\Exceptions\DomainException;

/**
 * Parses human page selections: "1-3, 5, 8-" (open-ended), "all", "odd", "even".
 */
final class PageRange
{
    /** @return list<int> unique pages in the given order */
    public static function parse(string $spec, int $pageCount): array
    {
        $spec = strtolower(trim($spec));
        if ($spec === '' || $spec === 'all') {
            return range(1, $pageCount);
        }
        if ($spec === 'odd' || $spec === 'even') {
            return array_values(array_filter(range(1, $pageCount), fn ($p) => $spec === 'odd' ? $p % 2 === 1 : $p % 2 === 0));
        }

        $pages = [];
        foreach (explode(',', $spec) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (! preg_match('/^(\d+)?\s*(-)?\s*(\d+)?$/', $part, $m) || ($m[1] ?? '') === '' && ($m[3] ?? '') === '') {
                throw self::invalid($spec);
            }
            $from = ($m[1] ?? '') !== '' ? (int) $m[1] : 1;
            $to = isset($m[2]) && $m[2] === '-' ? ((($m[3] ?? '') !== '') ? (int) $m[3] : $pageCount) : $from;
            if ($from < 1 || $to > $pageCount || $from > $to) {
                throw new DomainException(__('errors.page_out_of_range', ['page' => $from > $to ? "{$from}-{$to}" : max($from, $to), 'count' => $pageCount]), 422, ['pages' => ['Out of range.']]);
            }
            foreach (range($from, $to) as $p) {
                $pages[$p] = $p;
            }
        }
        if ($pages === []) {
            throw self::invalid($spec);
        }

        return array_values($pages);
    }

    /**
     * Groups for splitting: "1-3,4,5-" → [[1,2,3],[4],[5..n]].
     *
     * @return list<list<int>>
     */
    public static function groups(string $spec, int $pageCount): array
    {
        return array_map(fn ($part) => self::parse($part, $pageCount), array_values(array_filter(array_map('trim', explode(',', $spec)), 'strlen')));
    }

    private static function invalid(string $spec): DomainException
    {
        return new DomainException(__('errors.invalid_page_range', ['range' => $spec]), 422, ['pages' => [__('errors.invalid_page_range', ['range' => $spec])]]);
    }
}
