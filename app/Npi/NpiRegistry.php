<?php

namespace App\Npi;

use App\Npi\Data\Provider;
use App\Npi\Data\SearchCriteria;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The only place that calls the CMS NPI Registry API.
 */
class NpiRegistry
{
    /**
     * The API skips at most 1,000 results and returns at most 200 per
     * request, so a search reaches 1,200 results at most.
     */
    public const MAX_SKIP = 1000;

    public const MAX_RESULTS = 1200;

    /**
     * The last page for a page size: 24 at 50 per page, 6 at 200.
     */
    public static function lastPage(int $perPage): int
    {
        return intdiv(self::MAX_RESULTS, $perPage);
    }

    /**
     * One page of results for a search, as many as its page size.
     *
     * The API quietly treats a skip over 1,000 as 1,000 (PLAN.md, A1), so a
     * page that starts after row 1,001 skips 1,000, asks for enough rows to
     * reach the end of the page, and keeps only its own. At 50 per page,
     * page 22 asks for rows 1,001-1,100 and keeps 1,051-1,100.
     *
     * @return list<Provider>
     *
     * @throws NpiRegistryException with a message that is safe to show the user.
     */
    public function search(SearchCriteria $criteria, int $page = 1): array
    {
        $perPage = $criteria->perPage();
        $page = max(1, min(self::lastPage($perPage), $page));
        $rowsBefore = ($page - 1) * $perPage;
        $skip = min($rowsBefore, self::MAX_SKIP);
        $rowsToDrop = $rowsBefore - $skip;

        // CMS's raw results are cached, not Provider objects, so a change to
        // Provider takes effect at once. A failure throws inside the closure,
        // so nothing is stored and the next attempt asks CMS again.
        $results = Cache::remember(
            $criteria->cacheKey().':per-page:'.$perPage.':page:'.$page,
            config('services.npi_registry.cache_seconds'),
            function () use ($criteria, $perPage, $skip, $rowsToDrop): array {
                $response = $this->get([
                    'version' => config('services.npi_registry.version'),
                    ...$criteria->toQuery(),
                    'limit' => $perPage + $rowsToDrop,
                    'skip' => $skip,
                ]);

                $this->throwApiErrors($response);

                $rows = array_values(array_filter($response->json('results') ?? [], is_array(...)));

                return array_slice($rows, $rowsToDrop, $perPage);
            },
        );

        return array_map(Provider::fromApi(...), $results);
    }

    /**
     * Sends the request. Only SearchCriteria's whitelisted parameters plus our
     * own paging are sent, as a query array that the HTTP client URL-encodes.
     *
     * A connection failure (including the timeout) is tried three times in
     * all. A busy (429) or failing (5xx) CMS is not retried: retrying only
     * adds load to a server that's already struggling.
     *
     * @param  array<string, mixed>  $query
     */
    private function get(array $query): Response
    {
        try {
            $response = Http::timeout(config('services.npi_registry.timeout'))
                ->retry(3, 200, fn (Throwable $exception) => $exception instanceof ConnectionException, throw: false)
                ->get(config('services.npi_registry.url'), $query);
        } catch (ConnectionException $exception) {
            Log::warning('NPI Registry did not respond.', ['query' => $query, 'error' => $exception->getMessage()]);

            throw new NpiRegistryException('The NPI Registry did not respond. Please try again in a moment.');
        }

        if ($response->tooManyRequests()) {
            Log::warning('NPI Registry rate limit reached.', ['query' => $query]);

            throw new NpiRegistryException('The NPI Registry is busy right now. Please try again in a few minutes.');
        }

        if ($response->failed()) {
            Log::error('NPI Registry request failed.', ['query' => $query, 'status' => $response->status(), 'body' => $response->body()]);

            throw new NpiRegistryException('The NPI Registry is not available right now. Please try again later.');
        }

        return $response;
    }

    /**
     * The API reports problems with a search as HTTP 200 with an Errors list.
     * Each error goes on the field it's about, like a validation error;
     * "generic" (mixing person and organization fields) goes under "search".
     * An error about a parameter the user doesn't control (such as version)
     * is our bug, so the user gets a general message and the details are logged.
     */
    private function throwApiErrors(Response $response): void
    {
        $apiErrors = $response->json('Errors');

        if (! is_array($apiErrors) || $apiErrors === []) {
            return;
        }

        $errors = [];

        foreach ($apiErrors as $error) {
            $field = $error['field'] ?? null;
            $description = $error['description'] ?? 'The NPI Registry could not run this search.';

            if ($field === 'generic') {
                $errors['search'][] = $description;
            } elseif (in_array($field, SearchCriteria::FIELDS, true)) {
                // Number 14 is the one our validation can't catch first: the
                // API checks taxonomy text against the official list.
                $errors[$field][] = ($error['number'] ?? null) === '14'
                    ? 'No specialty matches that description.'
                    : $description;
            } else {
                Log::error('NPI Registry rejected a parameter this app controls.', ['errors' => $apiErrors]);

                throw new NpiRegistryException('Something went wrong searching the NPI Registry. Please try again later.');
            }
        }

        throw new NpiRegistryException('The NPI Registry could not run this search.', $errors);
    }
}
