<?php

use App\Livewire\SearchResults;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

covers(SearchResults::class);

// The results page (/results). The search comes from the URL, is validated
// like the form, and runs through NpiRegistry; CMS is faked with the
// anonymized page of 50 Tallahassee pharmacists.

const PHARMACISTS = ['taxonomy_description' => 'pharmacist', 'city' => 'Tallahassee', 'state' => 'FL'];

beforeEach(function () {
    Sleep::fake();
    Log::spy();
});

function cmsReturns(mixed $response = null): void
{
    Http::fake(['npiregistry.cms.hhs.gov/*' => $response ?? Http::response(
        json_decode(file_get_contents(base_path('tests/Fixtures/npi/tallahassee-pharmacists-anonymized.json')), true),
    )]);
}

function cmsReturnsRecords(int $count): void
{
    $page = json_decode(file_get_contents(base_path('tests/Fixtures/npi/tallahassee-pharmacists-anonymized.json')), true);
    $page['results'] = array_slice($page['results'], 0, $count);
    $page['result_count'] = $count;
    cmsReturns(Http::response($page));
}

/**
 * @return array<string, string>
 */
function lastQuerySent(): array
{
    $requests = Http::recorded();
    parse_str((string) parse_url($requests[count($requests) - 1][0]->url(), PHP_URL_QUERY), $query);

    return $query;
}

function results(array $query): Testable
{
    return Livewire::withQueryParams($query)->test(SearchResults::class);
}

// Searching

it('searches with the criteria from the URL and shows the first 50', function () {
    cmsReturns();

    $this->get(route('results', PHARMACISTS))
        ->assertOk()
        ->assertSee('Results 1 – 50')
        ->assertSee('MARY JO EXAMPLE')
        ->assertSee('Taxonomy:')
        ->assertSee('Florida');

    expect(lastQuerySent())->toMatchArray(['taxonomy_description' => 'pharmacist', 'city' => 'Tallahassee*', 'state' => 'FL', 'skip' => '0']);
});

it('ignores URL values that are not search fields', function () {
    cmsReturns();

    results([...PHARMACISTS, 'limit' => '200', 'skip' => '1000']);

    expect(lastQuerySent())->toMatchArray(['limit' => '50', 'skip' => '0']);
});

it('shows the errors and makes no call to CMS when the URL is not a valid search', function () {
    cmsReturns();

    results(['state' => 'FL'])
        ->assertSee('Enter at least one of: NPI number, taxonomy, first name, last name, organization name, city or ZIP code.')
        ->assertSee('Modify search')
        ->assertDontSee('Results 1');

    Http::assertNothingSent();
});

it('does not let a request change the search', function () {
    cmsReturns();

    results(PHARMACISTS)->set('criteria', ['last_name' => 'smith']);
})->throws(CannotUpdateLockedPropertyException::class);

// Paging

it('opens the page given in the URL', function () {
    cmsReturns();

    results([...PHARMACISTS, 'page' => '3'])->assertSee('Results 101 – 150');

    expect(lastQuerySent()['skip'])->toBe('100');
});

it('keeps the page from the URL between 1 and 24', function (mixed $page, string $skip, string $limit) {
    // Page 24 asks for rows 1,001 to 1,200 and keeps the last 50 (PLAN.md, A1).
    cmsReturns();

    results([...PHARMACISTS, 'page' => $page]);

    expect(lastQuerySent())->toMatchArray(['skip' => $skip, 'limit' => $limit]);
})->with([
    'page 0' => [0, '0', '50'],
    'negative page' => [-4, '0', '50'],
    'page 99' => [99, '1000', '200'],
]);

it('goes to the next and previous page', function () {
    cmsReturns();

    results(PHARMACISTS)
        ->call('nextPage')
        ->assertSet('page', 2)
        ->assertSee('Results 51 – 100')
        ->call('previousPage')
        ->assertSet('page', 1)
        ->assertSee('Results 1 – 50');

    // Page 1 came back from the cache: only pages 1 and 2 were asked for.
    Http::assertSentCount(2);
});

