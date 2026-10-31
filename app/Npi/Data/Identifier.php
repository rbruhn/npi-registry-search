<?php

namespace App\Npi\Data;

/**
 * Another number insurers know the provider by, such as a Medicaid number.
 * No real record checked has had one (PLAN.md, A10), so the fields follow the
 * API page: identifier, code, desc (derived from code), state and issuer.
 */
readonly class Identifier
{
    public function __construct(
        public ?string $issuer,
        public ?string $state,
        public string $number,
    ) {}

    /**
     * The issuer is Medicaid or Other; for Other, `issuer` names the actual
     * issuer, which says more than a bare "Other". An entry with no number
     * has nothing to show.
     *
     * @param  array<string, mixed>  $identifier  One entry from a record's identifiers.
     */
    public static function fromApi(array $identifier): ?self
    {
        $number = Provider::value($identifier['identifier'] ?? null);

        if ($number === null) {
            return null;
        }

        return new self(
            issuer: Provider::value($identifier['issuer'] ?? null)
                ?? Provider::value($identifier['desc'] ?? null)
                ?? Provider::value($identifier['code'] ?? null),
            state: Provider::value($identifier['state'] ?? null),
            number: $number,
        );
    }
}
