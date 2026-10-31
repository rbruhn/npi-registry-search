<?php

use App\Livewire\SearchForm;
use App\Livewire\SearchResults;

covers(SearchForm::class, SearchResults::class);

// What only a real browser shows: the address bar, the Back button, clicks,
// scrolling and JavaScript errors. The server-side page tests cover what each
// page contains; these cover how a user gets around. CMS is faked with
// fakeCmsWithRows(), which answers by skip and limit like the real API, so the
// rows are fake NPIs (row N is 9000000000 + N) and nothing reaches CMS.

// The pager is at the top and bottom of the results; its buttons hold an
// arrow as well as the word, so they're found by text within the button.
const NEXT = 'button:has-text("Next") >> nth=0';
const PREVIOUS = 'button:has-text("Previous") >> nth=0';

it('searches from the form and pages through the results with Next, Previous and Back', function () {
    fakeCmsWithRows();

    visit('/')
        ->fill('#field-city', 'Orange')
        ->press('Search')
        ->assertPathIs('/results')
        ->assertQueryStringHas('city', 'Orange')
        ->assertSee('Results 1 – 50')
        ->assertSee('9000000001')
        ->click(NEXT)
        ->assertSee('Results 51 – 100')
        ->assertQueryStringHas('page', '2')
        ->assertSee('9000000051')
        ->click(NEXT)
        ->assertSee('Results 101 – 150')
        ->click(PREVIOUS)
        ->assertSee('Results 51 – 100')
        ->assertQueryStringHas('page', '2');
});

it('goes back one page at a time with the browser\'s Back button', function () {
    fakeCmsWithRows();

    $page = visit('/results?city=Orange')
        ->assertSee('Results 1 – 50')
        ->click(NEXT)
        ->assertSee('Results 51 – 100')
        ->assertQueryStringHas('page', '2');

    $page->script('history.back()');

    $page->assertSee('Results 1 – 50')
        ->assertQueryStringMissing('page')
        ->assertPathIs('/results');
});

it('sends the results per page chosen on the form', function () {
    fakeCmsWithRows();

    visit('/')
        ->fill('#field-city', 'Orange')
        ->select('#field-perPage', '150')
        ->press('Search')
        ->assertQueryStringHas('per_page', '150')
        ->assertSee('Results 1 – 150')
        ->assertSee('9000000150');
});

it('opens a provider\'s details by clicking its NPI, and closes them again', function () {
    fakeCmsWithRows();

    visit('/results?city=Orange')
        ->assertDontSee('View on the official NPI Registry')
        ->click('[aria-controls="provider-9000000001-details"]')
        ->assertSee('View on the official NPI Registry')
        ->assertAttribute('[aria-controls="provider-9000000001-details"]', 'aria-expanded', 'true')
        ->click('button:has-text("Close") >> nth=0')
        ->assertDontSee('View on the official NPI Registry')
        ->assertAttribute('[aria-controls="provider-9000000001-details"]', 'aria-expanded', 'false');
});

it('scrolls back up to the results after Next at the bottom of the page', function () {
    fakeCmsWithRows();

    $page = visit('/results?city=Orange')->assertSee('Results 1 – 50');
    $page->script('window.scrollTo(0, document.body.scrollHeight)');

    // The bottom pager's Next, since the top one has scrolled out of view.
    $page->click('button:has-text("Next") >> nth=1')
        ->assertSee('Results 51 – 100')
        ->wait(1);

    expect($page->script("Math.abs(document.getElementById('results').getBoundingClientRect().top) < 100"))->toBeTrue();
});

it('shows the results as cards on a phone, without errors', function () {
    fakeCmsWithRows();

    visit('/results?city=Orange')
        ->on()->mobile()
        ->assertSee('Results 1 – 50')
        ->assertSee('9000000001')
        ->assertNoJavaScriptErrors();
});

it('loads the form and the results without JavaScript errors or console messages', function () {
    fakeCmsWithRows();

    visit(['/', '/results?city=Orange'])
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});
