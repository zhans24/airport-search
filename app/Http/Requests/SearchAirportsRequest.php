<?php

namespace App\Http\Requests;

use App\DTO\SearchQuery;
use App\Rules\ValidUtf8;
use App\Services\Airports\Search\TextNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchAirportsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['bail', 'required', 'string', new ValidUtf8, 'max:100'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.config('airports.max_limit')],
            'lang' => ['sometimes', 'string', Rule::in(config('airports.langs'))],
        ];
    }

    public function toSearchQuery(): SearchQuery
    {
        return SearchQuery::make(
            raw: $this->validated('q'),
            limit: (int) $this->validated('limit', config('airports.default_limit')),
            lang: $this->validated('lang', config('airports.default_lang')),
            normalizer: app(TextNormalizer::class),
        );
    }
}
