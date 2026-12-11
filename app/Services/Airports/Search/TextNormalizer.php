<?php

namespace App\Services\Airports\Search;

use Transliterator;

/**
 * Приводит строку к виду для сравнения: нижний регистр, ё→е, казахские буквы → русские,
 * латинская диакритика → ASCII, разделители → пробел.
 *
 * Применяется и к данным при сборке индекса, и к запросу, поэтому они всегда сопоставимы.
 */
final class TextNormalizer
{
    private const CYRILLIC_FOLD = [
        'ё' => 'е',
        'ә' => 'а', 'ғ' => 'г', 'қ' => 'к', 'ң' => 'н',
        'ө' => 'о', 'ұ' => 'у', 'ү' => 'у', 'һ' => 'х', 'і' => 'и',
    ];

    private readonly ?Transliterator $latinToAscii;

    public function __construct()
    {
        // Трогает только латиницу: é→e, ß→ss. Кириллица не меняется.
        $this->latinToAscii = Transliterator::create('Latin-ASCII');
    }

    public function normalize(string $value): string
    {
        $value = strtr(mb_strtolower($value, 'UTF-8'), self::CYRILLIC_FOLD);

        if ($this->latinToAscii !== null && preg_match('/[^\x00-\x7F]/', $value)) {
            $value = $this->latinToAscii->transliterate($value);
        }

        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', (string) $value) ?? '');
    }
}
