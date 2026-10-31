<?php

namespace App\Livewire;

use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Search')]
class SearchForm extends Component
{
    #[Url(as: 'number', except: '')]
    public string $number = '';

    #[Url(as: 'enumeration_type', except: '')]
    public string $enumerationType = '';

    #[Url(as: 'taxonomy_description', except: '')]
    public string $taxonomyDescription = '';

    #[Url(as: 'first_name', except: '')]
    public string $firstName = '';

    #[Url(as: 'exact_first_name', except: false)]
    public bool $exactFirstName = false;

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
     * Prototype: sends the filled-in fields to the results page as-is.
     * Validation and SearchCriteria come with the test-first build.
     */
    public function search(): void
    {
        $query = array_filter([
            'number' => $this->number,
            'enumeration_type' => $this->enumerationType,
            'taxonomy_description' => $this->taxonomyDescription,
            'first_name' => $this->firstName,
            'exact_first_name' => $this->exactFirstName ? '1' : '',
            'last_name' => $this->lastName,
            'organization_name' => $this->organizationName,
            'city' => $this->city,
            'state' => $this->state,
            'postal_code' => $this->postalCode,
            'address_purpose' => $this->addressPurpose,
        ], fn (string $value) => $value !== '');

        $this->redirectRoute('results', $query, navigate: true);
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

    public function render()
    {
        return view('livewire.search-form');
    }
}
