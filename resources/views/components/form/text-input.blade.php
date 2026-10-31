@props([
    'name',
    'label',
    'hint' => null,
    'type' => 'text',
])

@php($id = 'field-'.$name)

<div>
    <label for="{{ $id }}" class="block text-sm font-medium text-slate-700">{{ $label }}</label>
    <input
        id="{{ $id }}"
        type="{{ $type }}"
        @if ($hint) aria-describedby="{{ $id }}-hint" @endif
        @error($name) aria-invalid="true" @enderror
        {{ $attributes->class([
            'mt-1 block w-full rounded-md border px-3 py-2 text-sm shadow-sm focus:outline-none focus:ring-2',
            'border-slate-300 focus:border-sky-600 focus:ring-sky-600/30' => ! $errors->has($name),
            'border-red-500 focus:border-red-600 focus:ring-red-600/30' => $errors->has($name),
        ]) }}
    >
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
    @enderror
</div>
