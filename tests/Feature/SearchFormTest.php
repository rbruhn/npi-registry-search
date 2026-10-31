<?php

use App\Livewire\SearchForm;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

covers(SearchForm::class);

// The search page (/). It validates with SearchCriteria's rules and sends a
// valid search to /results with the criteria in the URL. It never calls CMS:
// that happens on the results page.

it('shows the search form at /', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Search NPI records');
});

it('sends a valid search to the results page with the criteria in the URL', function () {
    Livewire::test(SearchForm::class)
        ->set('lastName', 'smith')
        ->set('state', 'FL')
        ->call('search')
        ->assertHasNoErrors()
        ->assertRedirect(route('results', ['last_name' => 'smith', 'state' => 'FL']));

    Http::assertNothingSent();
});

it('cleans the search up the same way SearchCriteria does before sending it', function () {
    // Trimmed, accents converted, codes uppercased, the ZIP+4 dash dropped.
    Livewire::test(SearchForm::class)
        ->set('lastName', ' Muñoz ')
        ->set('state', 'fl')
        ->set('postalCode', '32304-1669')
        ->call('search')
        ->assertRedirect(route('results', ['last_name' => 'Munoz', 'state' => 'FL', 'postal_code' => '323041669']));
});

it('sends exact matches only as exact=1', function () {
    Livewire::test(SearchForm::class)
        ->set('firstName', 'robert')
        ->set('exact', true)
        ->call('search')
        ->assertRedirect(route('results', ['first_name' => 'robert', 'exact' => '1']));
});

it('stays on the form with an error at the top when nothing is filled in', function () {
    Livewire::test(SearchForm::class)
        ->call('search')
        ->assertHasErrors('search')
        ->assertNoRedirect();
});

it('shows each field error next to its field', function (string $property, string $value) {
    Livewire::test(SearchForm::class)
        ->set($property, $value)
        ->call('search')
        ->assertHasErrors($property)
        ->assertNoRedirect();
})->with([
    'NPI too short' => ['number', '123'],
    'script in last name' => ['lastName', '<script>alert(1)</script>'],
    'ZIP with a letter' => ['postalCode', '32a04'],
    'taxonomy over 200 characters' => ['taxonomyDescription', str_repeat('a', 201)],
]);

it('clears old errors before checking the search again', function () {
    // Fixing one field must not leave its old error showing.
    Livewire::test(SearchForm::class)
        ->set('number', '123')
        ->set('lastName', 'smith<')
        ->call('search')
        ->assertHasErrors(['number', 'lastName'])
        ->set('number', '9000000001')
        ->call('search')
        ->assertHasNoErrors('number')
        ->assertHasErrors('lastName');
});

it('opens More filters when one of its fields has a value', function (array $query, bool $open) {
    // After Modify search, a value in a closed section would be hidden.
    $form = Livewire::withQueryParams(['last_name' => 'smith', ...$query])->test(SearchForm::class);

    expect($form->instance()->showMoreFilters())->toBe($open);
})->with([
    'provider type' => [['enumeration_type' => 'NPI-1'], true],
    'organization name' => [['organization_name' => 'walgreen*', 'last_name' => null], true],
    'address type' => [['city' => 'Tallahassee', 'address_purpose' => 'PRIMARY'], true],
    'none of them' => [[], false],
]);

it('puts the person-and-organization conflict on organization name', function () {
    Livewire::test(SearchForm::class)
        ->set('lastName', 'smith')
        ->set('organizationName', 'walgreen*')
        ->call('search')
        ->assertHasErrors('organizationName')
        ->assertNoRedirect();
});

it('clears the name fields that no longer apply when the provider type changes', function () {
    // Otherwise a hidden field would still be sent and fail validation.
    Livewire::test(SearchForm::class)
        ->set('organizationName', 'walgreen*')
        ->set('enumerationType', 'NPI-1')
        ->assertSet('organizationName', '')
        ->set('firstName', 'robert')
        ->set('lastName', 'smith')
        ->set('exact', true)
        ->set('enumerationType', 'NPI-2')
        ->assertSet('firstName', '')
        ->assertSet('lastName', '')
        // Exact matches only applies to every field, so it stays.
        ->assertSet('exact', true);
});

it('hides the name fields that do not apply to the chosen provider type', function () {
    Livewire::test(SearchForm::class)
        ->set('enumerationType', 'NPI-1')
        ->assertDontSee('Organization name')
        ->set('enumerationType', 'NPI-2')
        ->assertDontSee('First name')
        ->assertDontSee('Last name')
        ->assertSee('Organization name');
});

it('fills the form from the URL, as Modify search does', function () {
    Livewire::withQueryParams(['last_name' => 'smith', 'first_name' => 'robert', 'exact' => '1', 'state' => 'FL'])
        ->test(SearchForm::class)
        ->assertSet('lastName', 'smith')
        ->assertSet('firstName', 'robert')
        ->assertSet('exact', true)
        ->assertSet('state', 'FL');
});

it('cleans a hand-edited URL the same way before filling the form', function () {
    // A select can only show a value that matches one of its options exactly.
    Livewire::withQueryParams(['state' => 'fl', 'enumeration_type' => 'npi-1', 'last_name' => ' smith '])
        ->test(SearchForm::class)
        ->assertSet('state', 'FL')
        ->assertSet('enumerationType', 'NPI-1')
        ->assertSet('lastName', 'smith');
});

it('ignores URL values that are not search fields or not text', function () {
    Livewire::withQueryParams(['limit' => '200', 'last_name' => ['smith']])
        ->test(SearchForm::class)
        ->assertSet('lastName', '');
});

it('escapes a script in the URL instead of running it', function () {
    $this->get('/?last_name='.urlencode('<script>alert(1)</script>'))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', escape: false);
});

it('clears every field and error', function () {
    Livewire::test(SearchForm::class)
        ->set('number', '123')
        ->call('search')
        ->assertHasErrors('number')
        ->set('lastName', 'smith')
        ->call('clear')
        ->assertSet('number', '')
        ->assertSet('lastName', '')
        ->assertHasNoErrors();
});

// Results per page (PLAN.md, "Why the page size is chosen on the form").

it('offers results per page, starting at 50', function () {
    Livewire::test(SearchForm::class)
        ->assertSet('perPage', '50')
        ->assertSee('Results per page');
});

it('gives each results-per-page choice its number as the value sent', function () {
    Livewire::test(SearchForm::class)
        ->assertSeeHtml('<option value="50">50</option>')
        ->assertSeeHtml('<option value="100">100</option>')
        ->assertSeeHtml('<option value="150">150</option>')
        ->assertSeeHtml('<option value="200">200</option>');
});

it('sends the chosen results per page to the results page', function () {
    Livewire::test(SearchForm::class)
        ->set('lastName', 'smith')
        ->set('perPage', '100')
        ->call('search')
        ->assertRedirect(route('results', ['last_name' => 'smith', 'per_page' => '100']));
});

it('fills results per page from the URL', function () {
    Livewire::withQueryParams(['last_name' => 'smith', 'per_page' => '150'])
        ->test(SearchForm::class)
        ->assertSet('perPage', '150');
});

it('rejects a results per page that is not on the list', function () {
    Livewire::test(SearchForm::class)
        ->set('lastName', 'smith')
        ->set('perPage', '75')
        ->call('search')
        ->assertHasErrors('perPage')
        ->assertNoRedirect();
});

// Exact matches only (PLAN.md, "Why one Exact matches only box").

it('offers exact matches only, unchecked to start, like the official site', function () {
    Livewire::test(SearchForm::class)
        ->assertSet('exact', false)
        ->assertSee('Exact matches only');
});
