<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * One provider record from a saved page in tests/Fixtures/npi/. The page has
 * the exact structure of a real NPI Registry response (fields, address order,
 * "--" placeholders, missing fields), with every name, street address, phone,
 * license and NPI replaced by fake values. Fake NPIs start with 9, which no
 * real NPI does.
 *
 * @return array<string, mixed>
 */
function npiFixtureRecord(string $npi, string $file = 'tallahassee-pharmacists-anonymized.json'): array
{
    $page = json_decode(file_get_contents(__DIR__.'/Fixtures/npi/'.$file), true, flags: JSON_THROW_ON_ERROR);

    foreach ($page['results'] as $record) {
        if ($record['number'] === $npi) {
            return $record;
        }
    }

    throw new RuntimeException("NPI {$npi} is not in {$file}");
}

/**
 * Fakes CMS for a search with $total results (1,200 by default), answering
 * each request by the skip and limit it sends, the way the real API does: a
 * skip over 1,000 is treated as 1,000 and a limit over 200 as 200, without an
 * error (PLAN.md, A1). Result row N is a copy of a fixture record with the
 * fake NPI 9000000000 + N, so a test can tell which rows a page shows: row
 * 1,051 is 9000001051.
 */
function fakeCmsWithRows(int $total = 1200): void
{
    $template = npiFixtureRecord('9000000001');

    Http::fake(function (Request $request) use ($template, $total) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $skip = min((int) ($query['skip'] ?? 0), 1000);
        $limit = min((int) ($query['limit'] ?? 10), 200);
        $first = $skip + 1;
        $last = min($skip + $limit, $total);

        $results = $first > $last ? [] : array_map(
            fn (int $row): array => [...$template, 'number' => (string) (9000000000 + $row)],
            range($first, $last),
        );

        return Http::response(['result_count' => count($results), 'results' => $results]);
    });
}
