<?php

use App\Npi\Data\SearchCriteria;

covers(SearchCriteria::class);

// Feature tests because the labels come from config/npi.php, which needs the
// app booted.

it('describes the search for the results page', function () {
    $criteria = SearchCriteria::fromArray([
        'number' => '9000000001',
        'enumeration_type' => 'NPI-1',
        'taxonomy_description' => 'pharmacist',
        'first_name' => 'robert',
        'exact_first_name' => '1',
        'last_name' => 'smith',
        'city' => 'Tallahassee',
        'state' => 'FL',
        'postal_code' => '323041669',
        'address_purpose' => 'PRIMARY',
    ]);

    expect($criteria->summary())->toBe([
        'NPI' => '9000000001',
        'Provider type' => 'Individual',
        'Taxonomy' => 'pharmacist',
        'First name' => 'robert (exact)',
        'Last name' => 'smith',
        'City' => 'Tallahassee',
        'State' => 'Florida',
        'ZIP' => '32304-1669',
        'Address type' => 'Primary practice location',
    ]);
});

it('labels the organization name and leaves out exact when it does not apply', function () {
    expect(SearchCriteria::fromArray(['organization_name' => 'walgreen*'])->summary())
        ->toBe(['Organization' => 'walgreen*']);

    expect(SearchCriteria::fromArray(['first_name' => 'rob*', 'exact_first_name' => '1'])->summary())
        ->toBe(['First name' => 'rob*']);
});

it('leaves results per page out of the summary', function () {
    expect(SearchCriteria::fromArray(['last_name' => 'smith', 'per_page' => '100'])->summary())
        ->toBe(['Last name' => 'smith']);
});
