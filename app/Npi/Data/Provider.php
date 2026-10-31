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
