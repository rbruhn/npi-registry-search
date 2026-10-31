@props([
    'summary' => [],
    'criteria' => [],
])

<div class="flex flex-col gap-3 rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-sm sm:flex-row sm:items-center sm:justify-between">
    <div class="min-w-0">
        <h1 class="text-sm font-semibold text-slate-900">Your search</h1>
        <dl class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-600">
            @forelse ($summary as $label => $value)
                <div class="flex gap-1">
                    <dt class="text-slate-500">{{ $label }}:</dt>
                    <dd class="font-medium text-slate-800">{{ $value }}</dd>
                </div>
            @empty
                <div>No search criteria</div>
            @endforelse
        </dl>
    </div>
    <div class="flex shrink-0 gap-2">
        <a href="{{ route('search', $criteria) }}" wire:navigate
           class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">Modify search</a>
        <a href="{{ route('search') }}" wire:navigate
           class="rounded-md bg-sky-800 px-3 py-1.5 text-sm font-medium text-white hover:bg-sky-900">New search</a>
    </div>
</div>
