<?php

namespace App\Contracts;

use App\DTO\Airport;
use App\DTO\SearchQuery;

interface AirportSearch
{
    /** @return list<Airport> аэропорты в порядке убывания релевантности */
    public function search(SearchQuery $query): array;

    public function find(string $code): ?Airport;
}
