<?php

use App\Npi\Data\Address;
use App\Npi\Data\Provider;

covers(Address::class);

it('formats a U.S. address for display', function () {
    // MARY JO EXAMPLE's practice address: postal_code 323270002, phone and
    // fax already dashed, country United States.
    $address = Provider::fromApi(npiFixtureRecord('9000000002'))->primaryAddress;

    expect($address->state)->toBe('FL')
        ->and($address->postalCode)->toBe('32327-0002')
        ->and($address->cityStateZip)->toBe('CRAWFORDVILLE, FL 32327-0002')
        ->and($address->phone)->toBe('850-555-0105')
        ->and($address->fax)->toBe('850-555-0106')
        ->and($address->country)->toBeNull();
});

it('links to the address on Google Maps, like the official registry', function () {
    $address = Provider::fromApi(npiFixtureRecord('9000000002'))->primaryAddress;

    expect($address->mapUrl)
        ->toBe('https://www.google.com/maps/search/?api=1&query=140%20MOCK%20LN%2C%20CRAWFORDVILLE%2C%20FL%2032327-0002');
});

it('has no fax when the record has none', function () {
    // DREW LEE TESTER's practice address has no fax_number.
    expect(Provider::fromApi(npiFixtureRecord('9000000003'))->primaryAddress->fax)->toBeNull();
});

it('adds dashes to a 10-digit phone number given without them', function () {
    $address = Address::fromApi(['telephone_number' => '8505550199', 'fax_number' => '(850) 555-0198']);

    expect($address->phone)->toBe('850-555-0199')
        ->and($address->fax)->toBe('850-555-0198');
});

it('leaves a 5-digit ZIP as it is', function () {
    $address = Address::fromApi(['city' => 'TALLAHASSEE', 'state' => 'FL', 'postal_code' => '32304']);

    expect($address->postalCode)->toBe('32304')
        ->and($address->cityStateZip)->toBe('TALLAHASSEE, FL 32304');
});

it('shows the country and keeps the postal code as given for a foreign address', function () {
    $address = Address::fromApi([
        'address_1' => '100 SAMPLE ST W',
        'city' => 'TORONTO',
        'state' => 'ON',
        'postal_code' => 'M5V 2T6',
        'country_code' => 'CA',
        'country_name' => 'Canada',
        'telephone_number' => '+1 416 555 0100',
    ]);

    expect($address->postalCode)->toBe('M5V 2T6')
        ->and($address->country)->toBe('Canada')
        ->and($address->phone)->toBe('+1 416 555 0100')
        ->and($address->mapUrl)->toBe('https://www.google.com/maps/search/?api=1&query=100%20SAMPLE%20ST%20W%2C%20TORONTO%2C%20ON%20M5V%202T6%2C%20Canada');
});

it('builds the display line from whatever parts the address has', function (array $address, array $lines, string $cityStateZip) {
    $address = Address::fromApi($address);

    expect($address->lines)->toBe($lines)
        ->and($address->cityStateZip)->toBe($cityStateZip);
})->with([
    'only a second street line' => [['address_2' => 'SUITE 5', 'city' => 'TALLAHASSEE', 'state' => 'FL'], ['SUITE 5'], 'TALLAHASSEE, FL'],
    'no city' => [['address_1' => '100 SAMPLE ST', 'state' => 'FL', 'postal_code' => '32304'], ['100 SAMPLE ST'], 'FL 32304'],
    'only a city' => [['city' => 'TALLAHASSEE'], [], 'TALLAHASSEE'],
]);
