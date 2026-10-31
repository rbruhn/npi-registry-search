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
