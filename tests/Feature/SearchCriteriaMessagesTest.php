<?php

use App\Npi\Data\SearchCriteria;
use App\Npi\Rules\NpiNumber;
use App\Npi\Rules\SearchText;
use App\Npi\Rules\ZipCode;

covers(SearchCriteria::class, NpiNumber::class, SearchText::class, ZipCode::class);

// The wording users see when a search isn't valid. SearchCriteria::validator()
// cleans the input and validates it with the rules and these messages; the
// search form and the results page both use it, so a hand-edited URL gets
// the same wording as the form.

it('explains each problem in plain words', function (array $input, string $field, string $message) {
    expect(SearchCriteria::validator($input)->errors()->get($field))->toBe([$message]);
})->with([
    'nothing to search by' => [
        [],
        'search',
        'Enter at least one of: NPI number, taxonomy, first name, last name, organization name, city or ZIP code. State, provider type and address type only narrow a search.',
    ],
    'state on its own' => [
        ['state' => 'FL'],
        'search',
        'Enter at least one of: NPI number, taxonomy, first name, last name, organization name, city or ZIP code. State, provider type and address type only narrow a search.',
    ],
    'NPI not 10 digits' => [['number' => '123'], 'number', 'An NPI number is exactly 10 digits.'],
    'ZIP not valid' => [['postal_code' => '32a04'], 'postal_code', 'Enter a 5 or 9 digit ZIP code, or the start of one followed by *, like 323*.'],
    'character not allowed in a name' => [
        ['last_name' => 'smith<'],
        'last_name',
        'Use letters, numbers, spaces and & \' : , / - ( ) . # " ; only, with * only at the end after 2 or more characters.',
    ],
    'wildcard too early' => [
        ['city' => 't*'],
        'city',
        'Use letters, numbers, spaces and & \' : , / - ( ) . # " ; only, with * only at the end after 2 or more characters.',
    ],
    'character not allowed in an organization name' => [
        ['organization_name' => 'sample<'],
        'organization_name',
        'Use letters, numbers, spaces and & \' : , / - ( ) . # " ; @ only, with * only at the end after 2 or more characters.',
    ],
    'name too long' => [['first_name' => str_repeat('a', 101)], 'first_name', 'Use 100 characters or fewer.'],
    'taxonomy too long' => [['taxonomy_description' => str_repeat('a', 201)], 'taxonomy_description', 'Use 200 characters or fewer.'],
    'state not on the list' => [['last_name' => 'smith', 'state' => 'XX'], 'state', 'Choose a state from the list.'],
    'provider type not on the list' => [['taxonomy_description' => 'pharmacist', 'enumeration_type' => 'NPI-3'], 'enumeration_type', 'Choose a provider type from the list.'],
    'address type not on the list' => [['city' => 'Tallahassee', 'address_purpose' => 'HOME'], 'address_purpose', 'Choose an address type from the list.'],
    'person and organization name together' => [
        ['last_name' => 'smith', 'organization_name' => 'walgreen*'],
        'organization_name',
        "Search by a person's name or an organization's name, not both.",
    ],
    'organization name for an individual' => [
        ['enumeration_type' => 'NPI-1', 'organization_name' => 'walgreen*'],
        'organization_name',
        "Organization name doesn't apply to individuals.",
    ],
    'person name for an organization' => [
        ['enumeration_type' => 'NPI-2', 'last_name' => 'smith'],
        'last_name',
        "First and last name don't apply to organizations.",
    ],
    'first name for an organization' => [
        ['enumeration_type' => 'NPI-2', 'first_name' => 'robert'],
        'first_name',
        "First and last name don't apply to organizations.",
    ],
    'results per page not on the list' => [
        ['last_name' => 'smith', 'per_page' => '75'],
        'per_page',
        'Choose 50, 100, 150 or 200 results per page.',
    ],
    'exact first name not checked or unchecked' => [
        ['first_name' => 'robert', 'exact_first_name' => 'yes'],
        'exact_first_name',
        'Exact first name is either checked or not.',
    ],
]);

it('gives one message per problem field', function () {
    // A long name with a bad character is reported once (length first), not twice.
    expect(SearchCriteria::validator(['last_name' => str_repeat('<', 101)])->errors()->get('last_name'))
        ->toBe(['Use 100 characters or fewer.']);
});

it('validates the cleaned-up input', function () {
    // Muñoz is checked as Munoz, so it passes the letters-only rule.
    expect(SearchCriteria::validator(['last_name' => 'Muñoz'])->passes())->toBeTrue();
});
