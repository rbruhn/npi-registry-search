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
        );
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
