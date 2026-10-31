<?php

use App\Npi\Data\AuthorizedOfficial;
use App\Npi\Data\Provider;

covers(Provider::class, AuthorizedOfficial::class);

// The details panel's fields, on fake records with the real API's structure,
// from tests/Fixtures/npi/tallahassee-pharmacists-anonymized.json.

it('shows an individual\'s codes as words and keeps the dates as CMS gives them', function () {
    // JOHN SAMPLE: status A, sex M, sole_proprietor YES, no certification_date
    $provider = Provider::fromApi(npiFixtureRecord('9000000001'));

    expect($provider->status)->toBe('Active')
        ->and($provider->sex)->toBe('Male')
        ->and($provider->soleProprietor)->toBe('Yes')
        ->and($provider->enumerationDate)->toBe('2014-02-25')
        ->and($provider->lastUpdated)->toBe('2014-02-25')
        ->and($provider->certificationDate)->toBeNull()
        ->and($provider->organizationSubpart)->toBeNull()
        ->and($provider->authorizedOfficial)->toBeNull();
});

it('shows sex F as Female', function () {
    // MARY JO EXAMPLE: sex F
    expect(Provider::fromApi(npiFixtureRecord('9000000002'))->sex)->toBe('Female');
});

it('shows the certification date when there is one', function () {
    // DREW LEE TESTER: certification_date 2020-11-30
    expect(Provider::fromApi(npiFixtureRecord('9000000003'))->certificationDate)->toBe('2020-11-30');
});

it('shows an organization\'s subpart and authorized official', function () {
    // SAMPLE HEALTH PHARMACY LLC: organizational_subpart NO; official
    // Dr. ALEX JORDAN OFFICIAL, Pharm.D, Director, phone 8505550119
    $provider = Provider::fromApi(npiFixtureRecord('9000000005'));

    expect($provider->organizationSubpart)->toBe('No')
        ->and($provider->sex)->toBeNull()
        ->and($provider->soleProprietor)->toBeNull()
        ->and($provider->authorizedOfficial->name)->toBe('Dr. ALEX JORDAN OFFICIAL, Pharm.D')
        ->and($provider->authorizedOfficial->title)->toBe('Director')
        ->and($provider->authorizedOfficial->phone)->toBe('850-555-0119');
});

it('keeps a code it does not recognize as given', function () {
    // Rather than guess, an unexpected value is shown as CMS sent it.
    $provider = Provider::fromApi([
        'number' => '9000000099',
        'enumeration_type' => 'NPI-1',
        'basic' => ['status' => 'D', 'sex' => 'X', 'sole_proprietor' => 'X'],
    ]);

    expect($provider->status)->toBe('D')
        ->and($provider->sex)->toBe('X')
        ->and($provider->soleProprietor)->toBe('X');
});
