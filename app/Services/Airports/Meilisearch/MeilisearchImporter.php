<?php

namespace App\Services\Airports\Meilisearch;

use App\Contracts\AirportSource;
use App\DTO\Airport;
use App\Services\Airports\Search\TextNormalizer;
use Meilisearch\Client;
use Meilisearch\Exceptions\ApiException;
use RuntimeException;

/**
 * Загружает справочник в Meilisearch порциями, поэтому память не зависит от размера файла.
 *
 * Новые данные собираются в отдельном индексе и в конце подменяют старые одним действием:
 * пока идёт загрузка, поиск работает по прежним.
 */
final readonly class MeilisearchImporter
{
    private const NEW_INDEX = MeilisearchAirportSearch::INDEX.'_new';

    private const META_INDEX = MeilisearchAirportSearch::INDEX.'_meta';

    private const BATCH_SIZE = 5000;

    private const SETTINGS = [
        // Порядок важен: совпадение в городе ценнее, чем в названии аэропорта.
        'searchableAttributes' => ['city_ru', 'city_en', 'city_kk', 'name_ru', 'name_en', 'name_kk', 'code'],
        'rankingRules' => ['sort', 'words', 'typo', 'exactness', 'attribute', 'importance:desc', 'proximity'],
        'typoTolerance' => ['disableOnAttributes' => ['code']],
        'filterableAttributes' => [],
        'sortableAttributes' => ['importance'],
    ];

    public function __construct(
        private Client $client,
        private AirportSource $source,
        private TextNormalizer $normalizer,
    ) {}

    /** @return int сколько записей загружено */
    public function import(string $fingerprint): int
    {
        $this->run($this->client->deleteIndex(self::NEW_INDEX), ['index_not_found']);
        $this->run($this->client->createIndex(self::NEW_INDEX, ['primaryKey' => 'id']));
        $index = $this->client->index(self::NEW_INDEX);
        $this->run($index->updateSettings(self::SETTINGS));

        $citySizes = $this->citySizes();
        $total = 0;
        $tasks = $batch = [];
        foreach ($this->source->all() as $airport) {
            $batch[] = json_encode($this->document($airport, $citySizes[$airport->cityCode] ?? 1), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $total++;

            if (count($batch) === self::BATCH_SIZE) {
                $tasks[] = $index->addDocumentsNdjson(implode("\n", $batch));
                $batch = [];
            }
        }
        if ($batch !== []) {
            $tasks[] = $index->addDocumentsNdjson(implode("\n", $batch));
        }
        if ($total === 0) {
            throw new RuntimeException('Airports source is empty, keeping the current index.');
        }

        foreach ($tasks as $task) {
            $this->run($task);
        }

        // Для подмены нужны оба индекса, а при первом запуске основного ещё нет.
        $this->run($this->client->createIndex(MeilisearchAirportSearch::INDEX, ['primaryKey' => 'id']), ['index_already_exists']);
        $this->run($this->client->swapIndexes([[MeilisearchAirportSearch::INDEX, self::NEW_INDEX]]));
        $this->run($this->client->deleteIndex(self::NEW_INDEX));
        $this->run($this->client->index(self::META_INDEX)->addDocuments([['id' => 1, 'fingerprint' => $fingerprint]], 'id'));

        return $total;
    }

    /** Отпечаток данных и настроек, с которыми собран текущий индекс. */
    public function currentFingerprint(): ?string
    {
        try {
            return $this->client->index(self::META_INDEX)->getDocument(1)['fingerprint'] ?? null;
        } catch (ApiException $e) {
            if (in_array($e->errorCode, ['index_not_found', 'document_not_found'], true)) {
                return null;
            }

            throw $e;
        }
    }

    public function fingerprint(string $path): string
    {
        return hash_file('xxh128', $path).':'.hash_file('xxh128', __FILE__);
    }

    /**
     * Сколько записей в каждом городе. Отдельный проход по файлу: вес нужен уже при загрузке,
     * а держать в памяти все записи нельзя.
     *
     * @return array<string, int>
     */
    private function citySizes(): array
    {
        $sizes = [];
        foreach ($this->source->all() as $airport) {
            if ($airport->cityCode !== null) {
                $sizes[$airport->cityCode] = ($sizes[$airport->cityCode] ?? 0) + 1;
            }
        }

        return $sizes;
    }

    /** @return array<string, mixed> */
    private function document(Airport $airport, int $citySize): array
    {
        $document = [
            'id' => MeilisearchAirportSearch::id($airport->code),
            'code' => $this->normalizer->normalize($airport->code),
            'importance' => $airport->importance($citySize),
            'airport' => $airport->toArray(),
        ];

        foreach (['city' => $airport->city, 'name' => $airport->name] as $field => $name) {
            foreach ($name->translations as $lang => $text) {
                $document["{$field}_{$lang}"] = $this->normalizer->normalize($text);
            }
        }

        return $document;
    }

    /**
     * Ждёт задачу Meilisearch: все изменения в нём асинхронные.
     *
     * @param  array<string, mixed>  $task
     * @param  list<string>  $ignored  ошибки, которые здесь допустимы
     */
    private function run(array $task, array $ignored = []): void
    {
        $result = $this->client->waitForTask($task['taskUid'], timeoutInMs: 6 * 3600 * 1000, intervalInMs: 100);

        if ($result['status'] !== 'succeeded' && ! in_array($result['error']['code'] ?? null, $ignored, true)) {
            throw new RuntimeException('Meilisearch task failed: '.($result['error']['message'] ?? $result['status']));
        }
    }
}
