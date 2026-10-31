<?php

namespace App\Npi\Data;

use App\Npi\Rules\NpiNumber;
use App\Npi\Rules\SearchText;
use App\Npi\Rules\ZipCode;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

readonly class SearchCriteria
{
    /**
     * The search fields, in the fixed order used for URLs and cache keys.
     * Names match the NPI Registry API parameters, except two settings that
     * aren't sent as they are: exact (see toQuery()) and per_page, which the
     * service turns into limit and skip.
     */
    public const FIELDS = [
        'number',
        'enumeration_type',
        'taxonomy_description',
        'first_name',
        'last_name',
        'organization_name',
        'city',
        'state',
        'postal_code',
        'address_purpose',
        'exact',
        'per_page',
    ];

    /**
     * The text fields that match by their start unless the search is exact,
     * like the official site's default. Not first name: sent as typed, the
     * API already matches similar names and nicknames (ROB finds ROBERT and
     * BOBBY), and a * would switch that matching off (PLAN.md, B6).
     */
    private const array STARTS_WITH_FIELDS = ['last_name', 'organization_name', 'city', 'postal_code'];

    /**
     * The results-per-page choices. Each divides the API's 1,200-result
     * maximum evenly and is at most the 200 the API returns per request.
     */
    public const array PER_PAGE_OPTIONS = [50, 100, 150, 200];

    public const int DEFAULT_PER_PAGE = 50;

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

            // The default page size is left out, so a default search has one URL and one cache key.
            if ($field === 'per_page' && $value === (string) self::DEFAULT_PER_PAGE) {
                continue;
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
     * Cleans raw input and validates it with the rules and messages below,
     * for the search form and the results URL, so both use the same wording.
     *
     * @param  array<string, mixed>  $input
     */
    public static function validator(array $input): ValidatorContract
    {
        return Validator::make(self::fromArray($input)->toArray(), self::rules(), self::messages());
    }

    /**
     * Validation rules, shared by the search form and the results URL.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'number' => [new NpiNumber],
            // The same lists that fill the form's dropdowns.
            'enumeration_type' => [Rule::in(array_keys(config('npi.provider_types')))],
            // No character rule: the API documentation doesn't define one, and
            // the API checks the value against the official taxonomy list
            // itself. Only the length is limited, well above real descriptions.
            'taxonomy_description' => ['max:200'],
            // Person names and organization name can't be mixed (API error 13).
            // The error goes on the field that doesn't fit the provider type.
            'first_name' => [new SearchText, 'prohibited_if:enumeration_type,NPI-2'],
            'last_name' => [new SearchText, 'prohibited_if:enumeration_type,NPI-2'],
            'organization_name' => [
                new SearchText(allowAt: true),
                'prohibited_if:enumeration_type,NPI-1',
                'prohibits:first_name,last_name',
            ],
            'city' => [new SearchText],
            'state' => [Rule::in(array_keys(config('npi.states')))],
            'postal_code' => [new ZipCode],
            'address_purpose' => [Rule::in(array_keys(config('npi.address_purposes')))],
            'exact' => ['in:1'],
            'per_page' => [Rule::in(array_map(strval(...), self::PER_PAGE_OPTIONS))],
            // The search as a whole needs at least one real field. State,
            // provider type and address type only narrow a search, and the API
            // rejects them on their own (errors 07, 09, 10); exact is a setting.
            'search' => ['required_without_all:'.implode(',', self::SEARCHABLE_FIELDS)],
        ];
    }

    /**
     * Plain wording for Laravel's built-in rules above. The rule classes in
     * App\Npi\Rules carry their own messages.
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        $notBoth = "Search by a person's name or an organization's name, not both.";
        $notForOrganizations = "First and last name don't apply to organizations.";

        return [
            'search.required_without_all' => 'Enter at least one of: NPI number, taxonomy, first name, last name, organization name, city or ZIP code. State, provider type and address type only narrow a search.',
            'taxonomy_description.max' => 'Use 200 characters or fewer.',
            'state.in' => 'Choose a state from the list.',
            'enumeration_type.in' => 'Choose a provider type from the list.',
            'address_purpose.in' => 'Choose an address type from the list.',
            'organization_name.prohibits' => $notBoth,
            'organization_name.prohibited_if' => "Organization name doesn't apply to individuals.",
            'first_name.prohibited_if' => $notForOrganizations,
            'last_name.prohibited_if' => $notForOrganizations,
            'exact.in' => 'Exact matches only is either checked or not.',
            'per_page.in' => 'Choose 50, 100, 150 or 200 results per page.',
        ];
    }

    /**
     * The search's part of the API request. The service adds version, limit
     * and skip.
     *
     * Like the official site's default (PLAN.md, D2, D3): last name,
     * organization name, city and a 5-digit ZIP get a trailing * so they match
     * by their start, and the first name is sent as typed so the API matches
     * similar names and nicknames. An exact search sends every value as typed,
     * with nicknames off (use_first_name_alias=False) for a first name that
     * isn't a wildcard, since the API ignores the setting for wildcards.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        $isExact = ($this->values['exact'] ?? '') === '1';
        $query = [];

        foreach ($this->values as $field => $value) {
            if (in_array($field, ['exact', 'per_page'], true)) {
                continue;
            }

            $query[$field] = $isExact ? $value : self::startsWith($field, $value);

            if ($isExact && $field === 'first_name' && ! str_ends_with($value, '*')) {
                $query['use_first_name_alias'] = 'False';
            }
        }

        return $query;
    }

    /**
     * Adds the trailing * that makes a text field match by its start. A value
     * is left as typed when it already ends in *, is shorter than the 2
     * characters the API needs before a *, or is a ZIP+4, already a whole ZIP.
     */
    private static function startsWith(string $field, string $value): string
    {
        if (! in_array($field, self::STARTS_WITH_FIELDS, true) || str_ends_with($value, '*') || strlen($value) < 2) {
            return $value;
        }

        if ($field === 'postal_code' && preg_match('/\A\d{5}\z/', $value) !== 1) {
            return $value;
        }

        return $value.'*';
    }

    /**
     * The search as label => value pairs for the results page, in field order.
     * Codes are shown as their labels (FL as Florida), a ZIP+4 gets its dash
     * back, and an exact search says so as "Matching: Exact matches only".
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
            'exact' => 'Matching',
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
                'exact' => 'Exact matches only',
                default => $value,
            };
        }

        return $summary;
    }

    /**
     * How many results a page shows. An unknown value (from a URL that fails
     * validation) counts as the default, so paging math never sees it.
     */
    public function perPage(): int
    {
        $perPage = (int) ($this->values['per_page'] ?? self::DEFAULT_PER_PAGE);

        return in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : self::DEFAULT_PER_PAGE;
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
