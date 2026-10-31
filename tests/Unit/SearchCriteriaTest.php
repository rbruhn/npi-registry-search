<?php

use App\Npi\Data\SearchCriteria;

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

    expect($criteria->toQuery())->toBe([
        'taxonomy_description' => 'pharmacist',
        'city' => 'Tallahassee',
        'state' => 'FL',
    ]);
});

it('turns exact first name into use_first_name_alias=False', function () {
    $criteria = SearchCriteria::fromArray([
        'first_name' => 'robert',
        'exact_first_name' => '1',
        'last_name' => 'smith',
    ]);

    expect($criteria->toQuery())->toBe([
        'first_name' => 'robert',
        'use_first_name_alias' => 'False',
        'last_name' => 'smith',
    ]);
});

it('leaves exact first name out when there is no first name it can apply to', function (array $input, array $query) {
    // The API ignores the alias setting for wildcard first names, and it means
    // nothing without a first name, so it isn't sent.
    expect(SearchCriteria::fromArray($input)->toQuery())->toBe($query);
})->with([
    'wildcard first name' => [
        ['first_name' => 'rob*', 'exact_first_name' => '1'],
        ['first_name' => 'rob*'],
    ],
    'no first name' => [
        ['last_name' => 'smith', 'exact_first_name' => '1'],
        ['last_name' => 'smith'],
    ],
]);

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
