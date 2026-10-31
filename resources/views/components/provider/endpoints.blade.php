@props([
    'endpoints' => [],
])

<x-provider.table :headings="['Type', 'Endpoint', 'Description', 'Use', 'Content type', 'Affiliation', 'Location']">
    @foreach ($endpoints as $endpoint)
        <tr>
            <td class="px-3 py-2">{{ $endpoint->type ?? '—' }}</td>
            <td class="px-3 py-2 break-all">{{ $endpoint->endpoint ?? '—' }}</td>
            <td class="px-3 py-2">{{ $endpoint->description ?? '—' }}</td>
            <td class="px-3 py-2">{{ $endpoint->use ?? '—' }}</td>
            <td class="px-3 py-2">{{ $endpoint->contentType ?? '—' }}</td>
            <td class="px-3 py-2">{{ $endpoint->affiliation ?? '—' }}</td>
            <td class="px-3 py-2">{{ $endpoint->location ?? '—' }}</td>
        </tr>
    @endforeach
</x-provider.table>
