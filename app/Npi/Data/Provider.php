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
            $name = ApiValue::from($basic['organization_name'] ?? null) ?? '';
            $fullName = $name;
        } else {
            $name = self::joinNames([
                $basic['first_name'] ?? null,
                $basic['middle_name'] ?? null,
                $basic['last_name'] ?? null,
                $basic['name_suffix'] ?? null,
            ]);

            $credential = ApiValue::from($basic['credential'] ?? null);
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
            enumerationDate: ApiValue::from($basic['enumeration_date'] ?? null),
            lastUpdated: ApiValue::from($basic['last_updated'] ?? null),
            certificationDate: ApiValue::from($basic['certification_date'] ?? null),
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
                    code: ApiValue::from($taxonomy['code'] ?? null),
                    description: ApiValue::from($taxonomy['desc'] ?? null),
                    state: ApiValue::from($taxonomy['state'] ?? null),
                    license: ApiValue::from($taxonomy['license'] ?? null),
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

            $name = ApiValue::from($other['organization_name'] ?? null) ?? self::joinNames([
                $other['prefix'] ?? null,
                $other['first_name'] ?? null,
                $other['middle_name'] ?? null,
                $other['last_name'] ?? null,
                $other['suffix'] ?? null,
            ]);

            $credential = ApiValue::from($other['credential'] ?? null);
            if ($credential !== null && $name !== '') {
                $name .= ', '.$credential;
            }

            if ($name !== '') {
                $otherNames[] = new OtherName(type: ApiValue::from($other['type'] ?? null), name: $name);
            }
        }

        return $otherNames;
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
        $code = ApiValue::from($code);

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

        $credential = ApiValue::from($basic['authorized_official_credential'] ?? null);

        return new AuthorizedOfficial(
            name: $credential === null ? $name : $name.', '.$credential,
            title: ApiValue::from($basic['authorized_official_title_or_position'] ?? null),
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
        return implode(' ', array_filter(array_map(ApiValue::from(...), $parts), fn (?string $part) => $part !== null));
    }
}
