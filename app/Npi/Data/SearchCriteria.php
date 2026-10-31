<?php

namespace App\Npi\Data;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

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
     * The fields that can be searched on their own. The rest only narrow a search.
     */
    public const array SEARCHABLE_FIELDS = [
        'number',
        'taxonomy_description',
        'first_name',
        'last_name',
        'organization_name',
        'city',
        'postal_code',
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

            $value = trim(self::toAscii($input[$field]));

            // The API ignores case in these codes, so fl and FL are one search
            // with one URL and one cache key.
            if (in_array($field, ['enumeration_type', 'state', 'address_purpose'], true)) {
                $value = strtoupper($value);
            }

            // ZIP+4 is usually typed with a dash; the API takes digits only.
            if ($field === 'postal_code') {
                $value = preg_replace('/\A(\d{5})-(\d{4})\z/', '$1$2', $value);
            }

            if ($value !== '') {
                $values[$field] = $value;
            }
        }

        return new self($values);
    }

    /**
     * The API rejects accented letters and stores names without them (MUNOZ,
     * not MUÑOZ), so Muñoz is searched as Munoz, and a curly apostrophe
     * (O’Conner) becomes a straight one. Only non-ASCII characters are
     * converted: Str::ascii() on the whole value would also strip control
     * characters such as null bytes, and those must reach validation and be
     * rejected rather than quietly removed.
     */
    private static function toAscii(string $value): string
    {
        return preg_replace_callback('/[^\x00-\x7F]+/u', fn (array $match) => Str::ascii($match[0]), $value)
            ?? $value;
    }

    /**
     * Characters the NPI Registry API allows in names and cities: letters,
     * digits, spaces and & ' : , / - ( ) . # " ; (from the API documentation).
     */
    private const string NAME_CHARACTERS = 'A-Za-z0-9 &\':,\/\-().#";';

    /**
     * Validation rules, shared by the search form and the results URL.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'number' => ['regex:/\A\d{10}\z/'],
            // The same lists that fill the form's dropdowns.
            'enumeration_type' => [Rule::in(array_keys(config('npi.provider_types')))],
            // No character rule: the API documentation doesn't define one, and
            // the API checks the value against the official taxonomy list
            // itself. Only the length is limited, well above real descriptions.
            'taxonomy_description' => ['max:200'],
            // Person names and organization name can't be mixed (API error 13).
            // The error goes on the field that doesn't fit the provider type.
            'first_name' => [...self::nameRules(), 'prohibited_if:enumeration_type,NPI-2'],
            'exact_first_name' => ['in:1'],
            'last_name' => [...self::nameRules(), 'prohibited_if:enumeration_type,NPI-2'],
            'organization_name' => [
                ...self::nameRules('@'),
                'prohibited_if:enumeration_type,NPI-1',
                'prohibits:first_name,last_name',
            ],
            'city' => self::nameRules(),
            'state' => [Rule::in(array_keys(config('npi.states')))],
            // 5 or 9 digits, or a trailing * wildcard after at least 2 digits.
            'postal_code' => ['regex:/\A(?:\d{5}|\d{9}|\d{2,}\*)\z/'],
            'address_purpose' => [Rule::in(array_keys(config('npi.address_purposes')))],
            // The search as a whole needs at least one real field. State,
            // provider type, address type and exact first name only narrow a
            // search; the API rejects them on their own (errors 07, 09, 10).
            'search' => ['required_without_all:'.implode(',', self::SEARCHABLE_FIELDS)],
        ];
    }

    /**
     * Allowed characters only, with an optional trailing * wildcard after at
     * least two characters, as the API requires. \z rather than $ so a
     * trailing newline can't slip past the pattern.
     *
     * @return list<string>
     */
    private static function nameRules(string $extraCharacters = ''): array
    {
        $characters = '['.self::NAME_CHARACTERS.$extraCharacters.']';

        return ['max:100', 'regex:/\A(?:'.$characters.'+|'.$characters.'{2,}\*)\z/'];
    }

    /**
     * The search's part of the API request. The service adds version, limit
     * and skip.
     *
     * Our exact_first_name is not an API parameter: it becomes
     * use_first_name_alias=False (no nicknames), and only when there is a
     * first name without a wildcard, since the API ignores the setting for
     * wildcards, and it means nothing without a first name.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        $query = [];

        foreach ($this->values as $field => $value) {
            if ($field !== 'exact_first_name') {
                $query[$field] = $value;

                continue;
            }

            $firstName = $this->values['first_name'] ?? '';

            if ($firstName !== '' && ! str_ends_with($firstName, '*')) {
                $query['use_first_name_alias'] = 'False';
            }
        }

        return $query;
    }

    /**
     * The search as label => value pairs for the results page, in field order.
     * Codes are shown as their labels (FL as Florida), a ZIP+4 gets its dash
     * back, and "(exact)" is only added when exact first name actually applies.
     *
     * @return array<string, string>
     */
    public function summary(): array
    {
        $labels = [
            'number' => 'NPI',
            'enumeration_type' => 'Provider type',
            'taxonomy_description' => 'Taxonomy',
            'first_name' => 'First name',
            'last_name' => 'Last name',
            'organization_name' => 'Organization',
            'city' => 'City',
            'state' => 'State',
            'postal_code' => 'ZIP',
            'address_purpose' => 'Address type',
        ];

        $summary = [];

        foreach ($this->values as $field => $value) {
            if (! isset($labels[$field])) {
                continue;
            }

            $summary[$labels[$field]] = match ($field) {
                'enumeration_type' => config('npi.provider_types')[$value] ?? $value,
                'state' => config('npi.states')[$value] ?? $value,
                'address_purpose' => config('npi.address_purposes')[$value] ?? $value,
                'postal_code' => strlen($value) === 9 ? substr($value, 0, 5).'-'.substr($value, 5) : $value,
                'first_name' => isset($this->toQuery()['use_first_name_alias']) ? $value.' (exact)' : $value,
                default => $value,
            };
        }

        return $summary;
    }

    /**
     * Identifies the search for caching API results. It's built from the API
     * query, not the raw fields, so searches that send the same request share
     * cached results.
     */
    public function cacheKey(): string
    {
        return 'npi-search:'.sha1(json_encode($this->toQuery(), JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return $this->values;
    }
}
