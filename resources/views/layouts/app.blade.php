<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-full flex-col font-sans text-slate-800 antialiased">
    <header class="bg-sky-900 text-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-4 sm:px-6">
            <a href="{{ route('search') }}" wire:navigate class="text-lg font-semibold tracking-tight">
                NPI Registry Search
            </a>
            <span class="hidden text-sm text-sky-200 sm:block">Data from the CMS NPPES NPI Registry</span>
        </div>
    </header>

    <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6 sm:py-8">
        {{ $slot }}
    </main>

    <footer class="border-t border-slate-200 bg-white">
        <div class="mx-auto max-w-7xl space-y-1 px-4 py-4 text-center text-xs text-slate-500 sm:px-6">
            <p>
                Issuance of an NPI does not ensure or validate that the health care provider is licensed or credentialed.
                <a href="https://www.cms.gov/Outreach-and-Education/Medicare-Learning-Network-MLN/MLNProducts/Downloads/NPI-What-You-Need-To-Know.pdf"
                   class="underline hover:text-slate-700" target="_blank" rel="noopener">NPI: What You Need to Know</a>
            </p>
            <p>
                Results come from the
                <a href="https://npiregistry.cms.hhs.gov/api-page" class="underline hover:text-slate-700" target="_blank" rel="noopener">NPPES NPI Registry API</a>,
                which CMS refreshes daily.
            </p>
        </div>
    </footer>
</body>
</html>
