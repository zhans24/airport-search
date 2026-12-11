<?php

namespace Tests\Feature;

use App\Contracts\AirportSearch;
use App\Contracts\AirportSource;
use App\DTO\Airport;
use App\DTO\LocalizedName;
use App\DTO\SearchQuery;
use App\Services\Airports\Search\TextNormalizer;
use Tests\TestCase;
use Tests\UsesMeilisearch;

/**
 * Настоящий поиск из контейнера, но справочник подменён.
 */
class AirportSearchTest extends TestCase
{
    use UsesMeilisearch;

    protected function setUp(): void
    {
        parent::setUp();

        $airports = [
            $this->airport('SVO', 'Moscow', 'Москва', 'Sheremetyevo', 'Шереметьево', 'RU', 'MOW'),
            $this->airport('DME', 'Moscow', 'Москва', 'Domodedovo', 'Домодедово', 'RU', 'MOW'),
            $this->airport('OSM', 'Mosul', 'Мосул', null, null, 'IQ'),
            $this->airport('LED', 'St Petersburg', 'Санкт-Петербург', 'Pulkovo', 'Пулково', 'RU', 'LED'),
            $this->airport('PGC', 'Petersburg', 'Петербург', 'Grant County', 'Грант Каунти', 'US', kk: 'Санкт-Петербург'),
            $this->airport('ALA', 'Almaty', 'Алматы', null, null, 'KZ'),
            $this->airport('МКР', 'Moscow', 'Москва', 'Hotel', 'Отель', 'RU', 'MOW'),
        ];

        $this->app->instance(AirportSource::class, new class($airports) implements AirportSource
        {
            public function __construct(private array $airports) {}

            public function all(): iterable
            {
                return $this->airports;
            }
        });
        $this->importAirports();
    }

    public function test_exact_iata_code_goes_first(): void
    {
        $this->assertSame('ALA', $this->codes('ala')[0]);
        $this->assertSame('SVO', $this->codes('SVO')[0]);
    }

    public function test_prefix_of_city_name_in_any_language(): void
    {
        $this->assertContains('SVO', $this->codes('мос'));
        $this->assertContains('SVO', $this->codes('mosc'));
        $this->assertSame([], $this->codes('ква'), 'Ищем по началу слов, а не по середине');
    }

    public function test_big_city_ranks_above_small_one_with_same_prefix(): void
    {
        $codes = $this->codes('мос');
        $this->assertLessThan(array_search('OSM', $codes), array_search('SVO', $codes));
    }

    public function test_real_iata_codes_rank_above_internal_codes(): void
    {
        $this->assertSame('МКР', $this->codes('москва')[2]);
    }

    public function test_typos_are_forgiven(): void
    {
        $this->assertContains('SVO', $this->codes('масква'));
    }

    public function test_multi_word_query_can_mix_city_and_airport(): void
    {
        $this->assertSame(['SVO'], $this->codes('москва шер'));
    }

    public function test_words_of_compound_names_are_searchable(): void
    {
        $this->assertContains('LED', $this->codes('петербург'));
    }

    public function test_user_language_wins_over_bad_translation(): void
    {
        // У PGC в казахском переводе ошибочно «Санкт-Петербург»; для ru-пользователя LED выше.
        $this->assertSame('LED', $this->codes('санкт', lang: 'ru')[0]);
    }

    public function test_limit_and_empty_query(): void
    {
        $this->assertCount(1, $this->codes('москва', limit: 1));
        $this->assertSame([], $this->codes('   '));
        $this->assertSame([], $this->codes('zzzz'));
    }

    public function test_cached_result_is_the_same(): void
    {
        $this->assertSame($this->codes('мос'), $this->codes('мос'));
    }

    public function test_cyrillic_internal_code_is_searchable_in_any_case(): void
    {
        $this->assertSame('МКР', $this->codes('мкр')[0]);
        $this->assertSame('МКР', $this->app->make(AirportSearch::class)->find('мкр')?->code);
    }

    public function test_find_by_code(): void
    {
        $airports = $this->app->make(AirportSearch::class);

        $this->assertSame('Шереметьево', $airports->find('svo')?->name->in('ru'));
        $this->assertNull($airports->find('XXX'));
    }

    private function codes(string $query, int $limit = 10, string $lang = 'ru'): array
    {
        $query = SearchQuery::make($query, $limit, $lang, $this->app->make(TextNormalizer::class));

        return array_map(
            fn (Airport $airport) => $airport->code,
            $this->app->make(AirportSearch::class)->search($query),
        );
    }

    private function airport(string $code, string $cityEn, string $cityRu, ?string $nameEn, ?string $nameRu, string $country, ?string $cityCode = null, ?string $kk = null): Airport
    {
        return new Airport(
            code: $code,
            city: new LocalizedName(['en' => $cityEn, 'kk' => $kk ?? $cityRu, 'ru' => $cityRu]),
            name: new LocalizedName(['en' => $nameEn, 'kk' => $nameRu, 'ru' => $nameRu]),
            cityCode: $cityCode,
            country: $country,
        );
    }
}
