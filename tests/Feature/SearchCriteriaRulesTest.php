<?php

use App\Npi\Data\SearchCriteria;
use App\Npi\Rules\NpiNumber;
use App\Npi\Rules\SearchText;
use App\Npi\Rules\ZipCode;
use Illuminate\Support\Facades\Validator;

covers(SearchCriteria::class, NpiNumber::class, SearchText::class, ZipCode::class);

/**
 * Validation errors for raw input, the same way the pages will check it:
 * through fromArray() first, then SearchCriteria::rules().
 *
 * @param  array<string, mixed>  $input
 * @return array<string, list<string>>
 */
function errorsFor(array $input): array
{
    return Validator::make(SearchCriteria::fromArray($input)->toArray(), SearchCriteria::rules())
        ->errors()
        ->toArray();
}

it('rejects hostile values in name and city fields', function (string $field, string $value) {
    expect(errorsFor([$field => $value]))->toHaveKey($field);
})->with([
    'first_name',
    'last_name',
    'organization_name',
    'city',
])->with([
    'script tag' => '<script>alert(1)</script>',
    'angle bracket' => 'smith<',
    'template injection' => '{{7*7}}',
    'log4j lookup' => '${jndi:ldap://example.com/a}',
    'SQL comment' => "' OR 1=1 --",
    'extra parameter' => 'smith&limit=200',
    'line break (header injection)' => "smith\r\nSet-Cookie: a=1",
    'null byte' => "smi\0th",
    'backslash' => 'smith\\jones',
    'pipe' => 'smith|jones',
    'exclamation mark' => 'smith!',
    'percent' => 'smith%20jones',
    'wildcard in the middle' => 'sm*ith',
    'wildcard after one character' => 's*',
    'over 100 characters' => str_repeat('a', 101),
]);

it('accepts an NPI of exactly 10 digits', function () {
    expect(errorsFor(['number' => '9000000001']))->toBe([]);
});

it('rejects an NPI that is not exactly 10 digits', function (string $number) {
    expect(errorsFor(['number' => $number]))->toHaveKey('number');
})->with([
    '9 digits' => '900000000',
    '11 digits' => '90000000011',
    'letter' => '90000000a1',
    'space inside' => '90000 00001',
    'wildcard' => '900000*',
]);

it('accepts a 5 or 9 digit ZIP, or 2 or more digits followed by *', function (string $zip) {
    expect(errorsFor(['postal_code' => $zip]))->toBe([]);
})->with([
    '5 digits' => '32304',
    '9 digits' => '323041669',
    'ZIP+4 with a dash' => '32304-1669',
    '2 digits and wildcard' => '32*',
    '3 digits and wildcard' => '323*',
]);

it('rejects any other ZIP', function (string $zip) {
    expect(errorsFor(['postal_code' => $zip]))->toHaveKey('postal_code');
})->with([
    '4 digits' => '3230',
    '6 digits' => '323041',
    '7 digits' => '3230416',
    'letter' => '32a04',
    'wildcard after 1 digit' => '3*',
    'wildcard alone' => '*',
    'wildcard in the middle' => '32*04',
    'dash in the wrong place' => '323-04',
]);

// Cross-field rules. An error about the search as a whole is reported under
// "search"; a conflict between fields is reported on the conflicting field.

it('requires at least one field', function () {
    expect(errorsFor([]))->toHaveKey('search');
});

it('accepts any one real field on its own', function (string $field, string $value) {
    expect(errorsFor([$field => $value]))->toBe([]);
})->with([
    'NPI' => ['number', '9000000001'],
    'taxonomy' => ['taxonomy_description', 'pharmacist'],
    'first name' => ['first_name', 'robert'],
    'last name' => ['last_name', 'smith'],
    'organization name' => ['organization_name', 'walgreen*'],
    'city' => ['city', 'Tallahassee'],
    'ZIP' => ['postal_code', '32304'],
]);

it('rejects state, provider type, address type and exact first name without a real field', function (array $input) {
    expect(errorsFor($input))->toHaveKey('search');
})->with([
    'state alone' => [['state' => 'FL']],
    'provider type alone' => [['enumeration_type' => 'NPI-1']],
    'address type alone' => [['address_purpose' => 'PRIMARY']],
    'exact first name alone' => [['exact_first_name' => '1']],
    'all four together' => [['state' => 'FL', 'enumeration_type' => 'NPI-1', 'address_purpose' => 'PRIMARY', 'exact_first_name' => '1']],
]);

it('rejects organization name together with a person name', function (string $nameField) {
    expect(errorsFor([$nameField => 'smith', 'organization_name' => 'walgreen*']))
        ->toHaveKey('organization_name');
})->with(['first_name', 'last_name']);

it('rejects organization name when the provider type is Individual', function () {
    expect(errorsFor(['enumeration_type' => 'NPI-1', 'organization_name' => 'walgreen*']))
        ->toHaveKey('organization_name');
});

it('rejects a person name when the provider type is Organization', function (string $nameField) {
    expect(errorsFor(['enumeration_type' => 'NPI-2', $nameField => 'smith']))
        ->toHaveKey($nameField);
})->with(['first_name', 'last_name']);

it('accepts a provider type with the names that match it', function (array $input) {
    expect(errorsFor($input))->toBe([]);
})->with([
    'Individual with last name' => [['enumeration_type' => 'NPI-1', 'last_name' => 'smith']],
    'Organization with organization name' => [['enumeration_type' => 'NPI-2', 'organization_name' => 'walgreen*']],
]);

