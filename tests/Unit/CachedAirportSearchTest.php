<?php

namespace Tests\Unit;

use App\Contracts\AirportSearch;
use App\DTO\Airport;
use App\DTO\SearchQuery;
use App\Services\Airports\Search\CachedAirportSearch;
use App\Services\Airports\Search\TextNormalizer;
use PHPUnit\Framework\TestCase;

class CachedAirportSearchTest extends TestCase
{
    public function test_repeated_query_is_cached_and_oldest_is_evicted(): void
    {
        $inner = new class implements AirportSearch
        {
            public array $calls = [];

            public function search(SearchQuery $query): array
            {
                $this->calls[] = $query->text;

                return [];
            }

            public function find(string $code): ?Airport
            {
                return null;
            }
        };
        $cached = new CachedAirportSearch($inner, maxSize: 2);

        // «а» использована последней, поэтому при добавлении «в» вытесняется «б».
        foreach (['а', 'б', 'А', 'в', 'а', 'б'] as $text) {
            $cached->search(SearchQuery::make($text, 10, 'ru', new TextNormalizer));
        }

        $this->assertSame(['а', 'б', 'в', 'б'], $inner->calls);
    }

    public function test_limit_and_language_are_part_of_the_key(): void
    {
        $inner = $this->createMock(AirportSearch::class);
        $inner->expects($this->exactly(3))->method('search')->willReturn([]);
        $cached = new CachedAirportSearch($inner, maxSize: 10);

        foreach ([[10, 'ru'], [5, 'ru'], [10, 'en'], [10, 'ru']] as [$limit, $lang]) {
            $cached->search(SearchQuery::make('мос', $limit, $lang, new TextNormalizer));
        }
    }
}
