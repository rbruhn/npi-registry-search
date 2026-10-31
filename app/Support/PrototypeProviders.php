<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * TEMPORARY: sample data for the front-end prototype.
 *
 * Reads one saved page of NPI Registry results (real structure, fake people) and maps each record to the
 * plain object the Blade components display. The test-first build replaces this
 * with the Provider value object and the NpiRegistry service; delete this class then.
 */
class PrototypeProviders
{
    /**
     * @return list<object>
     */
    public static function page(?string $city = null): array
    {
        $json = json_decode(file_get_contents(base_path('tests/Fixtures/npi/tallahassee-pharmacists-anonymized.json')), true);

        return array_map(fn (array $result) => self::map($result, $city), $json['results'] ?? []);
    }

    private static function map(array $result, ?string $city): object
    {
        $basic = $result['basic'] ?? [];
        $isOrganization = ($result['enumeration_type'] ?? '') === 'NPI-2';

        $addresses = collect($result['addresses'] ?? []);
        $primary = self::address($addresses->firstWhere('address_purpose', 'LOCATION'), 'Primary practice location');
        $mailing = self::address($addresses->firstWhere('address_purpose', 'MAILING'), 'Mailing address');
        $secondary = array_map(
            fn (array $address) => self::address($address, 'Secondary practice location'),
            $result['practiceLocations'] ?? [],
        );

        $taxonomies = array_map(fn (array $taxonomy) => (object) [
            'primary' => (bool) ($taxonomy['primary'] ?? false),
            'code' => self::value($taxonomy['code'] ?? null),
            'desc' => self::value($taxonomy['desc'] ?? null),
            'state' => self::value($taxonomy['state'] ?? null),
            'license' => self::value($taxonomy['license'] ?? null),
        ], $result['taxonomies'] ?? []);

        $individualName = collect([
            $basic['first_name'] ?? null,
            $basic['middle_name'] ?? null,
            $basic['last_name'] ?? null,
            $basic['name_suffix'] ?? null,
        ])->map(self::value(...))->filter()->implode(' ');

        $credential = self::value($basic['credential'] ?? null);
        $name = $isOrganization
            ? (self::value($basic['organization_name'] ?? null) ?? 'Unnamed organization')
            : $individualName.($credential ? ', '.$credential : '');

        $prefix = self::value($basic['name_prefix'] ?? null);

        return (object) [
            'npi' => (string) $result['number'],
            'isOrganization' => $isOrganization,
            'typeLabel' => $isOrganization ? 'Organization' : 'Individual',
            'name' => $name,
            'fullName' => $isOrganization || ! $prefix ? $name : $prefix.' '.$name,
            'sex' => match ($basic['sex'] ?? null) {
                'M' => 'Male',
                'F' => 'Female',
                default => null,
            },
            'soleProprietor' => $isOrganization ? null : Str::title(self::value($basic['sole_proprietor'] ?? null) ?? ''),
            'organizationSubpart' => $isOrganization ? Str::title(self::value($basic['organizational_subpart'] ?? null) ?? '') : null,
            'status' => ($basic['status'] ?? null) === 'A' ? 'Active' : 'Deactivated',
            'enumerationDate' => self::value($basic['enumeration_date'] ?? null),
            'lastUpdated' => self::value($basic['last_updated'] ?? null),
            'certificationDate' => self::value($basic['certification_date'] ?? null),
            'authorizedOfficial' => $isOrganization ? (object) [
                'name' => collect([
                    $basic['authorized_official_name_prefix'] ?? null,
                    $basic['authorized_official_first_name'] ?? null,
                    $basic['authorized_official_last_name'] ?? null,
                ])->map(self::value(...))->filter()->implode(' '),
                'title' => self::value($basic['authorized_official_title_or_position'] ?? null),
                'phone' => self::phone($basic['authorized_official_telephone_number'] ?? null),
            ] : null,
            'primaryAddress' => $primary,
            'mailingAddress' => $mailing,
            'secondaryAddresses' => $secondary,
            'phone' => $primary?->phone,
            'primaryTaxonomy' => collect($taxonomies)->firstWhere('primary', true) ?? ($taxonomies[0] ?? null),
            'taxonomies' => $taxonomies,
            'otherNames' => array_map(fn (array $other) => (object) [
                'type' => self::value($other['type'] ?? null),
                'name' => self::value($other['organization_name'] ?? null)
                    ?? collect([$other['first_name'] ?? null, $other['last_name'] ?? null])->map(self::value(...))->filter()->implode(' '),
            ], $result['other_names'] ?? []),
            'identifiers' => array_map(fn (array $identifier) => (object) [
                'issuer' => self::value($identifier['desc'] ?? null),
                'state' => self::value($identifier['state'] ?? null),
                'number' => self::value($identifier['identifier'] ?? null),
                'otherIssuer' => self::value($identifier['issuer'] ?? null),
            ], $result['identifiers'] ?? []),
            'endpoints' => array_map(fn (array $endpoint) => (object) [
                'type' => self::value($endpoint['endpointTypeDescription'] ?? $endpoint['endpointType'] ?? null),
                'endpoint' => self::value($endpoint['endpoint'] ?? null),
                'description' => self::value($endpoint['endpointDescription'] ?? null),
                'use' => self::value($endpoint['useDescription'] ?? $endpoint['use'] ?? null),
                'contentType' => self::value($endpoint['contentTypeDescription'] ?? $endpoint['contentType'] ?? null),
                'affiliation' => self::value($endpoint['affiliation'] ?? null),
            ], $result['endpoints'] ?? []),
            'matchNote' => self::matchNote($primary, $secondary, $mailing, $city),
        ];
    }

    private static function address(?array $address, string $label): ?object
    {
        if ($address === null) {
            return null;
        }

        $postalCode = self::value($address['postal_code'] ?? null);
        if ($postalCode !== null && strlen($postalCode) === 9) {
            $postalCode = substr($postalCode, 0, 5).'-'.substr($postalCode, 5);
        }

        $lines = array_values(array_filter([
            self::value($address['address_1'] ?? null),
            self::value($address['address_2'] ?? null),
        ]));
        $cityStateZip = trim(self::value($address['city'] ?? null).', '.self::value($address['state'] ?? null).' '.$postalCode, ', ');

        return (object) [
            'label' => $label,
            'lines' => $lines,
            'city' => self::value($address['city'] ?? null),
            'cityStateZip' => $cityStateZip,
            'country' => self::value($address['country_name'] ?? null),
            'phone' => self::phone($address['telephone_number'] ?? null),
            'fax' => self::phone($address['fax_number'] ?? null),
            'mapUrl' => 'https://www.google.com/maps/search/?api=1&query='.urlencode(implode(', ', [...$lines, $cityStateZip])),
        ];
    }

    /**
     * Rough stand-in for Provider::matchedElsewhere(): compares the city only.
     */
    private static function matchNote(?object $primary, array $secondary, ?object $mailing, ?string $city): ?string
    {
        if ($city === null || $city === '' || strcasecmp($primary?->city ?? '', $city) === 0) {
            return null;
        }

        foreach ($secondary as $address) {
            if (strcasecmp($address->city ?? '', $city) === 0) {
                return 'Matched on secondary location: '.$address->cityStateZip;
            }
        }

        if ($mailing && strcasecmp($mailing->city ?? '', $city) === 0) {
            return 'Matched on mailing address: '.$mailing->cityStateZip;
        }

        return null;
    }

    private static function phone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) === 10
            ? substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6)
            : self::value($phone);
    }

    private static function value(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' || $value === '--' ? null : $value;
    }
}
