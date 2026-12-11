<?php

namespace Tests\Feature;

use Tests\TestCase;
use Tests\UsesMeilisearch;

/**
 * Работает на настоящем справочнике database/data/airports.json.
 */
class AirportApiTest extends TestCase
{
    use UsesMeilisearch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importAirports();
    }

    public function test_search_returns_moscow_airports_for_prefix(): void
    {
        $response = $this->getJson($this->searchUrl(['q' => 'мос', 'limit' => 5]));

        $response->assertOk()
            ->assertJsonPath('meta.count', 5)
            ->assertJsonPath('data.0.city', 'Москва')
            ->assertJsonStructure([
                'data' => [['code', 'name', 'city', 'city_code', 'country', 'region', 'timezone', 'location']],
                'meta' => ['query', 'count'],
            ]);

        $this->assertContains('SVO', array_column($response->json('data'), 'code'));
    }

    public function test_search_by_iata_code_and_language(): void
    {
        $this->getJson('/api/v1/airports/search?q=led&lang=en')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'LED')
            ->assertJsonPath('data.0.city', 'St Petersburg')
            ->assertJsonPath('data.0.name', 'Pulkovo');
    }

    public function test_search_in_kazakh(): void
    {
        $this->getJson($this->searchUrl(['q' => 'Мәскеу', 'lang' => 'kk']))
            ->assertOk()
            ->assertJsonPath('data.0.city', 'Мәскеу');
    }

    public function test_search_response_is_cacheable(): void
    {
        $this->getJson('/api/v1/airports/search?q=ala')
            ->assertHeader('Cache-Control', 'max-age=3600, public');
    }

    public function test_nothing_found_is_empty_list(): void
    {
        $this->getJson('/api/v1/airports/search?q=qwxzqwxz')
            ->assertOk()
            ->assertExactJson(['data' => [], 'meta' => ['query' => 'qwxzqwxz', 'count' => 0]]);
    }

    public function test_validation(): void
    {
        $this->getJson('/api/v1/airports/search')->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->getJson('/api/v1/airports/search?q=a&limit=500')->assertUnprocessable()->assertJsonValidationErrors('limit');
        $this->getJson('/api/v1/airports/search?q=a&lang=de')->assertUnprocessable()->assertJsonValidationErrors('lang');
    }

    public function test_invalid_utf8_is_validation_error_not_500(): void
    {
        $this->getJson('/api/v1/airports/search?q=%D0%BC%FF')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }

    public function test_show_airport(): void
    {
        $this->getJson('/api/v1/airports/svo')
            ->assertOk()
            ->assertJsonPath('data.code', 'SVO')
            ->assertJsonPath('data.name', 'Шереметьево')
            ->assertJsonPath('data.city_code', 'MOW');

        $this->getJson('/api/v1/airports/XXX')->assertNotFound();
    }

    public function test_demo_page_opens_without_cookies(): void
    {
        $response = $this->get('/');

        $response->assertOk()->assertSee('Откуда');
        $this->assertSame([], $response->headers->getCookies());
    }

    private function searchUrl(array $params): string
    {
        // Как настоящий клиент: кириллица в URL кодируется (%D0%BC...).
        return '/api/v1/airports/search?'.http_build_query($params);
    }
}
