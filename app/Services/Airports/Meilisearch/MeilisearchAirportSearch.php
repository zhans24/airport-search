<?php

namespace App\Services\Airports\Meilisearch;

use App\Contracts\AirportSearch;
use App\DTO\Airport;
use App\DTO\SearchQuery;
use Meilisearch\Client;
use Meilisearch\Exceptions\ApiException;

/** Поиск через Meilisearch: индекс живёт в отдельном сервисе, на диске. */
final readonly class MeilisearchAirportSearch implements AirportSearch
{
    public const INDEX = 'airports';

    public function __construct(private Client $client) {}

    public function search(SearchQuery $query): array
    {
        if ($query->isEmpty()) {
            return [];
        }

        $result = $this->client->index(self::INDEX)->search($query->text, [
            'limit' => $query->limit,
            'matchingStrategy' => 'all', // должны найтись все слова запроса
            'attributesToRetrieve' => ['airport'],
            // По одной букве подходит почти всё, поэтому сначала показываем крупное.
            'sort' => mb_strlen($query->text) === 1 ? ['importance:desc'] : [],
        ], ['raw' => true]);

        return array_map(fn (array $hit) => Airport::fromArray($hit['airport']), $result['hits']);
    }

    public function find(string $code): ?Airport
    {
        try {
            $document = $this->client->index(self::INDEX)->getDocument(self::id(mb_strtoupper($code)));
        } catch (ApiException $e) {
            if ($e->errorCode === 'document_not_found') {
                return null;
            }

            throw $e;
        }

        return Airport::fromArray($document['airport']);
    }

    /** Meilisearch разрешает в id только латиницу, а среди кодов есть «МКР». */
    public static function id(string $code): string
    {
        return bin2hex($code);
    }
}
