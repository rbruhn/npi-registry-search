@props([
    'identifiers' => [],
])

<x-provider.table :headings="['Issuer', 'State', 'Number']">
    @foreach ($identifiers as $identifier)
        <tr>
            <td class="px-3 py-2">{{ $identifier->issuer ?? '—' }}</td>
            <td class="px-3 py-2">{{ $identifier->state ?? '—' }}</td>
            <td class="px-3 py-2">{{ $identifier->number }}</td>
        </tr>
    @endforeach
</x-provider.table>
