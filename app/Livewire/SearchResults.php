<?php

namespace App\Livewire;

use App\Support\PrototypeProviders;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Results')]
class SearchResults extends Component
{
    public const PER_PAGE = 50;

    public const MAX_PAGE = 24;

    /**
     * Prototype: the criteria straight from the query string.
     * The test-first build replaces this with a #[Locked] SearchCriteria.
     *
     * @var array<string, string>
     */
    public array $criteria = [];

    #[Url(history: true, except: 1)]
    public int $page = 1;

    /** @var list<string> */
    public array $expanded = [];

    public function mount(): void
    {
        $this->criteria = array_filter(
            request()->only([
                'number', 'enumeration_type', 'taxonomy_description', 'first_name', 'exact_first_name',
                'last_name', 'organization_name', 'city', 'state', 'postal_code', 'address_purpose',
            ]),
            fn ($value) => is_string($value) && $value !== '',
        );
        $this->page = max(1, min(self::MAX_PAGE, $this->page));
    }

    /**
     * @return list<object>
     */
    #[Computed]
    public function providers(): array
    {
        return PrototypeProviders::page($this->criteria['city'] ?? null);
    }

    public function nextPage(): void
    {
        $this->goToPage($this->page + 1);
    }

    public function previousPage(): void
    {
        $this->goToPage($this->page - 1);
    }

    public function toggleProvider(string $npi): void
    {
        if (! collect($this->providers)->contains('npi', $npi)) {
            return;
        }

        $this->expanded = in_array($npi, $this->expanded, true)
            ? array_values(array_diff($this->expanded, [$npi]))
            : [...$this->expanded, $npi];
    }

    /**
     * The search as label => value pairs for the summary line.
     *
     * @return array<string, string>
     */
    public function summary(): array
    {
        $labels = [
            'number' => 'NPI',
            'enumeration_type' => 'Type',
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
        foreach ($labels as $key => $label) {
            if (isset($this->criteria[$key])) {
                $summary[$label] = match ($key) {
                    'enumeration_type' => config('npi.provider_types')[$this->criteria[$key]] ?? $this->criteria[$key],
                    'address_purpose' => config('npi.address_purposes')[$this->criteria[$key]] ?? $this->criteria[$key],
                    default => $this->criteria[$key],
                };
            }
        }

        if (isset($this->criteria['exact_first_name'], $this->criteria['first_name'])) {
            $summary['First name'] .= ' (exact)';
        }

        return $summary;
    }

    private function goToPage(int $page): void
    {
        $this->page = max(1, min(self::MAX_PAGE, $page));
        $this->expanded = [];
        $this->js("document.getElementById('results')?.scrollIntoView({ behavior: 'smooth' })");
    }

    public function render()
    {
        $count = count($this->providers);

        return view('livewire.search-results', [
            'from' => $count ? ($this->page - 1) * self::PER_PAGE + 1 : 0,
            'to' => ($this->page - 1) * self::PER_PAGE + $count,
            'hasPrevious' => $this->page > 1,
            'hasNext' => $count === self::PER_PAGE && $this->page < self::MAX_PAGE,
            'capped' => $this->page === self::MAX_PAGE,
        ]);
    }
}
