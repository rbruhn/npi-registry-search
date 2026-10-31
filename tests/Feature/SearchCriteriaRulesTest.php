<?php

use App\Npi\Data\SearchCriteria;
use Illuminate\Support\Facades\Validator;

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
    'percent' => 'smith%20jones',
    'wildcard in the middle' => 'sm*ith',
    'wildcard after one character' => 's*',
    'over 100 characters' => str_repeat('a', 101),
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
