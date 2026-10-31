@props([
    'title',
    'show' => true,
])

@if ($show)
    <section {{ $attributes->class('space-y-2') }}>
        <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $title }}</h4>
        {{ $slot }}
    </section>
@endif