it('goes back exactly one page', function () {
    cmsReturns();

    results([...PHARMACISTS, 'page' => '3'])
        ->call('previousPage')
        ->assertSet('page', 2);
});

it('scrolls to the top of the results after a page change', function () {
    cmsReturns();

    results(PHARMACISTS)
        ->call('nextPage')
        ->assertJs("document.getElementById('results')?.scrollIntoView({ behavior: 'smooth' })");
});

it('disables Previous on the first page only', function () {
    cmsReturns();

    results(PHARMACISTS)->assertSeeHtml('wire:click="previousPage" wire:loading.attr="disabled" disabled');
    results([...PHARMACISTS, 'page' => '2'])->assertDontSeeHtml('wire:click="previousPage" wire:loading.attr="disabled" disabled');
});

it('does not go before the first page or past the last', function () {
    cmsReturns();

    results(PHARMACISTS)->call('previousPage')->assertSet('page', 1);
    results([...PHARMACISTS, 'page' => '24'])->call('nextPage')->assertSet('page', 24);
});

it('offers Next only after a full page and before the last page', function () {
    // A fake that answers by skip and limit, so page 24 gets its own 50 rows.
    fakeCmsWithRows();
    results(PHARMACISTS)->assertSeeHtml('wire:click="nextPage"');
    results([...PHARMACISTS, 'page' => '24'])
        ->assertDontSeeHtml('wire:click="nextPage"')
        ->assertSee('(maximum 1,200)');
});

it('hides Next when a page comes back short', function () {
    cmsReturnsRecords(10);

    results(PHARMACISTS)
        ->assertSee('Results 1 – 10')
        ->assertDontSeeHtml('wire:click="nextPage"');
});

it('says when there are no providers, or no more on this page', function () {
    cmsReturnsRecords(0);

    results(PHARMACISTS)->assertSee('No providers found');
    results([...PHARMACISTS, 'page' => '2'])->assertSee('No more results');
});

// Rows

it('shows a provider\'s details without asking CMS again', function () {
    cmsReturns();

    results(PHARMACISTS)
        ->assertDontSee('Mrs. MARY JO EXAMPLE')
        ->call('toggleProvider', '9000000002')
        ->assertSee('Mrs. MARY JO EXAMPLE')
        ->assertSee('Mailing address')
        ->call('toggleProvider', '9000000002')
        ->assertDontSee('Mrs. MARY JO EXAMPLE');

    Http::assertSentCount(1);
});

it('keeps several rows open at once', function () {
    cmsReturns();

    results(PHARMACISTS)
        ->call('toggleProvider', '9000000001')
        ->call('toggleProvider', '9000000002')
        ->assertSet('expanded', ['9000000001', '9000000002'])
        ->call('toggleProvider', '9000000001')
        ->assertSet('expanded', ['9000000002']);
});

it('ignores an NPI that is not on the page', function () {
    cmsReturns();

    results(PHARMACISTS)
        ->call('toggleProvider', '9999999999')
        ->assertSet('expanded', []);
});

it('closes open rows when the page changes', function () {
    cmsReturns();

    results(PHARMACISTS)
        ->call('toggleProvider', '9000000002')
        ->call('nextPage')
        ->assertSet('expanded', []);
});

it('explains a provider whose search matched another address', function () {
    cmsReturns();

    results(PHARMACISTS)->assertSee('Matched on mailing address: TALLAHASSEE, FL 32312-0001');
});

// Problems at CMS

it('shows the friendly message when CMS fails', function () {
    cmsReturns(Http::response('Server Error', 500));

    results(PHARMACISTS)
        ->assertSee('The NPI Registry is not available right now. Please try again later.')
        ->assertSee('Modify search');
});

it('shows CMS\'s errors about the search', function () {
    cmsReturns(Http::response(['Errors' => [
        ['description' => 'No taxonomy codes found with entered description', 'field' => 'taxonomy_description', 'number' => '14'],
    ]]));

    results(['taxonomy_description' => 'nosuchspecialty'])
        ->assertSee('No specialty matches that description.');
});

// Safety

