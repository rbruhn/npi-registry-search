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
        'last_name' => 'smith',
        'city' => 'Tallahassee',
        'state' => 'FL',
        'postal_code' => '323041669',
        'address_purpose' => 'PRIMARY',
        'exact' => '1',
    ]);

    expect($criteria->summary())->toBe([
        'NPI' => '9000000001',
        'Provider type' => 'Individual',
        'Taxonomy' => 'pharmacist',
        'First name' => 'robert',
        'Last name' => 'smith',
        'City' => 'Tallahassee',
        'State' => 'Florida',
        'ZIP' => '32304-1669',
        'Address type' => 'Primary practice location',
        'Matching' => 'Exact matches only',
    ]);
});

it('labels the organization name, and says nothing about matching unless it is exact', function () {
    expect(SearchCriteria::fromArray(['organization_name' => 'walgreen*'])->summary())
        ->toBe(['Organization' => 'walgreen*']);
});

it('leaves results per page out of the summary', function () {
    expect(SearchCriteria::fromArray(['last_name' => 'smith', 'per_page' => '100'])->summary())
        ->toBe(['Last name' => 'smith']);
});
