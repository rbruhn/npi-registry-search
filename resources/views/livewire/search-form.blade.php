<div class="mx-auto max-w-3xl">
    <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Search NPI records</h1>
    <p class="mt-1 text-sm text-slate-600">
        Fill in at least one field. State, provider type and address type need another field with them.
    </p>

    <form wire:submit="search" class="mt-6 space-y-5" novalidate>
        @error('search')
            <x-alert type="error">{{ $message }}</x-alert>
        @enderror

        <x-form.fieldset legend="Provider">
            <x-form.text-input name="number" label="NPI number" wire:model="number"
                               inputmode="numeric" maxlength="10" autocomplete="off" />
            <x-form.text-input name="taxonomyDescription" label="Taxonomy description" wire:model="taxonomyDescription"
                               hint="Part of a specialty works, e.g. pharm" />

            @if ($enumerationType !== 'NPI-2')
                <div class="space-y-2">
                    <x-form.text-input name="firstName" label="First name" wire:model="firstName"
                                       hint="Add * after 2 or more letters to match the start, e.g. rob*" />
                    <div x-data>
                        <x-form.checkbox name="exactFirstName" label="Exact first name" wire:model="exactFirstName"
                                         hint="Without this, Robert also finds Bob, Rob and Bobby."
                                         x-bind:disabled="! $wire.firstName || $wire.firstName.endsWith('*')" />
                    </div>
                </div>
                <x-form.text-input name="lastName" label="Last name" wire:model="lastName"
                                   hint="Add * after 2 or more letters to match the start, e.g. smi*" />
            @endif
        </x-form.fieldset>

        <x-form.fieldset legend="Location">
            <x-form.text-input name="city" label="City" wire:model="city" autocomplete="address-level2" />
            <x-form.state-select wire:model="state" />
            <x-form.text-input name="postalCode" label="ZIP code" wire:model="postalCode"
                               inputmode="numeric" maxlength="10" autocomplete="postal-code"
                               hint="5 or 9 digits, or the start of one followed by *, e.g. 323*" />
        </x-form.fieldset>

        <details class="group rounded-lg border border-slate-200 bg-white shadow-sm" @if ($this->showMoreFilters()) open @endif>
            <summary class="flex cursor-pointer items-center justify-between px-4 py-3 text-sm font-semibold text-slate-900 sm:px-5">
                More filters
                <span class="text-xs font-normal text-slate-500 group-open:hidden">Provider type, organization name, address type</span>
            </summary>
            <div class="grid gap-4 border-t border-slate-200 p-4 sm:grid-cols-2 sm:p-5">
                <x-form.select name="enumerationType" label="Provider type" wire:model.live="enumerationType"
                               :options="config('npi.provider_types')"
                               hint="Name fields that don't apply to the type are hidden." />

                @if ($enumerationType !== 'NPI-1')
                    <x-form.text-input name="organizationName" label="Organization name" wire:model="organizationName"
                                       hint="Matches legal, doing-business-as and former names. * works here too." />
                @endif

                <x-form.select name="addressPurpose" label="Address type" wire:model="addressPurpose"
                               :options="config('npi.address_purposes')"
                               hint="Which address the city, state and ZIP must match. Any includes mailing addresses." />
            </div>
        </details>

        <div class="flex flex-wrap items-end justify-end gap-3">
            <div class="w-40">
                <x-form.select name="perPage" label="Results per page" wire:model="perPage" :placeholder="null"
                               :options="$perPageOptions" />
            </div>
            <button type="button" wire:click="clear"
                    class="inline-flex items-center rounded-md border border-slate-300 bg-white px-5 py-2 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-sky-600 focus:ring-offset-2 disabled:opacity-60"
                    wire:loading.attr="disabled">
                Clear
            </button>
            <button type="submit"
                    class="inline-flex items-center rounded-md bg-sky-800 px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-900 focus:outline-none focus:ring-2 focus:ring-sky-600 focus:ring-offset-2 disabled:opacity-60"
                    wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="search">Search</span>
                <span wire:loading wire:target="search">Searching…</span>
            </button>
        </div>
    </form>
</div>
