@props([
    'provider',
])

@php
    $close = 'rounded-md border border-slate-300 bg-white px-3 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-sky-600';
    $facts = array_filter([
        'NPI' => $provider->npi,
        'Enumeration date' => $provider->enumerationDate,
        'Last updated' => $provider->lastUpdated,
        'Certification date' => $provider->certificationDate,
        'Type' => $provider->type,
        'Sole proprietor' => $provider->soleProprietor,
        'Organization subpart' => $provider->organizationSubpart,
        'Sex' => $provider->sex,
        'Status' => $provider->status,
    ]);
@endphp

<div id="provider-{{ $provider->npi }}-details" class="space-y-5 border-t border-sky-200 bg-sky-50/60 px-4 py-4 sm:px-6">
    <div class="flex items-start justify-between gap-4">
        <h3 class="text-lg font-semibold text-slate-900">{{ $provider->fullName }}</h3>
        <button type="button" class="{{ $close }}" wire:click="toggleProvider('{{ $provider->npi }}')">
            Close<span class="sr-only"> details for {{ $provider->name }}</span>
        </button>
    </div>

    <dl class="grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-3 lg:grid-cols-5">
        @foreach ($facts as $label => $value)
            <div>
                <dt class="text-xs text-slate-500">{{ $label }}</dt>
                <dd class="font-medium text-slate-800">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <x-provider.section title="Authorized official" :show="(bool) $provider->authorizedOfficial">
        <p class="text-sm text-slate-700">
            {{ $provider->authorizedOfficial?->name }}@if ($provider->authorizedOfficial?->title), {{ $provider->authorizedOfficial->title }}@endif
            @if ($provider->authorizedOfficial?->phone)
                · {{ $provider->authorizedOfficial->phone }}
            @endif
        </p>
        <p class="text-xs text-slate-500">The organization's contact for its NPI record, not the provider.</p>
    </x-provider.section>

    <x-provider.section title="Addresses">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @if ($provider->primaryAddress)
                <x-provider.address label="Primary practice location" :address="$provider->primaryAddress" />
            @endif
            @if ($provider->mailingAddress)
                <x-provider.address label="Mailing address" :address="$provider->mailingAddress" />
            @endif
            @foreach ($provider->secondaryAddresses as $address)
                <x-provider.address label="Secondary practice location" :address="$address" />
            @endforeach
        </div>
    </x-provider.section>

    <x-provider.section title="Taxonomy" :show="count($provider->taxonomies) > 0">
        <x-provider.taxonomies :taxonomies="$provider->taxonomies" />
    </x-provider.section>

    <x-provider.section title="Other names" :show="count($provider->otherNames) > 0">
        <ul class="text-sm text-slate-700">
            @foreach ($provider->otherNames as $other)
                <li>{{ $other->name }} @if ($other->type)<span class="text-slate-500">({{ $other->type }})</span>@endif</li>
            @endforeach
        </ul>
    </x-provider.section>

    <x-provider.section title="Health information exchange" :show="count($provider->endpoints) > 0">
        <x-provider.endpoints :endpoints="$provider->endpoints" />
    </x-provider.section>

    <x-provider.section title="Other identifiers" :show="count($provider->identifiers) > 0">
        <x-provider.identifiers :identifiers="$provider->identifiers" />
    </x-provider.section>

    <div class="flex flex-col gap-3 border-t border-sky-200 pt-3 text-xs text-slate-500 sm:flex-row sm:items-center sm:justify-between">
        <p>
            An NPI does not mean the provider is licensed or credentialed.
            <a href="https://npiregistry.cms.hhs.gov/provider-view/{{ $provider->npi }}" target="_blank" rel="noopener"
               class="font-medium text-sky-800 underline hover:text-sky-950">View on the official NPI Registry<span class="sr-only"> (opens in a new tab)</span></a>
        </p>
        <button type="button" class="{{ $close }} self-end sm:self-auto"
                wire:click="toggleProvider('{{ $provider->npi }}')"
                x-on:click="document.getElementById('provider-{{ $provider->npi }}').scrollIntoView({ block: 'nearest' })">
            Close<span class="sr-only"> details for {{ $provider->name }}</span>
        </button>
    </div>
</div>
