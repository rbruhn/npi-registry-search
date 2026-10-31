<?php

use App\Npi\Data\SearchCriteria;

covers(SearchCriteria::class);

it('keeps only known search fields, trimmed, and ignores blank ones', function () {
    $criteria = SearchCriteria::fromArray([
        'last_name' => '  smith  ',
        'city' => 'Tallahassee',
        'state' => 'FL',
        'first_name' => '   ',
        'postal_code' => '',
        'limit' => '200',
        'skip' => '1000',
        'pretty' => 'on',
    ]);

    expect($criteria->toArray())->toBe([
        'last_name' => 'smith',
        'city' => 'Tallahassee',
        'state' => 'FL',
    ]);
});

it('converts accented letters to plain ones, which is all the API accepts', function () {
    $criteria = SearchCriteria::fromArray([
        'last_name' => 'Muñoz',
        'first_name' => 'José',
        'organization_name' => 'Café Pharmacy',
        'city' => 'Peñasco',
    ]);

    expect($criteria->toArray())->toBe([
        'first_name' => 'Jose',
        'last_name' => 'Munoz',
        'organization_name' => 'Cafe Pharmacy',
        'city' => 'Penasco',
    ]);
});

it('keeps a straight apostrophe and straightens a curly one', function () {
    expect(SearchCriteria::fromArray(['last_name' => "O'Conner"])->toArray())
        ->toBe(['last_name' => "O'Conner"]);

    // Phones and word processors often type U+2019 instead of '.
    expect(SearchCriteria::fromArray(['last_name' => 'O’Conner'])->toArray())
        ->toBe(['last_name' => "O'Conner"]);
});

it('drops the dash from a ZIP+4, since the API takes digits only', function () {
    expect(SearchCriteria::fromArray(['postal_code' => '32304-1669'])->toArray())
        ->toBe(['postal_code' => '323041669']);
});

it('leaves a dash anywhere else in a ZIP for validation to reject', function () {
    expect(SearchCriteria::fromArray(['postal_code' => '323-04'])->toArray())
        ->toBe(['postal_code' => '323-04']);
});

it('uppercases state, provider type and address type codes', function () {
    // The API ignores case, so fl and FL are the same search and should
    // share one URL and one cache key.
    $criteria = SearchCriteria::fromArray([
        'enumeration_type' => 'npi-1',
        'last_name' => 'smith',
        'state' => 'fl',
        'address_purpose' => 'primary',
    ]);

    expect($criteria->toArray())->toBe([
        'enumeration_type' => 'NPI-1',
        'last_name' => 'smith',
        'state' => 'FL',
        'address_purpose' => 'PRIMARY',
    ]);
});

it('builds the API query from the search fields', function () {
    $criteria = SearchCriteria::fromArray([
        'taxonomy_description' => 'pharmacist',
        'city' => 'Tallahassee',
        'state' => 'FL',
    ]);

    // Without Exact matches only, the city matches by its start (PLAN.md, D2).
    expect($criteria->toQuery())->toBe([
        'taxonomy_description' => 'pharmacist',
        'city' => 'Tallahassee*',
        'state' => 'FL',
    ]);
});

it('sends everything as typed, with nicknames off, for exact matches only', function () {
    $criteria = SearchCriteria::fromArray([
        'first_name' => 'robert',
        'last_name' => 'smith',
        'city' => 'Tallahassee',
        'exact' => '1',
    ]);

    expect($criteria->toQuery())->toBe([
        'first_name' => 'robert',
        'use_first_name_alias' => 'False',
        'last_name' => 'smith',
        'city' => 'Tallahassee',
    ]);
});

it('turns nicknames off only for a first name they can apply to', function (array $input, array $query) {
    // The API ignores the nickname setting for wildcard first names, and it
    // means nothing without a first name, so it isn't sent. Exact still
    // applies to the other fields: they're sent as typed.
    expect(SearchCriteria::fromArray($input)->toQuery())->toBe($query);
})->with([
    'wildcard first name' => [
        ['first_name' => 'rob*', 'exact' => '1'],
        ['first_name' => 'rob*'],
    ],
    'no first name' => [
        ['last_name' => 'smith', 'exact' => '1'],
        ['last_name' => 'smith'],
    ],
]);

it('survives a round trip through its URL values', function () {
    // The results URL and the Modify search link carry toArray(); reading
    // that back must give the same search.
    $criteria = SearchCriteria::fromArray([
        'first_name' => 'José',
        'last_name' => "O'Brien",
        'state' => 'fl',
        'postal_code' => '32304-1669',
        'exact' => '1',
    ]);

    expect(SearchCriteria::fromArray($criteria->toArray()))->toEqual($criteria);
});

it('gives the same cache key to the same search', function () {
    $a = SearchCriteria::fromArray(['last_name' => 'smith', 'state' => 'fl']);
    $b = SearchCriteria::fromArray(['state' => 'FL', 'last_name' => ' smith ']);

    expect($a->cacheKey())->toBe($b->cacheKey());
});

