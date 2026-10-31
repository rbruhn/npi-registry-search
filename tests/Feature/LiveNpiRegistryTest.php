<?php

use App\Npi\Data\Provider;
use App\Npi\Data\SearchCriteria;
use App\Npi\NpiRegistry;
use App\Npi\NpiRegistryException;
use Illuminate\Support\Facades\Http;

// The only tests that call the real NPI Registry. They're excluded from normal
// runs and CI (phpunit.xml) and run with: php artisan test --group=live
//
// They check the shape of real responses, the things the fake fixtures in
// tests/Fixtures/npi/ copy, so a change at CMS shows up here instead of as a
// silent difference between the fixtures and reality. They assert no names or
// other personal values, and store nothing.

pest()->group('live');

beforeEach(function () {
    Http::allowStrayRequests(['https://npiregistry.cms.hhs.gov/*']);
});

it('returns records with the fields and codes the fixtures rely on', function () {
    $response = Http::get('https://npiregistry.cms.hhs.gov/api/', [
        'version' => '2.1',
        'taxonomy_description' => 'pharmacist',
        'city' => 'Tallahassee',
        'state' => 'FL',
        'limit' => 50,
    ]);

    $results = $response->json('results');
    expect($response->ok())->toBeTrue()
        ->and($results)->toBeArray()->not->toBeEmpty();

    foreach ($results as $record) {
        expect($record)->toHaveKeys(['number', 'enumeration_type', 'basic', 'addresses', 'practiceLocations', 'taxonomies', 'identifiers', 'other_names', 'endpoints'])
            ->and($record['number'])->toMatch('/\A[12]\d{9}\z/')
            ->and($record['enumeration_type'])->toBeIn(['NPI-1', 'NPI-2']);

        $purposes = array_column($record['addresses'], 'address_purpose');
        sort($purposes);
        expect($purposes)->toBe(['LOCATION', 'MAILING']);

        foreach ($record['taxonomies'] as $taxonomy) {
            expect($taxonomy['primary'])->toBeBool();
        }
    }
});

it('reports a search the API rejects as HTTP 200 with an Errors list', function () {
    $response = Http::get('https://npiregistry.cms.hhs.gov/api/', ['version' => '2.1', 'state' => 'FL']);

    expect($response->status())->toBe(200)
        ->and($response->json('Errors.0'))->toHaveKeys(['description', 'field', 'number'])
        ->and($response->json('Errors.0.field'))->toBe('state')
        ->and($response->json('Errors.0.number'))->toBe('07');
});

it('works end to end through NpiRegistry', function () {
    $providers = app(NpiRegistry::class)->search(SearchCriteria::fromArray([
        'taxonomy_description' => 'pharmacist',
        'city' => 'Tallahassee',
        'state' => 'FL',
    ]));

    expect($providers)->not->toBeEmpty()
        ->each->toBeInstanceOf(Provider::class);
    expect($providers[0]->primaryAddress)->not->toBeNull();
});

it('turns the unknown-specialty error into the plain message', function () {
    try {
        app(NpiRegistry::class)->search(SearchCriteria::fromArray(['taxonomy_description' => 'nosuchspecialtyxyz']));
        $this->fail('Expected an NpiRegistryException');
    } catch (NpiRegistryException $exception) {
        expect($exception->errors)->toBe(['taxonomy_description' => ['No specialty matches that description.']]);
    }
});
