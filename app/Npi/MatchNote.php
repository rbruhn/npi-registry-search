<?php

namespace App\Npi;

use App\Npi\Data\Address;
use App\Npi\Data\Provider;
use App\Npi\Data\SearchCriteria;

/**
 * Explains a search result whose primary practice address looks unrelated to
 * the search. Search-results logic, kept out of Provider so the data class
 * doesn't depend on the search.
 */
final class MatchNote
{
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
    public static function for(Provider $provider, SearchCriteria $criteria): ?string
    {
        // What CMS was sent, so a city searched by its start (Orange*) counts as CMS counted it.
        $search = array_intersect_key($criteria->toQuery(), array_flip(['city', 'state', 'postal_code']));
        $addressType = $criteria->toArray()['address_purpose'] ?? null;

        if ($search === [] || $addressType === 'PRIMARY' || self::addressMatches($provider->primaryAddress, $search)) {
            return null;
        }

        // A practice location says more about where the provider works than
        // a mailing address, so it's preferred when both match.
        $candidates = match ($addressType) {
            'MAILING' => [['mailing address', $provider->mailingAddress]],
            'SECONDARY', 'LOCATION' => array_map(fn (Address $address) => ['secondary practice location', $address], $provider->secondaryAddresses),
            default => [
                ...array_map(fn (Address $address) => ['secondary practice location', $address], $provider->secondaryAddresses),
                ['mailing address', $provider->mailingAddress],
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
}
