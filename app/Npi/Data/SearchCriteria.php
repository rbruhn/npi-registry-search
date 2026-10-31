<?php

namespace App\Npi\Data;

readonly class SearchCriteria
{
    /**
     * The search fields, in the fixed order used for URLs and cache keys.
     * Names match the NPI Registry API parameters, except exact_first_name,
     * which becomes use_first_name_alias=False.
     */
    public const FIELDS = [
        'number',
        'enumeration_type',
        'taxonomy_description',
        'first_name',
        'exact_first_name',
        'last_name',
        'organization_name',
        'city',
        'state',
        'postal_code',
        'address_purpose',
    ];

    /**
     * @param  array<string, string>  $values  Non-blank values, keyed by field, in FIELDS order.
     */
    private function __construct(private array $values) {}

    /**
     * Builds the criteria from form or query-string input. Unknown keys are
     * ignored, values are trimmed, and blank values count as not given.
     * Only strings are accepted: a query string can also produce arrays
     * (?last_name[]=smith), which are skipped.
     *
     * @param  array<string, mixed>  $input
     */
    public static function fromArray(array $input): self
    {
        $values = [];

        foreach (self::FIELDS as $field) {
            if (! is_string($input[$field] ?? null)) {
                continue;
            }

            $value = trim($input[$field]);

            if ($value !== '') {
                $values[$field] = $value;
            }
        }

        return new self($values);
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return $this->values;
    }
}
