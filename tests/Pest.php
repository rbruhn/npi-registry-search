<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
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
    ->in('Feature');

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
