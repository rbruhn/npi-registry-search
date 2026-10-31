<?php

use App\Npi\Data\Provider;

// Real records from tests/Fixtures/npi/tallahassee-pharmacists-page-1.json.

it('names an individual with middle name and credential, and adds the prefix to the full name', function () {
    // GEORGE EFFAT ABDO, Dr., credential PharmD
    $provider = Provider::fromApi(npiFixtureRecord('1417552357'));

    expect($provider->npi)->toBe('1417552357')
        ->and($provider->isOrganization)->toBeFalse()
        ->and($provider->type)->toBe('Individual')
        ->and($provider->name)->toBe('GEORGE EFFAT ABDO, PharmD')
        ->and($provider->fullName)->toBe('Dr. GEORGE EFFAT ABDO, PharmD');
});

it('treats the "--" placeholder as empty', function () {
    // OSITA ABANAH, Mr., name_suffix "--", no middle name or credential
    $provider = Provider::fromApi(npiFixtureRecord('1104241314'));

    expect($provider->name)->toBe('OSITA ABANAH')
        ->and($provider->fullName)->toBe('Mr. OSITA ABANAH');
});

it('picks addresses by address_purpose when the mailing address is listed first', function () {
    // RITA ABARBANEL: addresses = [MAILING Tallahassee, LOCATION Crawfordville]
    $provider = Provider::fromApi(npiFixtureRecord('1467662064'));

    expect($provider->primaryAddress->lines)->toBe(['961 WOODVILLE HWY'])
        ->and($provider->primaryAddress->city)->toBe('CRAWFORDVILLE')
        ->and($provider->mailingAddress->lines)->toBe(['3524 TRILLIUM CT'])
        ->and($provider->mailingAddress->city)->toBe('TALLAHASSEE');
});

it('picks addresses by address_purpose when the practice address is listed first', function () {
    // GEORGE ABDO: addresses = [LOCATION, MAILING], both in Tallahassee
    $provider = Provider::fromApi(npiFixtureRecord('1417552357'));

    expect($provider->primaryAddress->lines)->toBe(['1819 W TENNESSEE ST'])
        ->and($provider->mailingAddress->lines)->toBe(['1412 N M L KING JR BLVD']);
});

it('takes secondary practice locations from practiceLocations only', function () {
    // GEORGE ARMET: primary in Madison, one secondary location in Tallahassee.
    // Secondary locations are also labeled LOCATION; what makes them secondary
    // is being in practiceLocations, so they must never become the primary.
    $provider = Provider::fromApi(npiFixtureRecord('1295080695'));

    expect($provider->primaryAddress->city)->toBe('MADISON')
        ->and($provider->mailingAddress->lines)->toBe(['210 GRACE ST'])
        ->and($provider->secondaryAddresses)->toHaveCount(1)
        ->and($provider->secondaryAddresses[0]->lines)->toBe(['3531 THOMASVILLE RD'])
        ->and($provider->secondaryAddresses[0]->city)->toBe('TALLAHASSEE');
});

it('has no secondary locations when practiceLocations is empty', function () {
    expect(Provider::fromApi(npiFixtureRecord('1467662064'))->secondaryAddresses)->toBe([]);
});

it('copes with a record that has no addresses at all', function () {
    // Every field is optional in practice; one odd record must not break the list.
    $provider = Provider::fromApi(['number' => '1234567890', 'enumeration_type' => 'NPI-1']);

    expect($provider->primaryAddress)->toBeNull()
        ->and($provider->mailingAddress)->toBeNull()
        ->and($provider->secondaryAddresses)->toBe([]);
});

it('names an organization by its organization name, never its authorized official', function () {
    // ACCESS MEDICAL HEALTH PLAN CORP LLC, authorized official Dr. EMMANUEL PATRICK INWANG
    $provider = Provider::fromApi(npiFixtureRecord('1619439049'));

    expect($provider->isOrganization)->toBeTrue()
        ->and($provider->type)->toBe('Organization')
        ->and($provider->name)->toBe('ACCESS MEDICAL HEALTH PLAN CORP LLC')
        ->and($provider->fullName)->toBe('ACCESS MEDICAL HEALTH PLAN CORP LLC');
});
