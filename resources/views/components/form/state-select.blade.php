@props([
    'name' => 'state',
    'label' => 'State (U.S.)',
])

<x-form.select :name="$name" :label="$label" :options="config('npi.states')" {{ $attributes }} />
