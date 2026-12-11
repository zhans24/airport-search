<?php

namespace App\DTO;

/** Название на нескольких языках. Пустые переводы отбрасываются. */
final readonly class LocalizedName
{
    private const FALLBACKS = ['en', 'ru'];

    /** @var array<string, string> */
    public array $translations;

    /** @param array<string, string|null> $translations */
    public function __construct(array $translations = [])
    {
        $this->translations = array_filter(
            array_map(fn (?string $name) => trim((string) $name), $translations),
            fn (string $name) => $name !== '',
        );
    }

    public function in(string $lang): ?string
    {
        foreach ([$lang, ...self::FALLBACKS] as $candidate) {
            if (isset($this->translations[$candidate])) {
                return $this->translations[$candidate];
            }
        }

        return null;
    }
}