it('escapes search text from the URL instead of running it', function () {
    // Taxonomy has no character rule (the API checks it), so this is valid
    // and reaches the summary line and the Modify search link.
    cmsReturns();

    $this->get(route('results', ['taxonomy_description' => '<b>x</b>']))
        ->assertOk()
        ->assertDontSee('<b>x</b>', escape: false)
        ->assertSee('&lt;b&gt;x&lt;/b&gt;', escape: false);
});

it('links Modify search to the form filled with the same search', function () {
    cmsReturns();

    results(PHARMACISTS)->assertSeeHtml(e(route('search', ['taxonomy_description' => 'pharmacist', 'city' => 'Tallahassee', 'state' => 'FL'])));
});

it('shows a provider\'s other identifiers when the record has some', function () {
    // No real record has had any (PLAN.md, A10), so one is added to the fake page here.
    $page = json_decode(file_get_contents(base_path('tests/Fixtures/npi/tallahassee-pharmacists-anonymized.json')), true);
    $page['results'] = array_map(fn (array $record): array => $record['number'] === '9000000002'
        ? [...$record, 'identifiers' => [['code' => '05', 'desc' => 'MEDICAID', 'identifier' => 'TEST55501', 'state' => 'FL', 'issuer' => '']]]
        : $record, $page['results']);
    cmsReturns(Http::response($page));

    results(PHARMACISTS)
        ->assertDontSee('TEST55501')
        ->call('toggleProvider', '9000000002')
        ->assertSee('Other identifiers')
        ->assertSee('MEDICAID')
        ->assertSee('TEST55501');
});

it('leaves out the other identifiers section when the record has none', function () {
    cmsReturns();

    results(PHARMACISTS)
        ->call('toggleProvider', '9000000002')
        ->assertSee('Mailing address')
        ->assertDontSee('Other identifiers');
});

it('shows results 1,051 to 1,100 on page 22, not page 21\'s again', function () {
    // CMS never skips more than 1,000 rows (PLAN.md, A1); fakeCmsWithRows() does the same.
    fakeCmsWithRows();

    results([...PHARMACISTS, 'page' => '22'])
        ->assertSee('Results 1,051 – 1,100')
        ->assertSee('9000001051')
        ->assertSee('9000001100')
        ->assertDontSee('9000001050');
});

// Results per page (PLAN.md, "Why the page size is chosen on the form").

it('shows the chosen number of results per page', function () {
    fakeCmsWithRows();

    results([...PHARMACISTS, 'per_page' => '100', 'page' => '2'])
        ->assertSee('Results 101 – 200')
        ->assertSee('9000000101')
        ->assertSee('9000000200')
        ->assertSeeHtml('wire:click="nextPage"');
});

it('stops at the last page for the chosen page size', function () {
    // 100 per page: page 12 holds results 1,101-1,200, so page 20 becomes page 12.
    fakeCmsWithRows();

    results([...PHARMACISTS, 'per_page' => '100', 'page' => '20'])
        ->assertSee('Results 1,101 – 1,200')
        ->assertSee('(maximum 1,200)')
        ->assertDontSeeHtml('wire:click="nextPage"');
});

it('shows the error and makes no call to CMS when results per page is not on the list', function () {
    cmsReturns();

    results([...PHARMACISTS, 'per_page' => '75'])
        ->assertSee('Choose 50, 100, 150 or 200 results per page.')
        ->assertSee('Modify search');

    Http::assertNothingSent();
});

it('keeps results per page in the Modify search link', function () {
    cmsReturns();

    results([...PHARMACISTS, 'per_page' => '100'])
        ->assertSeeHtml(e(route('search', [...PHARMACISTS, 'per_page' => '100'])));
});

// Exact matches only (PLAN.md, "Why one Exact matches only box").

it('searches as typed and says so when exact matches only is checked', function () {
    cmsReturns();

    results([...PHARMACISTS, 'exact' => '1'])
        ->assertSee('Exact matches only');

    expect(lastQuerySent())->toMatchArray(['city' => 'Tallahassee']);
});

it('keeps exact matches only in the Modify search link', function () {
    cmsReturns();

    results([...PHARMACISTS, 'exact' => '1'])
        ->assertSeeHtml(e(route('search', [...PHARMACISTS, 'exact' => '1'])));
});
