<?php

use App\Npi\Data\Provider;
use App\Npi\Data\SearchCriteria;
use App\Npi\NpiRegistry;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

covers(NpiRegistry::class);

// Pages past row 1,000 (PLAN.md, A1), at every page size. CMS never skips more
// than 1,000 rows, so a page that starts after row 1,001 asks for rows from
// 1,001 on, enough to reach the end of the page, and keeps only its own.
// fakeCmsWithRows() caps skip and limit the way the real API does, so asking
// for skip 1,050 gets rows 1,001 on.

/**
 * The NPIs on one page of a search; row N of the fake results has NPI 9000000000 + N.
 *
 * @return list<string>
 */
function npisOnPage(int $page, int $perPage = 50): array
{
    $providers = app(NpiRegistry::class)->search(
        SearchCriteria::fromArray(['city' => 'Orange', 'per_page' => (string) $perPage]),
        $page,
    );

    return array_map(fn (Provider $provider): string => $provider->npi, $providers);
}

/**
 * The skip and limit of the last request sent to CMS.
 *
 * @return array{skip: string, limit: string}
 */
function lastSkipAndLimit(): array
{
    parse_str((string) parse_url(Http::recorded()->last()[0]->url(), PHP_URL_QUERY), $query);

    return ['skip' => $query['skip'], 'limit' => $query['limit']];
}

/**
 * The fake NPIs for result rows $first to $last.
 *
 * @return list<string>
 */
function rows(int $first, int $last): array
{
    return array_map(fn (int $row): string => (string) (9000000000 + $row), range($first, $last));
}

it('asks for rows from 1,001 on, enough to reach the end of the page', function (int $perPage, int $page, string $skip, string $limit) {
    fakeCmsWithRows();

    npisOnPage($page, $perPage);

    expect(lastSkipAndLimit())->toBe(['skip' => $skip, 'limit' => $limit]);
})->with([
    '50 per page, page 21, the last to start by row 1,001' => [50, 21, '1000', '50'],
    '50 per page, page 22' => [50, 22, '1000', '100'],
    '50 per page, page 23' => [50, 23, '1000', '150'],
    '50 per page, page 24, the last' => [50, 24, '1000', '200'],
    '100 per page, page 11' => [100, 11, '1000', '100'],
    '100 per page, page 12, the last' => [100, 12, '1000', '200'],
    '150 per page, page 7' => [150, 7, '900', '150'],
    '150 per page, page 8, the last' => [150, 8, '1000', '200'],
    '200 per page, page 6, the last' => [200, 6, '1000', '200'],
]);

it('shows only the page\'s own rows', function (int $perPage, int $page, int $first, int $last) {
    fakeCmsWithRows();

    expect(npisOnPage($page, $perPage))->toBe(rows($first, $last));
})->with([
    '50 per page, page 21' => [50, 21, 1001, 1050],
    '50 per page, page 22' => [50, 22, 1051, 1100],
    '50 per page, page 23' => [50, 23, 1101, 1150],
    '50 per page, page 24' => [50, 24, 1151, 1200],
    '100 per page, page 12' => [100, 12, 1101, 1200],
    '150 per page, page 8' => [150, 8, 1051, 1200],
    '200 per page, page 6' => [200, 6, 1001, 1200],
]);

it('shows every one of 1,200 results once, in order, across all the pages', function (int $perPage, int $lastPage) {
    fakeCmsWithRows();

    $npis = array_merge(...array_map(fn (int $page): array => npisOnPage($page, $perPage), range(1, $lastPage)));

    expect($npis)->toBe(rows(1, 1200));
    Http::assertNotSent(function (Request $request): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return (int) $query['skip'] > 1000 || (int) $query['limit'] > 200;
    });
})->with([
    '50 per page, 24 pages' => [50, 24],
    '100 per page, 12 pages' => [100, 12],
    '150 per page, 8 pages' => [150, 8],
    '200 per page, 6 pages' => [200, 6],
]);

it('keeps the page within the last page for its size', function (int $perPage, int $page, string $skip, string $limit) {
    fakeCmsWithRows();

    npisOnPage($page, $perPage);

    expect(lastSkipAndLimit())->toBe(['skip' => $skip, 'limit' => $limit]);
})->with([
    '100 per page, page 13 is page 12' => [100, 13, '1000', '200'],
    '150 per page, page 99 is page 8' => [150, 99, '1000', '200'],
    '200 per page, page 7 is page 6' => [200, 7, '1000', '200'],
]);

it('shows a short last page when the results end partway through it', function () {
    // 1,060 results: page 22 gets rows 1,001-1,060 back and keeps 1,051-1,060.
    fakeCmsWithRows(1060);

    expect(npisOnPage(22))->toBe(rows(1051, 1060));
});

it('shows nothing on a page past the end of the results', function () {
    // 1,060 results: page 23 starts at row 1,101, so there is nothing left to show.
    fakeCmsWithRows(1060);

    expect(npisOnPage(23))->toBe([]);
});
