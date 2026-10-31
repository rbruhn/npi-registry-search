<?php

namespace App\Npi;

use App\Npi\Data\Provider;
use App\Npi\Data\SearchCriteria;
use Illuminate\Support\Facades\Http;

/**
 * The only place that calls the CMS NPI Registry API.
 */
class NpiRegistry
{
    public const PER_PAGE = 50;

    /**
     * The API returns at most 200 per request and skips at most 1,000, so a
     * search reaches 1,200 results at most: 24 pages of 50.
     */
    public const MAX_PAGE = 24;

    /**
     * One page of results for a search.
     *
     * @return list<Provider>
     */
    public function search(SearchCriteria $criteria, int $page = 1): array
    {
        $page = max(1, min(self::MAX_PAGE, $page));

        // Only SearchCriteria's whitelisted parameters plus our own paging
        // are sent, as a query array that the HTTP client URL-encodes.
        $response = Http::get(config('services.npi_registry.url'), [
            'version' => config('services.npi_registry.version'),
            ...$criteria->toQuery(),
            'limit' => self::PER_PAGE,
            'skip' => ($page - 1) * self::PER_PAGE,
        ]);

        return array_values(array_map(
            Provider::fromApi(...),
            array_filter($response->json('results') ?? [], is_array(...)),
        ));
    }
}
