<?php

namespace App\Livewire;

use App\Npi\Data\SearchCriteria;
use Illuminate\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The search page (/). It validates with SearchCriteria's rules and sends a
 * valid search to /results with the criteria in the URL; it never calls CMS.
 */
#[Title('Search')]
class SearchForm extends Component
{
    /**
     * Each search field (the API's name, used in URLs and validation) and the
     * property that holds it on this form. Errors are reported under the
     * property name so they show next to the right field.
     */
    private const PROPERTIES = [
        'number' => 'number',
        'enumeration_type' => 'enumerationType',
        'taxonomy_description' => 'taxonomyDescription',
        'first_name' => 'firstName',
        'last_name' => 'lastName',
        'organization_name' => 'organizationName',
        'city' => 'city',
        'state' => 'state',
        'postal_code' => 'postalCode',
        'address_purpose' => 'addressPurpose',
        'exact' => 'exact',
        'per_page' => 'perPage',
    ];

    #[Url(as: 'number', except: '')]
    public string $number = '';

    #[Url(as: 'enumeration_type', except: '')]
    public string $enumerationType = '';

    #[Url(as: 'taxonomy_description', except: '')]
    public string $taxonomyDescription = '';

    #[Url(as: 'first_name', except: '')]
    public string $firstName = '';

    #[Url(as: 'last_name', except: '')]
    public string $lastName = '';

    #[Url(as: 'organization_name', except: '')]
    public string $organizationName = '';

    #[Url(as: 'city', except: '')]
    public string $city = '';

    #[Url(as: 'state', except: '')]
    public string $state = '';

    #[Url(as: 'postal_code', except: '')]
    public string $postalCode = '';

    #[Url(as: 'address_purpose', except: '')]
    public string $addressPurpose = '';

    /**
     * Unchecked, like the official site's default, names, organization name,
     * city and ZIP match by their start; checked, each must match in full,
     * with no nicknames (PLAN.md, D2).
     */
    #[Url(as: 'exact', except: false)]
    public bool $exact = false;

    /**
     * Chosen here rather than on the results page: the API gives no total, so
     * the results page couldn't say whether a bigger page would help.
     */
    #[Url(as: 'per_page', except: '50')]
    public string $perPage = '50';

    /**
     * Fills the form from the URL (Modify search, or a hand-edited link),
     * cleaned the same way as a search: unknown keys and non-text values are
     * ignored, and codes are uppercased so the dropdowns can show them.
     */
    public function mount(): void
    {
        $values = SearchCriteria::fromArray(request()->query())->toArray();

        foreach (self::PROPERTIES as $field => $property) {
            $this->{$property} = match ($property) {
                'exact' => ($values[$field] ?? '') === '1',
                'perPage' => $values[$field] ?? (string) SearchCriteria::DEFAULT_PER_PAGE,
                default => $values[$field] ?? '',
            };
        }
    }

    /**
     * Validates the cleaned-up search and, if it's valid, sends it to the
     * results page.
     */
    public function search(): void
    {
        $this->resetValidation();

        $validator = SearchCriteria::validator($this->fieldValues());

        if ($validator->fails()) {
            foreach ($validator->errors()->messages() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError(self::PROPERTIES[$field] ?? $field, $message);
                }
            }

            return;
        }

        $this->redirectRoute('results', SearchCriteria::fromArray($this->fieldValues())->toArray(), navigate: true);
    }

    /**
     * Clears the name fields that don't apply to the chosen provider type, so
     * a hidden value can't be sent and fail validation.
     */
    public function updatedEnumerationType(string $type): void
    {
        if ($type === 'NPI-1') {
            $this->organizationName = '';
        }

        if ($type === 'NPI-2') {
            $this->firstName = '';
            $this->lastName = '';
        }
    }

    public function clear(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    public function showMoreFilters(): bool
    {
        return $this->enumerationType !== ''
            || $this->organizationName !== ''
            || $this->addressPurpose !== '';
    }

    public function render(): View
    {
        return view('livewire.search-form', [
            'perPageOptions' => array_combine(SearchCriteria::PER_PAGE_OPTIONS, SearchCriteria::PER_PAGE_OPTIONS),
        ]);
    }

    /**
     * The form's values under their search field names, as text.
     *
     * @return array<string, string>
     */
    private function fieldValues(): array
    {
        $values = [];

        foreach (self::PROPERTIES as $field => $property) {
            $values[$field] = $property === 'exact'
                ? ($this->exact ? '1' : '')
                : $this->{$property};
        }

        return $values;
    }
}
