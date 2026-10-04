<?php

namespace Tests\Unit\Tools;

use App\Exceptions\DomainException;
use App\Services\Tools\PageRange;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PageRangeTest extends TestCase
{
    public static function valid(): array
    {
        return [
            ['all', 5, [1, 2, 3, 4, 5]],
            ['', 3, [1, 2, 3]],
            ['1-3, 5', 5, [1, 2, 3, 5]],
            ['4-', 6, [4, 5, 6]],
            ['-2', 6, [1, 2]],
            ['2,2,1', 3, [2, 1]],
            ['odd', 5, [1, 3, 5]],
            ['even', 5, [2, 4]],
        ];
    }

    #[DataProvider('valid')]
    public function test_parses(string $spec, int $count, array $expected): void
    {
        $this->assertSame($expected, PageRange::parse($spec, $count));
    }

    public function test_groups_for_split(): void
    {
        $this->assertSame([[1, 2], [3], [4, 5]], PageRange::groups('1-2,3,4-', 5));
    }

    public function test_rejects_out_of_range_and_garbage(): void
    {
        foreach (['0', '6', '3-2', 'abc', '1--2'] as $bad) {
            try {
                PageRange::parse($bad, 5);
                $this->fail("Expected failure for {$bad}");
            } catch (DomainException $e) {
                $this->assertSame(422, $e->status());
            }
        }
    }
}