it('gives a different cache key to a different search', function () {
    $a = SearchCriteria::fromArray(['last_name' => 'smith', 'state' => 'FL']);
    $b = SearchCriteria::fromArray(['last_name' => 'smith', 'state' => 'GA']);

    expect($a->cacheKey())->not->toBe($b->cacheKey());
});

it('bases the cache key on what is sent to the API', function () {
    // A wildcard first name is sent as typed either way, and nicknames don't
    // apply to it, so these send the same query and share cached results.
    $a = SearchCriteria::fromArray(['first_name' => 'rob*']);
    $b = SearchCriteria::fromArray(['first_name' => 'rob*', 'exact' => '1']);

    expect($a->cacheKey())->toBe($b->cacheKey());

    // With a plain first name, Exact changes the query, so the key differs.
    $c = SearchCriteria::fromArray(['first_name' => 'robert']);
    $d = SearchCriteria::fromArray(['first_name' => 'robert', 'exact' => '1']);

    expect($c->cacheKey())->not->toBe($d->cacheKey());
});

it('ignores a field given as an array instead of failing', function () {
    // A hand-edited URL such as /results?last_name[]=smith&city=Tallahassee
    $criteria = SearchCriteria::fromArray([
        'last_name' => ['smith'],
        'city' => 'Tallahassee',
    ]);

    expect($criteria->toArray())->toBe([
        'city' => 'Tallahassee',
    ]);
});

// Results per page (PLAN.md, "Why the page size is chosen on the form").

it('keeps the chosen results per page in the URL values, and leaves out the default of 50', function (string $perPage, array $values) {
    expect(SearchCriteria::fromArray(['last_name' => 'smith', 'per_page' => $perPage])->toArray())->toBe($values);
})->with([
    '100' => ['100', ['last_name' => 'smith', 'per_page' => '100']],
    '50, the default' => ['50', ['last_name' => 'smith']],
]);

it('gives the page size, 50 when none was chosen', function () {
    expect(SearchCriteria::fromArray(['last_name' => 'smith', 'per_page' => '150'])->perPage())->toBe(150)
        ->and(SearchCriteria::fromArray(['last_name' => 'smith'])->perPage())->toBe(50);
});

it('does not send results per page to CMS', function () {
    expect(SearchCriteria::fromArray(['last_name' => 'smith', 'per_page' => '200'])->toQuery())
        ->toBe(['last_name' => 'smith*']);
});

// Exact matches only (PLAN.md, "Why one Exact matches only box"; D2). Without
// it, text fields match by their start, like the official site's default.

it('matches last name, organization name, city and ZIP by their start unless exact', function () {
    $criteria = SearchCriteria::fromArray([
        'number' => '9000000001',
        'taxonomy_description' => 'pharm',
        'first_name' => 'robert',
        'last_name' => 'smith',
        'organization_name' => 'walgreen',
        'city' => 'Orange',
        'state' => 'FL',
        'postal_code' => '32304',
    ]);

    expect($criteria->toQuery())->toBe([
        'number' => '9000000001',
        'taxonomy_description' => 'pharm',
        'first_name' => 'robert',
        'last_name' => 'smith*',
        'organization_name' => 'walgreen*',
        'city' => 'Orange*',
        'state' => 'FL',
        'postal_code' => '32304*',
    ]);
});

it('leaves a value as typed when it cannot or need not take a *', function (array $input, array $query) {
    expect(SearchCriteria::fromArray($input)->toQuery())->toBe($query);
})->with([
    'the user\'s own wildcard' => [['last_name' => 'smi*'], ['last_name' => 'smi*']],
    'one character: the API needs 2 before a *' => [['last_name' => 'S', 'city' => 'Orange'], ['last_name' => 'S', 'city' => 'Orange*']],
    'a ZIP+4, already a whole ZIP' => [['postal_code' => '323041669'], ['postal_code' => '323041669']],
]);

it('sends the first name as typed by default, so the API matches similar names and nicknames', function () {
    // Sent as typed, the API's own matching finds ROBERT and BOBBY for ROB, like
    // the official site's default; a * would switch that matching off.
    expect(SearchCriteria::fromArray(['first_name' => 'rob', 'last_name' => 'smith'])->toQuery())
        ->toBe(['first_name' => 'rob', 'last_name' => 'smith*']);
});

it('adds the * from 2 characters, the shortest the API allows before one', function () {
    expect(SearchCriteria::fromArray(['last_name' => 'sm'])->toQuery())->toBe(['last_name' => 'sm*']);
});

it('keeps the values as typed in the URL, adding the * only to the API query', function () {
    expect(SearchCriteria::fromArray(['city' => 'Orange'])->toArray())->toBe(['city' => 'Orange']);
});
