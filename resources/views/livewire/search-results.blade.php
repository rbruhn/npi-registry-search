<div>
    <x-search.summary :summary="$this->summary()" :criteria="$criteria" />

    <section id="results" class="mt-6 scroll-mt-4" aria-labelledby="results-heading">
        @if (count($this->providers) === 0)
            <x-alert>
                @if ($page > 1)
                    No more results. <button type="button" wire:click="previousPage" class="font-medium underline">Go back a page</button>
                @else
                    No providers found. <a href="{{ route('search', $criteria) }}" wire:navigate class="font-medium underline">Modify your search</a> and try again.
                @endif
            </x-alert>
        @else
            <x-results.pager :from="$from" :to="$to" :has-previous="$hasPrevious" :has-next="$hasNext" :capped="$capped" heading />

            <div class="mt-3 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm"
                 wire:loading.class="opacity-60" wire:target="nextPage,previousPage">
                <div class="hidden grid-cols-[7rem_minmax(0,1.3fr)_7rem_minmax(0,1.6fr)_7.5rem_minmax(0,1fr)] gap-4 border-b border-slate-200 bg-slate-100 px-4 py-2 text-xs font-semibold uppercase tracking-wide text-slate-600 lg:grid"
                     aria-hidden="true">
                    <span>NPI</span>
                    <span>Name</span>
                    <span>Type</span>
                    <span>Primary practice address</span>
                    <span>Phone</span>
                    <span>Primary taxonomy</span>
                </div>

                <ol class="divide-y divide-slate-200">
                    @foreach ($this->providers as $provider)
                        <x-provider.row :provider="$provider" :expanded="in_array($provider->npi, $expanded, true)" wire:key="provider-{{ $provider->npi }}" />
                    @endforeach
                </ol>
            </div>

            <x-results.pager class="mt-3" :from="$from" :to="$to" :has-previous="$hasPrevious" :has-next="$hasNext" :capped="$capped" />
        @endif
    </section>
</div>
