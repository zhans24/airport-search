<?php

namespace App\Console\Commands;

use App\Services\Airports\Meilisearch\MeilisearchImporter;
use Illuminate\Console\Command;

class ImportAirports extends Command
{
    protected $signature = 'airports:import {--if-changed : Пропустить, если справочник не изменился}';

    protected $description = 'Загрузить справочник аэропортов в Meilisearch';

    public function handle(MeilisearchImporter $importer): int
    {
        $started = microtime(true);
        $fingerprint = $importer->fingerprint(config('airports.source'));

        if ($this->option('if-changed') && $importer->currentFingerprint() === $fingerprint) {
            $this->info('Airports are up to date, nothing to import.');

            return self::SUCCESS;
        }

        $total = $importer->import($fingerprint);
        $this->info(sprintf('Imported %d airports in %.1f s, peak memory %d MB', $total, microtime(true) - $started, memory_get_peak_usage(true) / 1048576));

        return self::SUCCESS;
    }
}
