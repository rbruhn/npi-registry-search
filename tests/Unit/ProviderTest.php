<?php

use App\Npi\Data\Address;
use App\Npi\Data\ApiValue;
use App\Npi\Data\Provider;

covers(Provider::class, Address::class, ApiValue::class);

// Fake records with the real API's structure, from
// tests/Fixtures/npi/tallahassee-pharmacists-anonymized.json.

it('names an individual with middle name and credential, and adds the prefix to the full name', function () {
    // DREW LEE TESTER, Dr., credential PharmD
    $provider = Provider::fromApi(npiFixtureRecord('9000000003'));

    expect($provider->npi)->toBe('9000000003')
        ->and($provider->isOrganization)->toBeFalse()
        ->and($provider->type)->toBe('Individual')
        ->and($provider->name)->toBe('DREW LEE TESTER, PharmD')
        ->and($provider->fullName)->toBe('Dr. DREW LEE TESTER, PharmD');
});

it('includes a name suffix before the credential', function () {
    // CHRIS ALAN PLACEHOLDER, suffix Jr., credential PharmD
    expect(Provider::fromApi(npiFixtureRecord('9000000004'))->name)->toBe('CHRIS ALAN PLACEHOLDER Jr., PharmD');
});

it('copes with odd values without breaking', function () {
    // CMS always sends text, lists of objects and a named official, but one
    // malformed record must not break the results page.
    $provider = Provider::fromApi([
        'number' => '9000000099',
        'enumeration_type' => 'NPI-1',
        'basic' => ['first_name' => ['JOHN'], 'last_name' => '  SAMPLE  ', 'credential' => ' PharmD '],
        'practiceLocations' => [null, 'not an address', ['address_1' => '100 SAMPLE ST', 'city' => 'MADISON']],
        'endpoints' => ['not an endpoint', ['endpoint' => 'intake@direct.sample.test', 'endpointType' => 'DIRECT']],
        'other_names' => [
            'not a name',
            ['type' => 'Former Name', 'first_name' => '--', 'last_name' => ''],
            ['type' => 'Former Name', 'credential' => 'R.PH.'],
            ['type' => 'Former Name', 'first_name' => 'JOHN', 'last_name' => 'OLDNAME'],
        ],
    ]);

    // Bad entries are skipped; good ones after them are kept, as a plain list.
    expect($provider->name)->toBe('SAMPLE, PharmD')
        ->and($provider->secondaryAddresses)->toHaveCount(1)
        ->and($provider->secondaryAddresses[0]->city)->toBe('MADISON')
        ->and($provider->endpoints)->toHaveCount(1)
        ->and($provider->endpoints[0]->endpoint)->toBe('intake@direct.sample.test')
        ->and($provider->otherNames)->toHaveCount(1)
        ->and($provider->otherNames[0]->name)->toBe('JOHN OLDNAME');
});

it('has no authorized official when an organization record names none', function () {
    $provider = Provider::fromApi([
        'number' => '9000000099',
        'enumeration_type' => 'NPI-2',
        'basic' => ['organization_name' => 'SAMPLE PHARMACY LLC', 'authorized_official_title_or_position' => 'Owner'],
    ]);

    expect($provider->authorizedOfficial)->toBeNull();
});

it('treats the "--" placeholder as empty', function () {
    // JOHN SAMPLE, Mr., name_suffix "--", no middle name or credential
    $provider = Provider::fromApi(npiFixtureRecord('9000000001'));

    expect($provider->name)->toBe('JOHN SAMPLE')
        ->and($provider->fullName)->toBe('Mr. JOHN SAMPLE');
});

it('picks addresses by address_purpose when the mailing address is listed first', function () {
    // MARY JO EXAMPLE: addresses = [MAILING Tallahassee, LOCATION Crawfordville]
    $provider = Provider::fromApi(npiFixtureRecord('9000000002'));

    expect($provider->primaryAddress->lines)->toBe(['140 MOCK LN'])
        ->and($provider->primaryAddress->city)->toBe('CRAWFORDVILLE')
        ->and($provider->mailingAddress->lines)->toBe(['130 DEMO BLVD'])
        ->and($provider->mailingAddress->city)->toBe('TALLAHASSEE');
});

it('picks addresses by address_purpose when the practice address is listed first', function () {
    // DREW LEE TESTER: addresses = [LOCATION, MAILING], both in Tallahassee
    $provider = Provider::fromApi(npiFixtureRecord('9000000003'));

    expect($provider->primaryAddress->lines)->toBe(['170 SAMPLE ST'])
        ->and($provider->mailingAddress->lines)->toBe(['180 EXAMPLE AVE']);
});

it('takes secondary practice locations from practiceLocations only', function () {
    // CHRIS ALAN PLACEHOLDER: primary in Madison, one secondary location in Tallahassee.
    // Secondary locations are also labeled LOCATION; what makes them secondary
    // is being in practiceLocations, so they must never become the primary.
    $provider = Provider::fromApi(npiFixtureRecord('9000000004'));

    expect($provider->primaryAddress->city)->toBe('MADISON')
        ->and($provider->mailingAddress->lines)->toBe(['430 FICTION CT'])
        ->and($provider->secondaryAddresses)->toHaveCount(1)
        ->and($provider->secondaryAddresses[0]->lines)->toBe(['450 SAMPLE ST'])
        ->and($provider->secondaryAddresses[0]->city)->toBe('TALLAHASSEE');
});

it('has no secondary locations when practiceLocations is empty', function () {
    expect(Provider::fromApi(npiFixtureRecord('9000000002'))->secondaryAddresses)->toBe([]);
});

it('copes with a record that has no addresses at all', function () {
    // Every field is optional in practice; one odd record must not break the list.
    $provider = Provider::fromApi(['number' => '9000000099', 'enumeration_type' => 'NPI-1']);

    expect($provider->primaryAddress)->toBeNull()
        ->and($provider->mailingAddress)->toBeNull()
        ->and($provider->secondaryAddresses)->toBe([]);
});

it('names an organization by its organization name, never its authorized official', function () {
    // SAMPLE HEALTH PHARMACY LLC, authorized official Dr. ALEX JORDAN OFFICIAL
    $provider = Provider::fromApi(npiFixtureRecord('9000000005'));

    expect($provider->isOrganization)->toBeTrue()
        ->and($provider->type)->toBe('Organization')
        ->and($provider->name)->toBe('SAMPLE HEALTH PHARMACY LLC')
        ->and($provider->fullName)->toBe('SAMPLE HEALTH PHARMACY LLC');
});
