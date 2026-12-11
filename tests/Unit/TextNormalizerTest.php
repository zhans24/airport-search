<?php

namespace Tests\Unit;

use App\Services\Airports\Search\TextNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TextNormalizerTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_normalize(string $input, string $expected): void
    {
        $this->assertSame($expected, (new TextNormalizer)->normalize($input));
    }

    public static function cases(): array
    {
        return [
            'регистр' => ['МОСКВА', 'москва'],
            'ё → е' => ['Пёльтен', 'пельтен'],
            'й не трогаем' => ['Нью-Йорк', 'нью йорк'],
            'казахские буквы' => ['Мәскеу', 'маскеу'],
            'латинская диакритика' => ['Zürich', 'zurich'],
            'разделители' => ['  St.  Petersburg--Pulkovo ', 'st petersburg pulkovo'],
            'пустая строка' => ['   ', ''],
        ];
    }
}
