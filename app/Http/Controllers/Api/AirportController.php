<?php

namespace App\Http\Controllers\Api;

use App\Contracts\AirportSearch;
use App\Http\Controllers\Controller;
use App\Http\Requests\SearchAirportsRequest;
use App\Http\Requests\ShowAirportRequest;
use App\Http\Resources\AirportResource;
use Illuminate\Http\JsonResponse;

class AirportController extends Controller
{
    private const CACHE_SECONDS = 3600;

    /** GET /api/v1/airports/search?q=мос&limit=10&lang=ru */
    public function search(SearchAirportsRequest $request, AirportSearch $search): JsonResponse
    {
        $airports = $search->search($request->toSearchQuery());

        return $this->cacheable(AirportResource::collection($airports)->additional([
            'meta' => ['query' => $request->validated('q'), 'count' => count($airports)],
        ])->response());
    }

    /** GET /api/v1/airports/{code} */
    public function show(ShowAirportRequest $request, AirportSearch $search, string $code): JsonResponse
    {
        $airport = $search->find($code) ?? abort(404, 'Airport not found.');

        return $this->cacheable(AirportResource::make($airport)->response());
    }

    private function cacheable(JsonResponse $response): JsonResponse
    {
        return $response->setPublic()->setMaxAge(self::CACHE_SECONDS);
    }
}
