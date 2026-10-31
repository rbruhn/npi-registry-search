<?php

namespace App\Npi\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A ZIP code as the API accepts it: 5 or 9 digits, or a trailing * wildcard
 * after at least 2 digits (the API documentation's example is "21*"). A
 * ZIP+4 typed with a dash has already been turned into 9 digits by
 * SearchCriteria::fromArray().
 */
class ZipCode implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/\A(?:\d{5}|\d{9}|\d{2,}\*)\z/', $value)) {
            $fail('Enter a 5 or 9 digit ZIP code, or the start of one followed by *, like 323*.');
        }
    }
}
