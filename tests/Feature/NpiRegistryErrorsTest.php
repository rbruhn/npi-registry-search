<?php

use App\Npi\Data\SearchCriteria;
use App\Npi\NpiRegistry;
use App\Npi\NpiRegistryException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

// What happens when CMS doesn't answer with results. The API reports
// problems with the search as HTTP 200 and an Errors list; each error has a
// description, the field it's about, and a number (shapes as seen on Oct 30, 2026).

beforeEach(function () {
    Sleep::fake();
    Log::spy();
});

function fakeCms(mixed $response): void
{
    Http::fake(['npiregistry.cms.hhs.gov/*' => $response]);
}

function cmsPage(): array
{
    return json_decode(file_get_contents(base_path('tests/Fixtures/npi/tallahassee-pharmacists-anonymized.json')), true);
}

function searchFails(array $criteria = ['last_name' => 'smith']): NpiRegistryException
{
    try {
        app(NpiRegistry::class)->search(SearchCriteria::fromArray($criteria));
    } catch (NpiRegistryException $exception) {
        return $exception;
    }

    throw new RuntimeException('Expected an NpiRegistryException');
}

it('puts each API error on the field it is about', function () {
    fakeCms(Http::response(['Errors' => [
        ['description' => 'Field state requires additional search criteria', 'field' => 'state', 'number' => '07'],
        ['description' => 'Enumeration_type requires additional search criteria', 'field' => 'enumeration_type', 'number' => '09'],
    ]]));

    $exception = searchFails();

    expect($exception->getMessage())->toBe('The NPI Registry could not run this search.')
        ->and($exception->errors)->toBe([
            'state' => ['Field state requires additional search criteria'],
            'enumeration_type' => ['Enumeration_type requires additional search criteria'],
        ]);
});

it('puts an error about the search as a whole under "search"', function () {
    fakeCms(Http::response(['Errors' => [
        ['description' => 'Cannot mix type 1 and type 2 search criteria', 'field' => 'generic', 'number' => '13'],
    ]]));

    expect(searchFails()->errors)->toBe(['search' => ['Cannot mix type 1 and type 2 search criteria']]);
});

it('says plainly when no specialty matches the taxonomy description', function () {
    // The one API error our validation can't catch first: the API checks the
    // text against the official taxonomy list.
    fakeCms(Http::response(['Errors' => [
        ['description' => 'No taxonomy codes found with entered description', 'field' => 'taxonomy_description', 'number' => '14'],
    ]]));

    expect(searchFails(['taxonomy_description' => 'nosuchspecialty'])->errors)
        ->toBe(['taxonomy_description' => ['No specialty matches that description.']]);
});

it('treats an error on a field the user does not control as our problem, and logs it', function () {
    fakeCms(Http::response(['Errors' => [
        ['description' => 'Unsupported Version', 'field' => 'version', 'number' => '17'],
    ]]));

    $exception = searchFails();

    expect($exception->getMessage())->toBe('Something went wrong searching the NPI Registry. Please try again later.')
        ->and($exception->errors)->toBe([]);
    Log::shouldHaveReceived('error')->once();
});

it('retries when CMS does not respond, and returns the results once it does', function () {
    fakeCms(Http::sequence()->pushFailedConnection()->pushFailedConnection()->push(cmsPage()));

    $providers = app(NpiRegistry::class)->search(SearchCriteria::fromArray(['last_name' => 'smith']));

    expect($providers)->toHaveCount(50);
    Http::assertSentCount(3);
});

it('gives up after three tries when CMS does not respond', function () {
    fakeCms(Http::failedConnection());

    expect(searchFails()->getMessage())->toBe('The NPI Registry did not respond. Please try again in a moment.');
    Http::assertSentCount(3);
    Log::shouldHaveReceived('warning')->once();
});

it('does not retry when CMS is busy', function () {
    // Retrying a rate-limited server only makes it busier.
    fakeCms(Http::response('Too Many Requests', 429));

    expect(searchFails()->getMessage())->toBe('The NPI Registry is busy right now. Please try again in a few minutes.');
    Http::assertSentCount(1);
    Log::shouldHaveReceived('warning')->once();
});

it('does not retry when CMS has a server error, and logs it', function () {
    fakeCms(Http::response('Server Error', 500));

    expect(searchFails()->getMessage())->toBe('The NPI Registry is not available right now. Please try again later.');
    Http::assertSentCount(1);
    Log::shouldHaveReceived('error')->once();
});

it('treats a response without results as no results', function () {
    fakeCms(Http::response(['result_count' => 0]));

    expect(app(NpiRegistry::class)->search(SearchCriteria::fromArray(['last_name' => 'smith'])))->toBe([]);
});