it('accepts exact first name with or without a usable first name', function (array $input) {
    // Without a non-wildcard first name the checkbox has nothing to apply to,
    // so it is ignored when the query is built, not treated as an error.
    expect(errorsFor($input))->toBe([]);
})->with([
    'with a first name' => [['first_name' => 'robert', 'exact_first_name' => '1']],
    'with a wildcard first name' => [['first_name' => 'rob*', 'exact_first_name' => '1']],
    'with only a last name' => [['last_name' => 'smith', 'exact_first_name' => '1']],
]);

it('rejects any exact first name value other than 1', function () {
    expect(errorsFor(['first_name' => 'robert', 'exact_first_name' => 'yes']))
        ->toHaveKey('exact_first_name');
});

// Taxonomy description has no character rule: the API documentation doesn't
// define one, and the API checks it against the official taxonomy list
// itself. Only the length is limited.

it('leaves taxonomy description characters to the API', function (string $taxonomy) {
    expect(errorsFor(['taxonomy_description' => $taxonomy]))->toBe([]);
})->with([
    'slash' => 'Clinic/Center',
    'parentheses and slash' => 'Pharmacist Clinician (PhC)/ Clinical Pharmacy Specialist',
    'ampersand' => 'Physical Medicine & Rehabilitation',
    'partial word' => 'pharm',
    'one letter' => 'p',
    'wildcard' => 'pharm*',
    'a character the API rejects, left for it to reject' => 'pharm=',
    'exactly 200 characters' => str_repeat('a', 200),
]);

it('rejects a taxonomy description over 200 characters', function () {
    expect(errorsFor(['taxonomy_description' => str_repeat('a', 201)]))
        ->toHaveKey('taxonomy_description');
});

// The select fields are tested alongside a last name, since none of them
// may be searched on its own.

it('accepts every state code on the list', function () {
    foreach (array_keys(config('npi.states')) as $state) {
        expect(errorsFor(['last_name' => 'smith', 'state' => $state]))->toBe([], "State {$state}");
    }
});

it('rejects a state that is not on the list', function (string $state) {
    expect(errorsFor(['last_name' => 'smith', 'state' => $state]))->toHaveKey('state');
})->with([
    'unknown code' => 'XX',
    'full name' => 'Florida',
    'one letter' => 'F',
    'Canadian province' => 'ON',
]);

it('accepts both provider types', function (string $type) {
    // Taxonomy fits both types; a last name would conflict with Organization.
    expect(errorsFor(['taxonomy_description' => 'pharmacist', 'enumeration_type' => $type]))->toBe([]);
})->with(['NPI-1', 'NPI-2']);

it('rejects any other provider type', function (string $type) {
    expect(errorsFor(['last_name' => 'smith', 'enumeration_type' => $type]))->toHaveKey('enumeration_type');
})->with([
    'unknown type' => 'NPI-3',
    'label instead of code' => 'Individual',
]);

it('accepts the four address types', function (string $purpose) {
    expect(errorsFor(['city' => 'Tallahassee', 'address_purpose' => $purpose]))->toBe([]);
})->with(['PRIMARY', 'SECONDARY', 'LOCATION', 'MAILING']);

it('rejects any other address type', function (string $purpose) {
    expect(errorsFor(['city' => 'Tallahassee', 'address_purpose' => $purpose]))->toHaveKey('address_purpose');
})->with([
    'unknown type' => 'HOME',
    'the form\'s "Any" label' => 'ANY',
]);

it('accepts real names and places', function (string $field, string $value) {
    expect(errorsFor([$field => $value]))->toBe([]);
})->with([
    'apostrophe' => ['last_name', "O'Brien"],
    'hyphen' => ['last_name', 'Smith-Jones'],
    'spaces' => ['last_name', 'De La Cruz'],
    'suffix with period' => ['last_name', 'Smith Jr.'],
    'wildcard' => ['last_name', 'smi*'],
    'first name wildcard' => ['first_name', 'rob*'],
    'city with hyphen' => ['city', 'Winston-Salem'],
    'city with apostrophe' => ['city', "Coeur d'Alene"],
    'military city' => ['city', 'APO'],
    'organization with slash' => ['organization_name', 'CVS/pharmacy'],
    'organization with ampersand and comma' => ['organization_name', 'Smith & Sons, LLC'],
    'organization with at sign' => ['organization_name', 'Care @ Home'],
    'organization with number sign' => ['organization_name', '#1 Pharmacy'],
    'organization with quotes and parentheses' => ['organization_name', '"Best" Care (Tallahassee)'],
    'organization wildcard' => ['organization_name', 'walgreen*'],
    'exactly 100 characters' => ['last_name', str_repeat('a', 100)],
]);

it('accepts 50, 100, 150 or 200 results per page', function (string $perPage) {
    expect(errorsFor(['last_name' => 'smith', 'per_page' => $perPage]))->toBe([]);
})->with(['50', '100', '150', '200']);

it('rejects any other results per page', function (string $perPage) {
    expect(errorsFor(['last_name' => 'smith', 'per_page' => $perPage]))->toHaveKey('per_page');
})->with(['75', '0', '250', '-50', 'abc', '100.0']);

it('rejects results per page without a real field', function () {
    expect(errorsFor(['per_page' => '100']))->toHaveKey('search');
});
