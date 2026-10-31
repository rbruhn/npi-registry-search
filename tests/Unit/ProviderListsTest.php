<?php

use App\Npi\Data\ApiValue;
use App\Npi\Data\Endpoint;
use App\Npi\Data\Identifier;
use App\Npi\Data\OtherName;
use App\Npi\Data\Provider;
use App\Npi\Data\Taxonomy;

covers(Provider::class, Taxonomy::class, OtherName::class, Endpoint::class, Identifier::class, ApiValue::class);

// The details panel's lists. SAMPLE HOSPICE CARE INC is a hand-made fake
// record using the field names and quirks seen in real API responses: its
// primary taxonomy is listed second, it has other names and two endpoints,
// one full and one with missing fields and empty descriptions.

function sampleHospice(): Provider
{
    return Provider::fromApi(npiFixtureRecord('9000000101', 'sample-hospice-with-lists.json'));
}

it('picks the primary taxonomy by its flag, not its position', function () {
    // The real API lists the primary taxonomy later in about 1 in 4 records with several.
    $taxonomy = sampleHospice()->primaryTaxonomy;

    expect($taxonomy->code)->toBe('251G00000X')
        ->and($taxonomy->description)->toBe('Hospice Care, Community Based');
});

it('lists every taxonomy in the order CMS gives them', function () {
    $taxonomies = sampleHospice()->taxonomies;

    expect($taxonomies)->toHaveCount(2)
        ->and($taxonomies[0]->code)->toBe('261QM0801X')
        ->and($taxonomies[0]->description)->toBe('Clinic/Center, Mental Health (Including Community Mental Health Center)')
        ->and($taxonomies[0]->state)->toBe('FL')
        ->and($taxonomies[0]->license)->toBeNull()
        ->and($taxonomies[0]->primary)->toBeFalse()
        ->and($taxonomies[1]->license)->toBe('TEST90001')
        ->and($taxonomies[1]->primary)->toBeTrue();
});

it('falls back to the first taxonomy when none is flagged primary', function () {
    $provider = Provider::fromApi([
        'number' => '9000000099',
        'enumeration_type' => 'NPI-1',
        'taxonomies' => [
            ['code' => '183500000X', 'desc' => 'Pharmacist', 'primary' => false],
            ['code' => '1835P0018X', 'desc' => 'Pharmacist, Pharmacotherapy', 'primary' => false],
        ],
    ]);

    expect($provider->primaryTaxonomy->description)->toBe('Pharmacist');
});

it('has no primary taxonomy when there are none', function () {
    $provider = Provider::fromApi(['number' => '9000000099', 'enumeration_type' => 'NPI-1']);

    expect($provider->primaryTaxonomy)->toBeNull()
        ->and($provider->taxonomies)->toBe([]);
});

it('lists an organization\'s other names with their type', function () {
    $otherNames = sampleHospice()->otherNames;

    expect($otherNames)->toHaveCount(2)
        ->and($otherNames[0]->type)->toBe('Doing Business As')
        ->and($otherNames[0]->name)->toBe('SAMPLE HOSPICE OF TALLAHASSEE')
        ->and($otherNames[1]->type)->toBe('Other Name')
        ->and($otherNames[1]->name)->toBe('SAMPLE CARE PARTNERS');
});

it('lists an individual\'s former name the same way as their name', function () {
    // MARY JO EXAMPLE's former name: Mrs. MARY FORMER OLDNAME, suffix "--", credential R.PH.
    $otherNames = Provider::fromApi(npiFixtureRecord('9000000002'))->otherNames;

    expect($otherNames)->toHaveCount(1)
        ->and($otherNames[0]->type)->toBe('Former Name')
        ->and($otherNames[0]->name)->toBe('Mrs. MARY FORMER OLDNAME, R.PH.');
});

it('describes a full endpoint in words', function () {
    $endpoint = sampleHospice()->endpoints[0];

    expect($endpoint->type)->toBe('Direct Messaging Address')
        ->and($endpoint->endpoint)->toBe('intake@direct.sample-hospice.test')
        ->and($endpoint->description)->toBe('INTAKE DIRECT ADDRESS')
        ->and($endpoint->use)->toBe('Health Information Exchange (HIE)')
        ->and($endpoint->contentType)->toBe('CCDA DOCUMENTS')
        ->and($endpoint->affiliation)->toBe('SAMPLE HEALTH NETWORK')
        ->and($endpoint->location)->toBe('510 SAMPLE PKWY, TALLAHASSEE, FL 32308-0002');
});

