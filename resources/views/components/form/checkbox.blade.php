@props([
    'name',
    'label',
    'hint' => null,
])

@php($id = 'field-'.$name)

<div class="flex items-start gap-2">
    <input
        id="{{ $id }}"
        type="checkbox"
        @if ($hint) aria-describedby="{{ $id }}-hint" @endif
        {{ $attributes->class('mt-0.5 size-4 rounded border-slate-300 text-sky-700 focus:ring-sky-600 disabled:opacity-50') }}
    >
    <div>
        <label for="{{ $id }}" class="text-sm text-slate-700">{{ $label }}</label>
        @if ($hint)
            <p id="{{ $id }}-hint" class="text-xs text-slate-500">{{ $hint }}</p>
        @endif
    </div>
</div>
