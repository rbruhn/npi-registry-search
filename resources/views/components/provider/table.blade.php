@props([
    'headings' => [],
])

<div class="overflow-x-auto rounded-md border border-slate-200 bg-white">
    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
        <thead class="bg-slate-50 text-xs font-semibold text-slate-600">
            <tr>
                @foreach ($headings as $heading)
                    <th scope="col" class="px-3 py-2">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 text-slate-700">
            {{ $slot }}
        </tbody>
    </table>
</div>
