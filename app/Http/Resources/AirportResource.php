<?php

namespace App\Http\Resources;

use App\DTO\Airport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Airport $resource */
class AirportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $lang = $request->query('lang', config('airports.default_lang'));
        $airport = $this->resource;

        return [
            'code' => $airport->code,
            'name' => $airport->name->in($lang),
            'city' => $airport->city->in($lang),
            'city_code' => $airport->cityCode,
            'country' => $airport->country,
            'region' => $airport->region,
            'timezone' => $airport->timezone,
            'location' => $airport->lat === null ? null : ['lat' => $airport->lat, 'lng' => $airport->lng],
        ];
    }

    /** Кириллица без \uXXXX: ответ заметно меньше. */
    public function jsonOptions(): int
    {
        return JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    }
}
