@props([
    'provider',
    'matchNote' => null,
    'expanded' => false,
])

@php
    $label = 'text-xs font-semibold uppercase tracking-wide text-slate-500 lg:sr-only';
@endphp

<li id="provider-{{ $provider->npi }}" {{ $attributes->class(['scroll-mt-4', 'bg-sky-50/60' => $expanded]) }}>
    <div class="grid grid-cols-2 gap-x-4 gap-y-2 px-4 py-3 text-sm lg:grid-cols-[7rem_minmax(0,1.3fr)_7rem_minmax(0,1.6fr)_7.5rem_minmax(0,1fr)] lg:gap-y-0">
        <div class="col-span-2 lg:col-span-1">
            <span class="{{ $label }}">NPI</span>
            <button type="button"
                    wire:click="toggleProvider('{{ $provider->npi }}')"
                    aria-expanded="{{ $expanded ? 'true' : 'false' }}"
                    aria-controls="provider-{{ $provider->npi }}-details"
                    class="inline-flex items-center gap-1 font-mono font-medium text-sky-800 underline decoration-sky-300 underline-offset-2 hover:text-sky-950 focus:outline-none focus:ring-2 focus:ring-sky-600">
                {{ $provider->npi }}
                <span aria-hidden="true" class="text-xs no-underline">{{ $expanded ? '▲' : '▼' }}</span>
                <span class="sr-only">{{ $expanded ? 'Hide' : 'Show' }} details for {{ $provider->name }}</span>
            </button>
        </div>

        <div class="col-span-2 lg:col-span-1">
            <span class="{{ $label }}">Name</span>
            <p class="font-medium text-slate-900">{{ $provider->name }}</p>
        </div>

        <div>
            <span class="{{ $label }}">Type</span>
            <p class="text-slate-700">{{ $provider->type }}</p>
        </div>

        <div class="col-span-2 lg:col-span-1">
            <span class="{{ $label }}">Primary practice address</span>
            @if ($provider->primaryAddress)
                <p class="text-slate-700">
                    @foreach ($provider->primaryAddress->lines as $line)
                        {{ $line }}<br>
                    @endforeach
                    {{ $provider->primaryAddress->cityStateZip }}
                </p>
            @else
                <p class="text-slate-400">Not listed</p>
            @endif
            @if ($matchNote)
                <p class="mt-1 text-xs text-amber-800">{{ $matchNote }}</p>
            @endif
        </div>

        <div>
            <span class="{{ $label }}">Phone</span>
            <p class="text-slate-700">{{ $provider->primaryAddress?->phone ?? '—' }}</p>
        </div>

        <div>
            <span class="{{ $label }}">Primary taxonomy</span>
            <p class="text-slate-700">{{ $provider->primaryTaxonomy?->description ?? '—' }}</p>
        </div>
    </div>

    @if ($expanded)
        <x-provider.details :provider="$provider" />
    @endif
</li>
