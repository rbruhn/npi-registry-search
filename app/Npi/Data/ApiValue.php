<?php

namespace App\Npi\Data;

/**
 * Reads one value from a CMS record. Any field may be missing, and the API
 * fills some empty ones with the placeholder "--"; both count as no value.
 * Shared by every class that maps part of a record.
 */
final class ApiValue
{
    public static function from(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' || $value === '--' ? null : $value;
    }
}
