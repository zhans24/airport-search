<?php

namespace App\Services\Airports;

use App\Contracts\AirportSource;
use App\DTO\Airport;
use App\DTO\LocalizedName;
use JsonMachine\Items;
use JsonMachine\JsonDecoder\ExtJsonDecoder;
use RuntimeException;

final readonly class JsonAirportSource implements AirportSource
{
    public function __construct(private string $path) {}

    public function all(): iterable
    {
        if (! is_file($this->path)) {
            throw new RuntimeException("Airports source file not found: {$this->path}");
        }

        // Читаем потоком, по одной записи: память не зависит от размера файла.
        $items = Items::fromFile($this->path, ['decoder' => new ExtJsonDecoder(true)]);

        foreach ($items as $code => $item) {
            yield new Airport(
                code: mb_strtoupper((string) $code),
                city: new LocalizedName($item['cityName'] ?? []),
                name: new LocalizedName($item['airportName'] ?? []),
                cityCode: $item['area'] ?? null,
                country: $item['country'] ?? null,
                region: $item['region'] ?? null,
                timezone: $item['timezone'] ?? null,
                lat: $item['lat'] ?? null,
                lng: $item['lng'] ?? null,
            );
        }
    }
}
