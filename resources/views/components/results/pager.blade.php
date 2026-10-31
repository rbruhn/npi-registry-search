@props([
    'from',
    'to',
    'hasPrevious' => false,
    'hasNext' => false,
    'capped' => false,
    'heading' => false,
])

@php
    $button = 'inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-40';
@endphp

<nav {{ $attributes->class('flex items-center justify-between gap-4') }} aria-label="Results pages">
    @if ($heading)
        <h2 id="results-heading" class="text-lg font-semibold text-slate-900">
            Results {{ number_format($from) }} – {{ number_format($to) }}
            @if ($capped)
                <span class="text-sm font-normal text-slate-500">(maximum 1,200)</span>
            @endif
        </h2>
    @else
        <p class="text-sm text-slate-600">Results {{ number_format($from) }} – {{ number_format($to) }}</p>
    @endif

    <div class="flex gap-2">
        <button type="button" class="{{ $button }}" wire:click="previousPage" wire:loading.attr="disabled" @disabled(! $hasPrevious)>
            <span aria-hidden="true">←</span>&nbsp;Previous
        </button>
        @if ($hasNext)
            <button type="button" class="{{ $button }}" wire:click="nextPage" wire:loading.attr="disabled">
                Next&nbsp;<span aria-hidden="true">→</span>
            </button>
        @endif
    </div>
</nav>
