@props([
    'legend',
    'description' => null,
])

<fieldset {{ $attributes->class('rounded-lg border border-slate-200 bg-white p-4 shadow-sm sm:p-5') }}>
    <legend class="px-1 text-sm font-semibold text-slate-900">{{ $legend }}</legend>
    @if ($description)
        <p class="mb-3 text-xs text-slate-500">{{ $description }}</p>
    @endif
    <div class="grid gap-4 sm:grid-cols-2">
        {{ $slot }}
    </div>
</fieldset>
