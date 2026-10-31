<?php

namespace App\Npi\Data;

readonly class Provider
{
    public function __construct(
        public string $npi,
        public bool $isOrganization,
        public string $type,
        public string $name,
        public string $fullName,
        public ?Address $primaryAddress = null,
        public ?Address $mailingAddress = null,
        /** @var list<Address> */
        public array $secondaryAddresses = [],
        public ?string $status = null,
        public ?string $sex = null,
        public ?string $soleProprietor = null,
        public ?string $organizationSubpart = null,
        public ?string $enumerationDate = null,
        public ?string $lastUpdated = null,
        public ?string $certificationDate = null,
        public ?AuthorizedOfficial $authorizedOfficial = null,
        public ?Taxonomy $primaryTaxonomy = null,
        /** @var list<Taxonomy> */
        public array $taxonomies = [],
        /** @var list<OtherName> */
        public array $otherNames = [],
        /** @var list<Endpoint> */
        public array $endpoints = [],
        /** @var list<Identifier> */
        public array $identifiers = [],
    ) {}

    /**
     * @param  array<string, mixed>  $result  One record from the API's results.
     */
    public static function fromApi(array $result): self
    {
        $basic = $result['basic'] ?? [];
        $isOrganization = ($result['enumeration_type'] ?? null) === 'NPI-2';

        if ($isOrganization) {
            // Organization records also carry an authorized official's name,
            // which is the organization's contact, never the provider's name.
            $name = self::value($basic['organization_name'] ?? null) ?? '';
            $fullName = $name;
        } else {
            $name = self::joinNames([
                $basic['first_name'] ?? null,
                $basic['middle_name'] ?? null,
                $basic['last_name'] ?? null,
                $basic['name_suffix'] ?? null,
            ]);

            $credential = self::value($basic['credential'] ?? null);
            if ($credential !== null) {
                $name .= ', '.$credential;
            }

            $fullName = self::joinNames([$basic['name_prefix'] ?? null, $name]);
        }

        return new self(
            npi: (string) ($result['number'] ?? ''),
            isOrganization: $isOrganization,
            type: $isOrganization ? 'Organization' : 'Individual',
            name: $name,
            fullName: $fullName,
            primaryAddress: self::addressFor($result, 'LOCATION'),
            mailingAddress: self::addressFor($result, 'MAILING'),
            secondaryAddresses: array_values(array_map(
                Address::fromApi(...),
                array_filter($result['practiceLocations'] ?? [], is_array(...)),
            )),
            status: self::label($basic['status'] ?? null, ['A' => 'Active']),
            sex: $isOrganization ? null : self::label($basic['sex'] ?? null, ['M' => 'Male', 'F' => 'Female']),
            soleProprietor: $isOrganization ? null : self::label($basic['sole_proprietor'] ?? null, self::YES_NO),
            organizationSubpart: $isOrganization ? self::label($basic['organizational_subpart'] ?? null, self::YES_NO) : null,
            enumerationDate: self::value($basic['enumeration_date'] ?? null),
            lastUpdated: self::value($basic['last_updated'] ?? null),
            certificationDate: self::value($basic['certification_date'] ?? null),
            authorizedOfficial: $isOrganization ? self::authorizedOfficial($basic) : null,
            primaryTaxonomy: self::primaryTaxonomy($taxonomies = self::taxonomies($result)),
            taxonomies: $taxonomies,
            otherNames: self::otherNames($result),
            endpoints: array_values(array_map(
                Endpoint::fromApi(...),
                array_filter($result['endpoints'] ?? [], is_array(...)),
            )),
            identifiers: array_values(array_filter(array_map(
                Identifier::fromApi(...),
                array_filter($result['identifiers'] ?? [], is_array(...)),
            ))),
        );
    }

    /**
     * Every taxonomy, in the order CMS gives them.
     *
     * @param  array<string, mixed>  $result
     * @return list<Taxonomy>
     */
    private static function taxonomies(array $result): array
    {
        $taxonomies = [];

        foreach ($result['taxonomies'] ?? [] as $taxonomy) {
            if (is_array($taxonomy)) {
                $taxonomies[] = new Taxonomy(
                    code: self::value($taxonomy['code'] ?? null),
                    description: self::value($taxonomy['desc'] ?? null),
                    state: self::value($taxonomy['state'] ?? null),
                    license: self::value($taxonomy['license'] ?? null),
                    primary: ($taxonomy['primary'] ?? false) === true,
                );
            }
        }

        return $taxonomies;
    }

    /**
     * The taxonomy flagged primary, which isn't always listed first, or the
     * first one when none is flagged.
     *
     * @param  list<Taxonomy>  $taxonomies
     */
    private static function primaryTaxonomy(array $taxonomies): ?Taxonomy
    {
        foreach ($taxonomies as $taxonomy) {
            if ($taxonomy->primary) {
                return $taxonomy;
            }
        }

        return $taxonomies[0] ?? null;
    }

    /**
     * Organizations' other names (doing business as, other name) and
     * individuals' former names, the latter built like a full name.
     *
     * @param  array<string, mixed>  $result
     * @return list<OtherName>
     */
    private static function otherNames(array $result): array
    {
        $otherNames = [];

        foreach ($result['other_names'] ?? [] as $other) {
            if (! is_array($other)) {
                continue;
            }

            $name = self::value($other['organization_name'] ?? null) ?? self::joinNames([
                $other['prefix'] ?? null,
                $other['first_name'] ?? null,
                $other['middle_name'] ?? null,
                $other['last_name'] ?? null,
                $other['suffix'] ?? null,
            ]);

            $credential = self::value($other['credential'] ?? null);
            if ($credential !== null && $name !== '') {
                $name .= ', '.$credential;
            }

            if ($name !== '') {
                $otherNames[] = new OtherName(type: self::value($other['type'] ?? null), name: $name);
            }
        }

        return $otherNames;
    }

    /**
     * The note under the primary practice address in the results, saying
     * which other address the search matched ("Matched on mailing address:
     * TALLAHASSEE, FL 32312-0001"). It doesn't change the search; it only
     * explains a result whose primary address looks unrelated to it.
     *
     * Null when the search had no city, state or ZIP, when the primary
     * address matched, when the user asked for primary addresses only, or
     * when no single address matches every searched field (better no note
     * than a wrong one).
     */
    public function matchNote(SearchCriteria $criteria): ?string
    {
        // What CMS was sent, so a city searched by its start (Orange*) counts as CMS counted it.
        $search = array_intersect_key($criteria->toQuery(), array_flip(['city', 'state', 'postal_code']));
        $addressType = $criteria->toArray()['address_purpose'] ?? null;

        if ($search === [] || $addressType === 'PRIMARY' || self::addressMatches($this->primaryAddress, $search)) {
            return null;
        }

        // A practice location says more about where the provider works than
        // a mailing address, so it's preferred when both match.
        $candidates = match ($addressType) {
            'MAILING' => [['mailing address', $this->mailingAddress]],
            'SECONDARY', 'LOCATION' => array_map(fn (Address $address) => ['secondary practice location', $address], $this->secondaryAddresses),
            default => [
                ...array_map(fn (Address $address) => ['secondary practice location', $address], $this->secondaryAddresses),
                ['mailing address', $this->mailingAddress],
            ],
        };

        foreach ($candidates as [$label, $address]) {
            if (self::addressMatches($address, $search)) {
                return "Matched on {$label}: {$address->cityStateZip}";
            }
        }

        return null;
    }

    /**
     * Compares an address with the searched city, state and ZIP the way the
     * API does: city ignoring case, a trailing * matching the start, and a
     * ZIP matching by its first digits (a 5-digit ZIP matches its ZIP+4).
     *
     * @param  array<string, string>  $search
     */
    private static function addressMatches(?Address $address, array $search): bool
    {
        if ($address === null) {
            return false;
        }

        $startsWith = fn (?string $value, string $searched): bool => $value !== null
            && str_starts_with(strtoupper($value), strtoupper(rtrim($searched, '*')));

        if (isset($search['city'])) {
            $cityMatches = str_ends_with($search['city'], '*')
                ? $startsWith($address->city, $search['city'])
                : strcasecmp((string) $address->city, $search['city']) === 0;

            if (! $cityMatches) {
                return false;
            }
        }

        if (isset($search['state']) && $address->state !== $search['state']) {
            return false;
        }

        $zipDigits = preg_replace('/\D/', '', (string) $address->postalCode);

        return ! isset($search['postal_code']) || $startsWith($zipDigits, $search['postal_code']);
    }

    private const YES_NO = ['YES' => 'Yes', 'NO' => 'No'];

    /**
     * Shows a code as a word. A code we don't recognize is shown as CMS sent
     * it rather than guessed at.
     *
     * @param  array<string, string>  $labels
     */
    private static function label(mixed $code, array $labels): ?string
    {
        $code = self::value($code);

        return $code === null ? null : ($labels[$code] ?? $code);
    }

    /**
     * The organization's contact for its NPI record, shown as a labeled
     * contact in the details, never as the provider's name.
     *
     * @param  array<string, mixed>  $basic
     */
    private static function authorizedOfficial(array $basic): ?AuthorizedOfficial
    {
        $name = self::joinNames([
            $basic['authorized_official_name_prefix'] ?? null,
            $basic['authorized_official_first_name'] ?? null,
            $basic['authorized_official_middle_name'] ?? null,
            $basic['authorized_official_last_name'] ?? null,
            $basic['authorized_official_name_suffix'] ?? null,
        ]);

        if ($name === '') {
            return null;
        }

        $credential = self::value($basic['authorized_official_credential'] ?? null);

        return new AuthorizedOfficial(
            name: $credential === null ? $name : $name.', '.$credential,
            title: self::value($basic['authorized_official_title_or_position'] ?? null),
            phone: Address::phone($basic['authorized_official_telephone_number'] ?? null),
        );
    }

    /**
     * Picks an address by its label, never by its position: the API documents
     * the primary practice location as always first, but in about 7 in 10
     * records the mailing address comes first (see PLAN.md). Only the
     * addresses list is searched; practiceLocations are also labeled
     * LOCATION, but they're the secondary locations.
     *
     * @param  array<string, mixed>  $result
     */
    private static function addressFor(array $result, string $purpose): ?Address
    {
        foreach ($result['addresses'] ?? [] as $address) {
            if (is_array($address) && ($address['address_purpose'] ?? null) === $purpose) {
                return Address::fromApi($address);
            }
        }

        return null;
    }

    /**
     * @param  list<mixed>  $parts
     */
    private static function joinNames(array $parts): string
    {
        return implode(' ', array_filter(array_map(self::value(...), $parts), fn (?string $part) => $part !== null));
    }

    /**
     * Any field may be missing, and the API fills some empty ones with the
     * placeholder "--". Both count as no value.
     */
    public static function value(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' || $value === '--' ? null : $value;
    }
}
