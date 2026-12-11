<?php

return [
    // Исходные данные (справочник аэропортов).
    'source' => env('AIRPORTS_SOURCE', database_path('data/airports.json')),

    'meilisearch' => [
        'url' => env('MEILISEARCH_URL', 'http://127.0.0.1:7700'),
        'key' => env('MEILISEARCH_KEY'),
    ],

    'default_limit' => 10,
    'max_limit' => 50,
    'default_lang' => 'ru',
    'langs' => ['ru', 'en', 'kk'],

    // Кэш результатов в памяти процесса (живёт между запросами только под Octane).
    'result_cache_size' => env('AIRPORTS_CACHE_SIZE', 2000),
];
