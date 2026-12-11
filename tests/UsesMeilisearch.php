<?php

namespace Tests;

use App\Services\Airports\Meilisearch\MeilisearchImporter;

/** Тесты на настоящем Meilisearch: docker compose --profile test up -d --wait meilisearch-test */
trait UsesMeilisearch
{
    private static bool $imported = false;

    /** Загружает справочник один раз на тестовый класс. */
    private function importAirports(): void
    {
        $url = parse_url(config('airports.meilisearch.url'));
        $socket = @fsockopen($url['host'], $url['port'], timeout: 1);

        if ($socket === false) {
            $this->markTestSkipped('Запустите: docker compose --profile test up -d --wait meilisearch-test');
        }
        fclose($socket);

        if (! self::$imported) {
            $this->app->make(MeilisearchImporter::class)->import('test');
            self::$imported = true;
        }
    }
}
