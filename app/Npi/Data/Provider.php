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
        );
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
    private static function value(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' || $value === '--' ? null : $value;
    }
}
