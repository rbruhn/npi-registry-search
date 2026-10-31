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
     *
     * @throws NpiRegistryException with a message that is safe to show the user.
     */
    public function search(SearchCriteria $criteria, int $page = 1): array
    {
        $page = max(1, min(self::MAX_PAGE, $page));

        // CMS's raw results are cached, not Provider objects, so a change to
        // Provider takes effect at once. A failure throws inside the closure,
        // so nothing is stored and the next attempt asks CMS again.
        $results = Cache::remember(
            $criteria->cacheKey().':page:'.$page,
            config('services.npi_registry.cache_seconds'),
            function () use ($criteria, $page): array {
                $response = $this->get([
                    'version' => config('services.npi_registry.version'),
                    ...$criteria->toQuery(),
                    'limit' => self::PER_PAGE,
                    'skip' => ($page - 1) * self::PER_PAGE,
                ]);

                $this->throwApiErrors($response);

                return array_values(array_filter($response->json('results') ?? [], is_array(...)));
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
