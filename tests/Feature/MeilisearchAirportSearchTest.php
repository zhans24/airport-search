<?php

namespace Tests\Feature;

use App\Contracts\AirportSearch;
use App\DTO\Airport;
use App\DTO\LocalizedName;
use App\Services\Airports\JsonAirportSource;
use App\Services\Airports\Meilisearch\MeilisearchAirportSearch;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Meilisearch\Client;
use Tests\TestCase;

/** Meilisearch подменён: проверяем, как мы понимаем его ответы и сбои. */
class MeilisearchAirportSearchTest extends TestCase
{
    public function test_hits_become_airports(): void
    {
        $airport = new Airport('SVO', new LocalizedName(['ru' => 'Москва']), new LocalizedName(['ru' => 'Шереметьево']), lat: 55.9, lng: 37.4);
        $this->meilisearchAnswers(new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'hits' => [['airport' => $airport->toArray()]],
        ])));

        $this->getJson('/api/v1/airports/search?q=svo')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'SVO')
            ->assertJsonPath('data.0.city', 'Москва');
    }

    public function test_unknown_code_is_404(): void
    {
        $this->meilisearchAnswers(new Response(404, ['Content-Type' => 'application/json'], json_encode([
            'message' => 'Document not found.', 'code' => 'document_not_found', 'type' => 'invalid_request', 'link' => '',
        ])));

        $this->getJson('/api/v1/airports/XXX')->assertNotFound();
    }

    public function test_broken_meilisearch_is_503_and_not_cached(): void
    {
        $this->meilisearchAnswers(new Response(500, ['Content-Type' => 'application/json'], json_encode([
            'message' => 'secret details', 'code' => 'internal', 'type' => 'internal', 'link' => '',
        ])));

        $response = $this->getJson('/api/v1/airports/search?q=svo')->assertServiceUnavailable();

        $this->assertStringNotContainsString('secret', $response->getContent());
        $this->assertStringNotContainsString('public', $response->headers->get('Cache-Control'));
    }

    public function test_json_is_read_one_by_one(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'airports');
        // Файл оборван: целиком его не разобрать, но первая запись должна прийти сразу.
        file_put_contents($path, '{"SVO":{"cityName":{"ru":"Москва"}},"DME":{"cityName":');

        try {
            foreach ((new JsonAirportSource($path))->all() as $airport) {
                $this->assertSame('SVO', $airport->code);
                break;
            }
        } finally {
            unlink($path);
        }
    }

    private function meilisearchAnswers(Response $response): void
    {
        $http = new HttpClient(['handler' => HandlerStack::create(new MockHandler([$response])), 'http_errors' => false]);
        $this->app->instance(AirportSearch::class, new MeilisearchAirportSearch(new Client('http://meilisearch.test', 'key', $http)));
    }
}
