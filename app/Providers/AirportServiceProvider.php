<?php

namespace App\Providers;

use App\Contracts\AirportSearch;
use App\Contracts\AirportSource;
use App\Services\Airports\JsonAirportSource;
use App\Services\Airports\Meilisearch\MeilisearchAirportSearch;
use App\Services\Airports\Meilisearch\MeilisearchImporter;
use App\Services\Airports\Search\CachedAirportSearch;
use App\Services\Airports\Search\TextNormalizer;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Support\ServiceProvider;
use Meilisearch\Client;

class AirportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AirportSource::class, fn () => new JsonAirportSource(config('airports.source')));

        // Подсказки не должны ждать долго, а импорту большого файла нужно время.
        $client = fn (float $timeout) => new Client(
            config('airports.meilisearch.url'),
            config('airports.meilisearch.key'),
            new HttpClient(['timeout' => $timeout, 'connect_timeout' => 1]),
        );
        $this->app->when(MeilisearchAirportSearch::class)->needs(Client::class)->give(fn () => $client(2));
        $this->app->when(MeilisearchImporter::class)->needs(Client::class)->give(fn () => $client(120));

        // Синглтоны прогреваются при старте воркера Octane (config/octane.php → warm).
        $this->app->singleton(TextNormalizer::class);

        $this->app->singleton(AirportSearch::class, function ($app) {
            $search = $app->make(MeilisearchAirportSearch::class);
            $cacheSize = (int) config('airports.result_cache_size');

            return $cacheSize > 0 ? new CachedAirportSearch($search, $cacheSize) : $search;
        });
    }
}
