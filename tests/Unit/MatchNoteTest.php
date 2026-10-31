<?php

use App\Npi\Data\Provider;
use App\Npi\Data\SearchCriteria;
use App\Npi\MatchNote;

covers(MatchNote::class);

// The note under the primary practice address when the search matched a
// different address. Fake records from tallahassee-pharmacists-anonymized.json:
//   9000000002 MARY JO EXAMPLE: mailing TALLAHASSEE FL 32312-0001,
//                               primary CRAWFORDVILLE FL 32327-0002
//   9000000004 CHRIS ALAN PLACEHOLDER: primary MADISON FL 32340-0032,
//                               secondary TALLAHASSEE FL 32309-0033,
//                               mailing TALLAHASSEE FL 32301-0031

function matchNote(string $npi, array $search): ?string
{
    return MatchNote::for(Provider::fromApi(npiFixtureRecord($npi)), SearchCriteria::fromArray($search));
}

it('says which other address matched when the primary practice address did not', function () {
    expect(matchNote('9000000002', ['city' => 'Tallahassee', 'state' => 'FL']))
        ->toBe('Matched on mailing address: TALLAHASSEE, FL 32312-0001');
});

it('has no note when the primary practice address matched', function () {
    expect(matchNote('9000000002', ['city' => 'Crawfordville', 'state' => 'FL']))->toBeNull();
});

it('has no note when the search had no city, state or ZIP', function () {
    expect(matchNote('9000000002', ['last_name' => 'example']))->toBeNull();
});

it('prefers a secondary practice location over the mailing address', function () {
    // Both are in Tallahassee; a practice location says more about where
    // the provider works than a mailing address does.
    expect(matchNote('9000000004', ['city' => 'Tallahassee']))
        ->toBe('Matched on secondary practice location: TALLAHASSEE, FL 32309-0033');
});

it('follows the chosen address type', function (string $addressType, ?string $note) {
    expect(matchNote('9000000004', ['city' => 'Tallahassee', 'address_purpose' => $addressType]))->toBe($note);
})->with([
    'mailing' => ['MAILING', 'Matched on mailing address: TALLAHASSEE, FL 32301-0031'],
    'secondary practice location' => ['SECONDARY', 'Matched on secondary practice location: TALLAHASSEE, FL 32309-0033'],
    'any practice location' => ['LOCATION', 'Matched on secondary practice location: TALLAHASSEE, FL 32309-0033'],
    // With PRIMARY, CMS only matched providers whose primary address fits,
    // so there is never another address to point to.
    'primary practice location' => ['PRIMARY', null],
]);

it('matches city case-insensitively and with a trailing wildcard', function (string $city) {
    expect(matchNote('9000000002', ['city' => $city]))
        ->toBe('Matched on mailing address: TALLAHASSEE, FL 32312-0001');
})->with(['tallahassee', 'TALLAHASSEE', 'tall*']);

it('matches a ZIP by its first digits, the way the API does', function (string $zip, ?string $note) {
    expect(matchNote('9000000002', ['postal_code' => $zip]))->toBe($note);
})->with([
    '5-digit ZIP of the mailing address' => ['32312', 'Matched on mailing address: TALLAHASSEE, FL 32312-0001'],
    '9-digit ZIP of the mailing address' => ['323120001', 'Matched on mailing address: TALLAHASSEE, FL 32312-0001'],
    'ZIP wildcard of the mailing address' => ['3231*', 'Matched on mailing address: TALLAHASSEE, FL 32312-0001'],
    'ZIP wildcard that also fits the primary' => ['323*', null],
]);

it('compares the state too', function () {
    // 9000000050 FINLEY FICTIONS: primary ATLANTA GA, mailing TALLAHASSEE FL.
    expect(matchNote('9000000050', ['taxonomy_description' => 'pharmacist', 'state' => 'FL']))
        ->toBe('Matched on mailing address: TALLAHASSEE, FL 32312-0096');
});

it('needs every searched field to match the same address', function () {
    // Tallahassee is the mailing city, but the ZIP is the primary address's,
    // so neither address matches both: no note rather than a wrong one.
    expect(matchNote('9000000002', ['city' => 'Tallahassee', 'postal_code' => '32327']))->toBeNull();
});

it('treats the searched city as the start of a name unless the search was exact', function () {
    // CMS matched Tallahass* to the Tallahassee mailing address.
    expect(matchNote('9000000002', ['city' => 'Tallahass']))
        ->toBe('Matched on mailing address: TALLAHASSEE, FL 32312-0001');

    expect(matchNote('9000000002', ['city' => 'Tallahass', 'exact' => '1']))->toBeNull();
});

it('explains an exact search too, comparing the whole city', function () {
    expect(matchNote('9000000002', ['city' => 'Tallahassee', 'exact' => '1']))
        ->toBe('Matched on mailing address: TALLAHASSEE, FL 32312-0001');
});

it('has no note when the provider has no other address to match', function () {
    // Only a primary practice address: no mailing address, no secondary locations.
    $provider = Provider::fromApi([
        'number' => '9000000099',
        'enumeration_type' => 'NPI-1',
        'addresses' => [['address_purpose' => 'LOCATION', 'city' => 'CRAWFORDVILLE', 'state' => 'FL']],
    ]);

    expect(MatchNote::for($provider, SearchCriteria::fromArray(['city' => 'Tallahassee'])))->toBeNull();
});
