<?php

namespace App\Npi\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An NPI number: exactly 10 digits. The API allows no wildcard here.
 */
class NpiNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/\A\d{10}\z/', $value)) {
            $fail('An NPI number is exactly 10 digits.');
        }
    }
}
