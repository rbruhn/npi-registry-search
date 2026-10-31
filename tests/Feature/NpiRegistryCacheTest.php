<?php

use App\Npi\Data\SearchCriteria;
use App\Npi\NpiRegistry;
use App\Npi\NpiRegistryException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

covers(NpiRegistry::class);

// CMS limits queries per hour, and Previous, refresh, Back and expanding a
// row all re-render the results, so each search and page is cached for an
// hour. The data is public and CMS refreshes it daily.

beforeEach(function () {
    Sleep::fake();
    Log::spy();
});

/**
 * Fakes CMS. Set once per test: a later Http::fake() doesn't replace an
 * earlier one for the same URL, the first match wins.
 */
function fakeCmsWith(mixed $response = null): void
{
    Http::fake(['npiregistry.cms.hhs.gov/*' => $response ?? Http::response(cmsResultsPage())]);
}

function cmsResultsPage(): array
{
    return json_decode(file_get_contents(base_path('tests/Fixtures/npi/tallahassee-pharmacists-anonymized.json')), true);
}

function searchCms(array $criteria, int $page = 1): array
{
    return app(NpiRegistry::class)->search(SearchCriteria::fromArray($criteria), $page);
}

it('serves the same search and page from the cache', function () {
    fakeCmsWith();

    $first = searchCms(['last_name' => 'smith', 'state' => 'FL']);
    $second = searchCms(['last_name' => 'smith', 'state' => 'FL']);

    Http::assertSentCount(1);
    expect($second)->toEqual($first)
        ->and($second)->toHaveCount(50);
});

it('treats the same search typed differently as the same search', function () {
    fakeCmsWith();

    searchCms(['last_name' => 'smith', 'state' => 'FL']);
    searchCms(['state' => 'fl', 'last_name' => ' smith ']);

    Http::assertSentCount(1);
});

it('asks CMS again for a different page', function () {
    fakeCmsWith();

    searchCms(['last_name' => 'smith'], 1);
    searchCms(['last_name' => 'smith'], 2);

    Http::assertSentCount(2);
});

it('treats pages outside 1 to 24 as the page they are clamped to', function () {
    fakeCmsWith();

    searchCms(['last_name' => 'smith'], 24);
    searchCms(['last_name' => 'smith'], 99);

    Http::assertSentCount(1);
});

it('asks CMS again for a different search', function () {
    fakeCmsWith();

    searchCms(['last_name' => 'smith']);
    searchCms(['last_name' => 'jones']);

    Http::assertSentCount(2);
});

it('keeps results for an hour', function () {
    fakeCmsWith();

    searchCms(['last_name' => 'smith']);

    $this->travel(59)->minutes();
    searchCms(['last_name' => 'smith']);
    Http::assertSentCount(1);

    $this->travel(2)->minutes();
    searchCms(['last_name' => 'smith']);
    Http::assertSentCount(2);
});

it('does not cache a failure', function () {
    // A brief outage must not stick for an hour.
    fakeCmsWith(Http::sequence()->push('Server Error', 500)->push(cmsResultsPage()));

    expect(fn () => searchCms(['last_name' => 'smith']))->toThrow(NpiRegistryException::class);
    expect(searchCms(['last_name' => 'smith']))->toHaveCount(50);
    Http::assertSentCount(2);
});

it('does not cache API errors about the search', function () {
    fakeCmsWith(Http::response(['Errors' => [
        ['description' => 'No taxonomy codes found with entered description', 'field' => 'taxonomy_description', 'number' => '14'],
    ]]));

    expect(fn () => searchCms(['taxonomy_description' => 'nosuchspecialty']))->toThrow(NpiRegistryException::class);
    expect(fn () => searchCms(['taxonomy_description' => 'nosuchspecialty']))->toThrow(NpiRegistryException::class);
    Http::assertSentCount(2);
});

it('keeps each page size separate in the cache', function () {
    // Page 1 at 100 per page holds different rows than page 1 at 50.
    fakeCmsWith();

    searchCms(['last_name' => 'smith']);
    searchCms(['last_name' => 'smith', 'per_page' => '100']);

    Http::assertSentCount(2);
});

it('keeps exact and starts-with searches separate in the cache', function () {
    fakeCmsWith();

    searchCms(['last_name' => 'smith']);
    searchCms(['last_name' => 'smith', 'exact' => '1']);

    Http::assertSentCount(2);
});
