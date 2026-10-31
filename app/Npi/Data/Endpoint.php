<?php

namespace App\Npi\Data;

/**
 * An electronic address where other healthcare organizations can send the
 * provider patient records (a Direct secure-messaging address, a FHIR URL,
 * and so on). CMS calls these endpoints; the official provider page shows
 * them under "Health Information Exchange". They belong to the provider,
 * not to this app.
 */
readonly class Endpoint
{
    public function __construct(
        public ?string $type,
        public ?string $endpoint,
        public ?string $description = null,
        public ?string $use = null,
        public ?string $contentType = null,
        public ?string $affiliation = null,
        public ?string $location = null,
    ) {}

    /**
     * Fields come and go in real responses, and descriptions are sometimes
     * empty strings; both count as no value.
     *
     * @param  array<string, mixed>  $endpoint  One entry from a record's endpoints.
     */
    public static function fromApi(array $endpoint): self
    {
        $use = Provider::value($endpoint['useDescription'] ?? null) ?? Provider::value($endpoint['use'] ?? null);
        if (($endpoint['use'] ?? null) === 'OTHER') {
            $use = Provider::value($endpoint['useOtherDescription'] ?? null) ?? $use;
        }

        // A bare "Other" says nothing, so its specific description is shown instead.
        $contentType = Provider::value($endpoint['contentTypeDescription'] ?? null) ?? Provider::value($endpoint['contentType'] ?? null);
        if (($endpoint['contentType'] ?? null) === 'OTHER') {
            $contentType = Provider::value($endpoint['contentOtherDescription'] ?? null) ?? $contentType;
        }

        $affiliation = match ($endpoint['affiliation'] ?? null) {
            'Y' => Provider::value($endpoint['affiliationName'] ?? null) ?? 'Yes',
            'N' => 'No',
            default => null,
        };

        $address = Address::fromApi($endpoint);
        $location = implode(', ', array_filter([...$address->lines, $address->cityStateZip]));

        return new self(
            type: Provider::value($endpoint['endpointTypeDescription'] ?? null) ?? Provider::value($endpoint['endpointType'] ?? null),
            endpoint: Provider::value($endpoint['endpoint'] ?? null),
            description: Provider::value($endpoint['endpointDescription'] ?? null),
            use: $use,
            contentType: $contentType,
            affiliation: $affiliation,
            location: $location === '' ? null : $location,
        );
    }
}
