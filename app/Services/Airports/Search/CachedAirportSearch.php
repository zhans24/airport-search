<?php

namespace App\Services\Airports\Search;

use App\Contracts\AirportSearch;
use App\DTO\Airport;
use App\DTO\SearchQuery;

/**
 * LRU-кэш поверх любого поиска (паттерн Decorator).
 * Живёт в памяти процесса, поэтому полезен только под Octane.
 */
final class CachedAirportSearch implements AirportSearch
{
    /** @var array<string, list<Airport>> */
    private array $cache = [];

    public function __construct(
        private readonly AirportSearch $inner,
        private readonly int $maxSize,
    ) {}

    public function search(SearchQuery $query): array
    {
        $key = "{$query->lang}|{$query->limit}|{$query->text}";
        $result = $this->cache[$key] ?? $this->inner->search($query);

        // Последний использованный ключ — в конце массива, самый старый — в начале.
        unset($this->cache[$key]);
        if (count($this->cache) >= $this->maxSize) {
            unset($this->cache[array_key_first($this->cache)]);
        }
        $this->cache[$key] = $result;

        return $result;
    }

    public function find(string $code): ?Airport
    {
        return $this->inner->find($code);
    }
}
