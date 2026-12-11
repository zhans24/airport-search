<?php

namespace App\DTO;

final readonly class Airport
{
    public function __construct(
        public string $code,
        public LocalizedName $city,
        public LocalizedName $name,
        public ?string $cityCode = null,
        public ?string $country = null,
        public ?string $region = null,
        public ?string $timezone = null,
        public ?float $lat = null,
        public ?float $lng = null,
    ) {}

    /** Главный аэропорт города: его код совпадает с кодом города (LED, FRA). */
    public function isMainInCity(): bool
    {
        return $this->cityCode === $this->code;
    }

    /** Настоящий IATA-код, а не внутренний вроде «МКР» (отели, автовокзалы). */
    public function hasIataCode(): bool
    {
        return preg_match('/^[A-Z0-9]{3}$/', $this->code) === 1;
    }

    /**
     * Чем больше, тем выше в выдаче при равном совпадении. Популярности в данных нет,
     * поэтому оцениваем косвенно: настоящий IATA-код, главный аэропорт города, затем число
     * записей в том же городе (у Москвы много, у Мосула одна).
     */
    public function importance(int $citySize): int
    {
        return ($this->hasIataCode() ? 2000 : 0)
            + ($this->isMainInCity() ? 1000 : 0)
            + min($citySize, 999);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'city' => $this->city->translations,
            'name' => $this->name->translations,
            'cityCode' => $this->cityCode,
            'country' => $this->country,
            'region' => $this->region,
            'timezone' => $this->timezone,
            'lat' => $this->lat,
            'lng' => $this->lng,
        ];
    }

    /** @param array<string, mixed> $data результат toArray() */
    public static function fromArray(array $data): self
    {
        return new self(...[
            ...$data,
            'city' => new LocalizedName($data['city']),
            'name' => new LocalizedName($data['name']),
        ]);
    }
}
