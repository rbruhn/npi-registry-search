<?php

use App\Livewire\SearchForm;
use App\Npi\Data\SearchCriteria;

covers(SearchCriteria::class, SearchForm::class);

// Each search field is listed in a few places: SearchCriteria::FIELDS (the
// whitelist and URL order), its validation rules, its summary label, and the
// form's field-to-property map. These checks fail when a field is added to
// one and not the others, before the form, URL, query and summary disagree.

it('gives every search field a property on the form, in the same order', function () {
    $properties = (new ReflectionClassConstant(SearchForm::class, 'PROPERTIES'))->getValue();

    expect(array_keys($properties))->toBe(SearchCriteria::FIELDS);

    foreach ($properties as $property) {
        expect(property_exists(SearchForm::class, $property))->toBeTrue("SearchForm has no \${$property} property");
    }
});

it('gives every search field a validation rule', function () {
    expect(array_values(array_diff(SearchCriteria::FIELDS, array_keys(SearchCriteria::rules()))))->toBe([]);
});

it('shows every search field in the summary except the page size', function () {
    $summary = SearchCriteria::fromArray([
        'number' => '9000000001',
        'enumeration_type' => 'NPI-1',
        'taxonomy_description' => 'pharmacist',
        'first_name' => 'robert',
        'last_name' => 'smith',
        'organization_name' => 'walgreen',
        'city' => 'Tallahassee',
        'state' => 'FL',
        'postal_code' => '32304',
        'address_purpose' => 'PRIMARY',
        'exact' => '1',
        'per_page' => '100',
    ])->summary();

    expect($summary)->toHaveCount(count(SearchCriteria::FIELDS) - 1);
});
