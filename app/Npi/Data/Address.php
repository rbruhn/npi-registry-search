<?php

namespace App\Npi\Data;

readonly class Address
{
    /**
     * @param  list<string>  $lines
     */
    public function __construct(
        public array $lines,
        public ?string $city,
    ) {}

    /**
     * @param  array<string, mixed>  $address  One entry from a record's addresses or practiceLocations.
     */
    public static function fromApi(array $address): self
    {
        return new self(
            lines: array_values(array_filter([
                Provider::value($address['address_1'] ?? null),
                Provider::value($address['address_2'] ?? null),
            ])),
            city: Provider::value($address['city'] ?? null),
        );
    }
}
