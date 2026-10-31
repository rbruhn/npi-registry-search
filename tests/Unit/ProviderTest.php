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

it('names an organization by its organization name, never its authorized official', function () {
    // ACCESS MEDICAL HEALTH PLAN CORP LLC, authorized official Dr. EMMANUEL PATRICK INWANG
    $provider = Provider::fromApi(npiFixtureRecord('1619439049'));

    expect($provider->isOrganization)->toBeTrue()
        ->and($provider->type)->toBe('Organization')
        ->and($provider->name)->toBe('ACCESS MEDICAL HEALTH PLAN CORP LLC')
        ->and($provider->fullName)->toBe('ACCESS MEDICAL HEALTH PLAN CORP LLC');
});
