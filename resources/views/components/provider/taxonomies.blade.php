@props([
    'taxonomies' => [],
])

<x-provider.table :headings="['Primary', 'Taxonomy', 'State', 'License number']">
    @foreach ($taxonomies as $taxonomy)
        <tr>
            <td class="px-3 py-2">{{ $taxonomy->primary ? 'Yes' : 'No' }}</td>
            <td class="px-3 py-2">
                <span class="font-mono text-xs text-slate-500">{{ $taxonomy->code }}</span>
                {{ $taxonomy->description }}
            </td>
            <td class="px-3 py-2">{{ $taxonomy->state ?? '—' }}</td>
            <td class="px-3 py-2">{{ $taxonomy->license ?? '—' }}</td>
        </tr>
    @endforeach
</x-provider.table>
