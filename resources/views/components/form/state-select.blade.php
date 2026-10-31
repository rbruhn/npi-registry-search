@props([
    'name' => 'state',
    'label' => 'State',
])

<x-form.select :name="$name" :label="$label" :options="config('npi.states')" {{ $attributes }} />
