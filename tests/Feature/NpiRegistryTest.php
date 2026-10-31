<?php

use App\Npi\Data\Provider;
use App\Npi\Data\SearchCriteria;
use App\Npi\NpiRegistry;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

covers(NpiRegistry::class);

// CMS is faked with the anonymized page of 50 Tallahassee pharmacists.

beforeEach(function () {
    Http::fake([
        'npiregistry.cms.hhs.gov/*' => Http::response(
            json_decode(file_get_contents(base_path('tests/Fixtures/npi/tallahassee-pharmacists-anonymized.json')), true),
        ),
    ]);
});

/**
 * The query string of the one request sent to CMS.
 *
 * @return array<string, string>
 */
function sentQuery(): array
{
    $requests = Http::recorded();
    expect($requests)->toHaveCount(1);

    $url = $requests[0][0]->url();
    expect($url)->toStartWith('https://npiregistry.cms.hhs.gov/api/?');

    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query;
}

function search(array $criteria, int $page = 1): array
{
    return app(NpiRegistry::class)->search(SearchCriteria::fromArray($criteria), $page);
}

it('sends the search, the API version, 50 per page and skip 0 for the first page', function () {
    search(['taxonomy_description' => 'pharmacist', 'city' => 'Tallahassee', 'state' => 'FL']);

    // Exactly these parameters: nothing the user typed can add another.
    expect(sentQuery())->toEqual([
        'version' => '2.1',
        'taxonomy_description' => 'pharmacist',
        'city' => 'Tallahassee*',
        'state' => 'FL',
        'limit' => '50',
        'skip' => '0',
    ]);
});

it('asks for the first page when no page is given', function () {
    app(NpiRegistry::class)->search(SearchCriteria::fromArray(['last_name' => 'smith']));

    expect(sentQuery()['skip'])->toBe('0');
});

it('skips 50 results per page', function (int $page, string $skip) {
    // Pages past row 1,000 are in NpiRegistryPagingTest.
    search(['last_name' => 'smith'], $page);

    expect(sentQuery()['skip'])->toBe($skip);
})->with([
    'page 2' => [2, '50'],
    'page 3' => [3, '100'],
    'page 21, the last to start by row 1,001' => [21, '1000'],
]);

it('keeps the page between 1 and 24, whatever it is given', function (int $page, string $skip, string $limit) {
    // The API returns 1,200 results at most, so page 24 is the last one. It
    // asks for rows 1,001 to 1,200 (PLAN.md, A1).
    search(['last_name' => 'smith'], $page);

    expect(sentQuery())->toMatchArray(['skip' => $skip, 'limit' => $limit]);
})->with([
    'page 0' => [0, '0', '50'],
    'negative page' => [-5, '0', '50'],
    'page 25' => [25, '1000', '200'],
    'page 1000' => [1000, '1000', '200'],
]);

it('sends exact matches as typed, with use_first_name_alias=False', function () {
    search(['first_name' => 'robert', 'last_name' => 'smith', 'exact' => '1']);

    expect(sentQuery())->toMatchArray(['first_name' => 'robert', 'use_first_name_alias' => 'False', 'last_name' => 'smith'])
        ->not->toHaveKey('exact');
});

it('returns the results as Provider objects, in the order CMS sent them', function () {
    $providers = search(['taxonomy_description' => 'pharmacist', 'city' => 'Tallahassee']);

    expect($providers)->toHaveCount(50)
        ->each->toBeInstanceOf(Provider::class)
        ->and($providers[0]->npi)->toBe('9000000001')
        ->and($providers[1]->name)->toBe('MARY JO EXAMPLE')
        ->and($providers[49]->npi)->toBe('9000000050');
});

it('sends nothing but GET requests', function () {
    search(['last_name' => 'smith']);

    Http::assertSent(fn (Request $request) => $request->method() === 'GET');
});

it('asks for as many results as the chosen page size, and never sends per_page', function (string $perPage, int $page, string $skip) {
    search(['last_name' => 'smith', 'per_page' => $perPage], $page);

    expect(sentQuery())->toMatchArray(['limit' => $perPage, 'skip' => $skip])
        ->not->toHaveKey('per_page');
})->with([
    '100 per page, page 1' => ['100', 1, '0'],
    '100 per page, page 2' => ['100', 2, '100'],
    '150 per page, page 3' => ['150', 3, '300'],
    '200 per page, page 5' => ['200', 5, '800'],
]);
