<?php

use App\Npi\Data\Address;
use App\Npi\Data\Provider;

it('formats a U.S. address for display', function () {
    // RITA ABARBANEL's practice address: postal_code 323270706, phone and fax
    // already dashed, country United States.
    $address = Provider::fromApi(npiFixtureRecord('1467662064'))->primaryAddress;

    expect($address->state)->toBe('FL')
        ->and($address->postalCode)->toBe('32327-0706')
        ->and($address->cityStateZip)->toBe('CRAWFORDVILLE, FL 32327-0706')
        ->and($address->phone)->toBe('850-421-4040')
        ->and($address->fax)->toBe('850-421-4020')
        ->and($address->country)->toBeNull();
});

it('links to the address on Google Maps, like the official registry', function () {
    $address = Provider::fromApi(npiFixtureRecord('1467662064'))->primaryAddress;

    expect($address->mapUrl)
        ->toBe('https://www.google.com/maps/search/?api=1&query=961%20WOODVILLE%20HWY%2C%20CRAWFORDVILLE%2C%20FL%2032327-0706');
});

it('has no fax when the record has none', function () {
    // GEORGE ABDO's practice address has no fax_number.
    expect(Provider::fromApi(npiFixtureRecord('1417552357'))->primaryAddress->fax)->toBeNull();
});

it('adds dashes to a 10-digit phone number given without them', function () {
    $address = Address::fromApi(['telephone_number' => '8502221963', 'fax_number' => '(850) 222-1964']);

    expect($address->phone)->toBe('850-222-1963')
        ->and($address->fax)->toBe('850-222-1964');
});

it('leaves a 5-digit ZIP as it is', function () {
    $address = Address::fromApi(['city' => 'TALLAHASSEE', 'state' => 'FL', 'postal_code' => '32304']);

    expect($address->postalCode)->toBe('32304')
        ->and($address->cityStateZip)->toBe('TALLAHASSEE, FL 32304');
});

it('shows the country and keeps the postal code as given for a foreign address', function () {
    $address = Address::fromApi([
        'address_1' => '123 KING ST W',
        'city' => 'TORONTO',
        'state' => 'ON',
        'postal_code' => 'M5V 2T6',
        'country_code' => 'CA',
        'country_name' => 'Canada',
        'telephone_number' => '+1 416 555 0100',
    ]);

    expect($address->postalCode)->toBe('M5V 2T6')
        ->and($address->country)->toBe('Canada')
        ->and($address->phone)->toBe('+1 416 555 0100');
});
