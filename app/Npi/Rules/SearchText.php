<?php

namespace App\Npi\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A name, organization name or city as the API accepts it: letters, digits,
 * spaces and the special characters its documentation lists, with an
 * optional trailing * wildcard after at least two characters.
 *
 * Only A-Z: the API rejects accented letters, and SearchCriteria::fromArray()
 * has already converted them (Muñoz to Munoz). The pattern is anchored with
 * \A and \z rather than ^ and $, because $ also matches just before a
 * trailing newline.
 */
class SearchText implements ValidationRule
{
    /**
     * The special characters the API documentation allows in names and
     * cities. Organization names may also contain @.
     */
    private const SPECIAL_CHARACTERS = ['&', "'", ':', ',', '/', '-', '(', ')', '.', '#', '"', ';'];

    public function __construct(
        private bool $allowAt = false,
        private int $maxLength = 100,
    ) {}

    /**
     * One message per field: the length is checked first, so a long value
     * with a bad character isn't reported twice.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail($this->charactersMessage());

            return;
        }

        if (mb_strlen($value) > $this->maxLength) {
            $fail("Use {$this->maxLength} characters or fewer.");

            return;
        }

        $characters = '[A-Za-z0-9 '.preg_quote(implode('', $this->specialCharacters()), '/').']';

        if (! preg_match('/\A(?:'.$characters.'+|'.$characters.'{2,}\*)\z/', $value)) {
            $fail($this->charactersMessage());
        }
    }

    /**
     * @return list<string>
     */
    private function specialCharacters(): array
    {
        return $this->allowAt ? [...self::SPECIAL_CHARACTERS, '@'] : self::SPECIAL_CHARACTERS;
    }

    private function charactersMessage(): string
    {
        return 'Use letters, numbers, spaces and '.implode(' ', $this->specialCharacters())
            .' only, with * only at the end after 2 or more characters.';
    }
}
