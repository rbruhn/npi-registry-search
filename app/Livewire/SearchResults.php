<?php

namespace App\Livewire;

use App\Npi\Data\Provider;
use App\Npi\Data\SearchCriteria;
use App\Npi\MatchNote;
use App\Npi\NpiRegistry;
use App\Npi\NpiRegistryException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The results page (/results). The search comes from the URL, is validated
 * like the form, and runs through NpiRegistry, as many providers per page as
 * the search's page size (50 by default).
 */
#[Title('Results')]
class SearchResults extends Component
{
    /**
     * The cleaned-up search from the URL. Locked: Livewire rejects any later
     * request from the browser that tries to change it, so Previous and Next
     * can only page through the search that's on screen.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $criteria = [];

    /**
     * Whether the URL held a valid search. When it didn't, the page shows the
     * errors and never calls CMS.
     */
    #[Locked]
    public bool $isValidSearch = false;

    /**
     * In the URL, with a browser history entry for each page, so Back goes to
     * the previous page. Never trusted: clamped to 1 through the last page for
     * the page size wherever it's used.
     */
    #[Url(history: true, except: 1)]
    public int $page = 1;

    /**
     * The NPIs whose details are open. Only NPIs on the current page are
     * accepted, and the list is cleared on every page change.
     *
     * @var list<string>
     */
    public array $expanded = [];

    /**
     * This request's page of results, loaded once. Private, so it's never sent
     * to the browser: the providers come from NpiRegistry's cache on each request.
     *
     * @var array{providers: list<Provider>, failure: ?string, errors: list<string>}|null
     */
    private ?array $results = null;

    /**
     * The search on screen, built from the locked criteria once per request.
     */
    private ?SearchCriteria $search = null;

    public function mount(): void
    {
        $validator = SearchCriteria::validator(request()->query());

        $this->criteria = SearchCriteria::fromArray(request()->query())->toArray();
        $this->isValidSearch = $validator->passes();
        $this->page = $this->clampedPage($this->page);

        foreach ($validator->errors()->messages() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError($field, $message);
            }
        }
    }

    public function nextPage(): void
    {
        $this->goToPage($this->page + 1);
    }

    public function previousPage(): void
    {
        $this->goToPage($this->page - 1);
    }

    /**
     * Opens or closes one provider's details. The details come from the page
     * already loaded, so this never calls CMS. An NPI that isn't on the page
     * (a tampered request) is ignored.
     */
    public function toggleProvider(string $npi): void
    {
        $onThisPage = array_column($this->results()['providers'], 'npi');

        if (! in_array($npi, $onThisPage, true)) {
            return;
        }

        $this->expanded = in_array($npi, $this->expanded, true)
            ? array_values(array_diff($this->expanded, [$npi]))
            : [...$this->expanded, $npi];
    }

    public function render(): View
    {
        $search = $this->search();
        $perPage = $search->perPage();
        $lastPage = NpiRegistry::lastPage($perPage);
        $page = $this->clampedPage($this->page);
        $results = $this->results();
        $count = count($results['providers']);

        return view('livewire.search-results', [
            'search' => $search,
            'providers' => $results['providers'],
            'matchNotes' => array_combine(
                array_column($results['providers'], 'npi'),
                array_map(fn (Provider $provider): ?string => MatchNote::for($provider, $search), $results['providers']),
            ),
            'failure' => $results['failure'],
            'cmsErrors' => $results['errors'],
            'from' => $count > 0 ? ($page - 1) * $perPage + 1 : 0,
            'to' => ($page - 1) * $perPage + $count,
            'hasPrevious' => $page > 1,
            // There's no total count, so a full page is the only sign there may be more.
            'hasNext' => $count === $perPage && $page < $lastPage,
            'capped' => $page === $lastPage,
        ]);
    }

    private function goToPage(int $page): void
    {
        $this->page = $this->clampedPage($page);
        $this->expanded = [];
        $this->results = null;
        $this->js("document.getElementById('results')?.scrollIntoView({ behavior: 'smooth' })");
    }

    private function clampedPage(int $page): int
    {
        $lastPage = NpiRegistry::lastPage($this->search()->perPage());

        return max(1, min($lastPage, $page));
    }

    private function search(): SearchCriteria
    {
        return $this->search ??= SearchCriteria::fromArray($this->criteria);
    }

    /**
     * @return array{providers: list<Provider>, failure: ?string, errors: list<string>}
     */
    private function results(): array
    {
        if ($this->results !== null) {
            return $this->results;
        }

        if (! $this->isValidSearch) {
            return $this->results = ['providers' => [], 'failure' => null, 'errors' => []];
        }

        try {
            $providers = app(NpiRegistry::class)->search($this->search(), $this->clampedPage($this->page));

            return $this->results = ['providers' => $providers, 'failure' => null, 'errors' => []];
        } catch (NpiRegistryException $exception) {
            return $this->results = [
                'providers' => [],
                'failure' => $exception->getMessage(),
                'errors' => array_merge(...array_values($exception->errors)),
            ];
        }
    }
}
