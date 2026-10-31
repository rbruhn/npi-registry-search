@props([
    'type' => 'info',
])

<div
    role="{{ $type === 'error' ? 'alert' : 'status' }}"
    {{ $attributes->class([
        'rounded-md border px-4 py-3 text-sm',
        'border-sky-200 bg-sky-50 text-sky-900' => $type === 'info',
        'border-red-200 bg-red-50 text-red-900' => $type === 'error',
    ]) }}
>
    {{ $slot }}
</div>
