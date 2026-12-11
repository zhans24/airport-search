<?php

namespace App\DTO;

use App\Services\Airports\Search\TextNormalizer;

/** Запрос, уже приведённый к виду, в котором хранятся данные индекса. */
final readonly class SearchQuery
{
    private function __construct(
        public string $text,
        public int $limit,
        public string $lang,
    ) {}

    public static function make(string $raw, int $limit, string $lang, TextNormalizer $normalizer): self
    {
        return new self($normalizer->normalize($raw), max(0, $limit), $lang);
    }

    public function isEmpty(): bool
    {
        return $this->text === '' || $this->limit === 0;
    }
}