it('copes with an endpoint whose fields are missing or empty', function () {
    // Real endpoints often leave use and content type out, or send "".
    $endpoint = sampleHospice()->endpoints[1];

    expect($endpoint->type)->toBe('FHIR URL')
        ->and($endpoint->endpoint)->toBe('https://fhir.sample-hospice.test/r4')
        ->and($endpoint->description)->toBeNull()
        ->and($endpoint->use)->toBeNull()
        ->and($endpoint->contentType)->toBeNull()
        ->and($endpoint->affiliation)->toBe('No')
        ->and($endpoint->location)->toBe('500 SAMPLE PKWY, SUITE 200, TALLAHASSEE, FL 32308-0001');
});

it('shows the specific description when the use is Other', function () {
    $endpoint = Endpoint::fromApi([
        'endpoint' => 'https://exchange.sample-hospice.test',
        'endpointType' => 'OTHERS',
        'endpointTypeDescription' => 'Other URL',
        'use' => 'OTHER',
        'useDescription' => 'Other',
        'useOtherDescription' => 'REFERRALS',
    ]);

    expect($endpoint->use)->toBe('REFERRALS');
});

it('falls back to the codes when an endpoint has no descriptions', function () {
    $endpoint = Endpoint::fromApi([
        'endpoint' => 'intake@direct.sample-hospice.test',
        'endpointType' => 'DIRECT',
        'use' => 'HIE',
        'contentType' => 'CSV',
        'contentTypeDescription' => '',
    ]);

    expect($endpoint->type)->toBe('DIRECT')
        ->and($endpoint->use)->toBe('HIE')
        ->and($endpoint->contentType)->toBe('CSV')
        ->and($endpoint->affiliation)->toBeNull()
        ->and($endpoint->location)->toBeNull();
});

it('has no other names or endpoints when the record has none', function () {
    $provider = Provider::fromApi(npiFixtureRecord('9000000001'));

    expect($provider->otherNames)->toBe([])
        ->and($provider->endpoints)->toBe([]);
});

// Other identifiers. About 5,600 real records had none (PLAN.md, A10), so these
// records are hand-made, with the field names the API page documents
// (identifier, code, desc, state, issuer). How CMS spells desc is a guess; the
// code only falls back to it.

function withIdentifiers(array $identifiers): Provider
{
    return Provider::fromApi(['number' => '9000000099', 'enumeration_type' => 'NPI-1', 'identifiers' => $identifiers]);
}

it('lists other identifiers with their issuer, state and number, in CMS order', function () {
    $identifiers = withIdentifiers([
        ['code' => '05', 'desc' => 'MEDICAID', 'identifier' => 'TEST55501', 'state' => 'FL', 'issuer' => ''],
        ['code' => '01', 'desc' => 'OTHER', 'identifier' => 'TEST55502', 'state' => 'GA', 'issuer' => 'SAMPLE HEALTH PLAN'],
    ])->identifiers;

    expect($identifiers)->toHaveCount(2)
        ->and($identifiers[0]->issuer)->toBe('MEDICAID')
        ->and($identifiers[0]->state)->toBe('FL')
        ->and($identifiers[0]->number)->toBe('TEST55501')
        ->and($identifiers[1]->issuer)->toBe('SAMPLE HEALTH PLAN')
        ->and($identifiers[1]->state)->toBe('GA')
        ->and($identifiers[1]->number)->toBe('TEST55502');
});

it('falls back to the type code when an identifier has no issuer or description', function () {
    $identifier = withIdentifiers([['code' => '05', 'desc' => '--', 'identifier' => 'TEST55503']])->identifiers[0];

    expect($identifier->issuer)->toBe('05')
        ->and($identifier->state)->toBeNull()
        ->and($identifier->number)->toBe('TEST55503');
});

it('skips identifiers without a number and entries that are not objects', function () {
    $identifiers = withIdentifiers([
        ['code' => '05', 'desc' => 'MEDICAID', 'identifier' => '--', 'state' => 'FL'],
        ['code' => '05', 'desc' => 'MEDICAID', 'state' => 'FL'],
        'TEST55504',
        ['code' => '05', 'desc' => 'MEDICAID', 'identifier' => 'TEST55505', 'state' => 'FL'],
    ])->identifiers;

    expect($identifiers)->toHaveCount(1)
        ->and($identifiers[0]->number)->toBe('TEST55505');
});

it('has no other identifiers when the list is empty, as in every real record checked', function () {
    expect(Provider::fromApi(npiFixtureRecord('9000000001'))->identifiers)->toBe([]);
});
