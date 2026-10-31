<?php

namespace App\Npi\Data;

readonly class Address
{
    /**
     * @param  list<string>  $lines  Street lines.
     * @param  ?string  $country  Only set for addresses outside the U.S.
     */
    public function __construct(
        public array $lines,
        public ?string $city,
        public ?string $state = null,
        public ?string $postalCode = null,
        public string $cityStateZip = '',
        public ?string $country = null,
        public ?string $phone = null,
        public ?string $fax = null,
        public string $mapUrl = '',
    ) {}

    /**
     * @param  array<string, mixed>  $address  One entry from a record's addresses or practiceLocations.
     */
    public static function fromApi(array $address): self
    {
        $lines = array_values(array_filter([
            Provider::value($address['address_1'] ?? null),
            Provider::value($address['address_2'] ?? null),
        ]));
        $city = Provider::value($address['city'] ?? null);
        $state = Provider::value($address['state'] ?? null);
        $postalCode = self::postalCode(Provider::value($address['postal_code'] ?? null));

        $stateZip = implode(' ', array_filter([$state, $postalCode]));
        $cityStateZip = implode(', ', array_filter([$city, $stateZip]));

        // Like a mailing label: the country is only shown when it isn't the U.S.
        $countryCode = Provider::value($address['country_code'] ?? null);
        $country = $countryCode === null || $countryCode === 'US'
            ? null
            : (Provider::value($address['country_name'] ?? null) ?? $countryCode);

        return new self(
            lines: $lines,
            city: $city,
            state: $state,
            postalCode: $postalCode,
            cityStateZip: $cityStateZip,
            country: $country,
            phone: self::phone($address['telephone_number'] ?? null),
            fax: self::phone($address['fax_number'] ?? null),
            // The official registry's "View Map" also goes to Google Maps.
            mapUrl: 'https://www.google.com/maps/search/?api=1&query='
                .rawurlencode(implode(', ', array_filter([...$lines, $cityStateZip, $country]))),
        );
    }

    /**
     * A 9-digit U.S. ZIP is stored without its dash (323270706); show it as
     * 32327-0706. Anything else, such as a foreign postal code, is kept as given.
     */
    private static function postalCode(?string $postalCode): ?string
    {
        return $postalCode !== null && preg_match('/\A\d{9}\z/', $postalCode)
            ? substr($postalCode, 0, 5).'-'.substr($postalCode, 5)
            : $postalCode;
    }

    /**
     * Ten digits, however they're punctuated, are shown as 850-222-1963.
     * Anything else, such as an international number, is kept as given.
     */
    private static function phone(mixed $phone): ?string
    {
        $phone = Provider::value($phone);
        $digits = preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) === 10
            ? substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6)
            : $phone;
    }
}
