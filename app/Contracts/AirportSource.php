<?php

namespace App\Contracts;

use App\DTO\Airport;

/** Откуда берётся справочник: сейчас JSON, в будущем — БД или внешний API. */
interface AirportSource
{
    /** @return iterable<Airport> */
    public function all(): iterable;
}
