@props([
    'address',
])

<div {{ $attributes->class('rounded-md border border-slate-200 bg-white p-3 text-sm') }}>
    <p class="font-medium text-slate-900">{{ $address->label }}</p>
    <address class="mt-1 not-italic text-slate-700">
        @foreach ($address->lines as $line)
            {{ $line }}<br>
        @endforeach
        {{ $address->cityStateZip }}
        @if ($address->country && $address->country !== 'United States')
            <br>{{ $address->country }}
        @endif
    </address>
    <dl class="mt-2 grid grid-cols-[auto_1fr] gap-x-2 text-xs text-slate-600">
        <dt>Phone</dt>
        <dd>{{ $address->phone ?? '—' }}</dd>
        <dt>Fax</dt>
        <dd>{{ $address->fax ?? '—' }}</dd>
    </dl>
    <a href="{{ $address->mapUrl }}" target="_blank" rel="noopener"
       class="mt-2 inline-block text-xs font-medium text-sky-800 underline hover:text-sky-950">View map<span class="sr-only"> (opens in a new tab)</span></a>
</div>
