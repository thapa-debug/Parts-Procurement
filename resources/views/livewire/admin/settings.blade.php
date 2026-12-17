<div class="flex flex-col gap-8 lg:flex-row">
    <nav class="shrink-0 lg:sticky lg:top-6 lg:h-fit lg:w-56">
        <h1 class="text-2xl font-semibold text-ink">{{ __('admin.settings.heading') }}</h1>
        <p class="mt-1 text-sm text-ink-muted">{{ __('admin.settings.subheading') }}</p>

        <ul class="mt-6 space-y-1">
            @foreach (\App\Livewire\Admin\Settings::sections() as $key => $label)
                <li>
                    <button
                        type="button"
                        wire:click="showSection('{{ $key }}')"
                        @if ($activeSection === $key) aria-current="page" @endif
                        class="block w-full rounded-md px-3 py-2 text-left text-sm transition duration-150 {{ $activeSection === $key ? 'bg-brand-50 font-semibold text-brand-700' : 'font-medium text-ink-muted hover:bg-surface-muted hover:text-ink' }}"
                    >
                        {{ $label }}
                    </button>
                </li>
            @endforeach
        </ul>
    </nav>

    <div class="min-w-0 flex-1">
        @if ($activeSection === 'general')
            <form wire:submit="save" class="max-w-2xl space-y-8">
                <div class="rounded-lg border border-line bg-surface p-6 shadow-sm">
                    <h2 class="text-base font-semibold text-ink">{{ __('admin.settings.margin_section') }}</h2>

                    <div class="mt-4 grid grid-cols-2 gap-4">
                        <div>
                            <label for="margin_rate" class="block text-sm font-medium text-ink">
                                {{ __('admin.settings.margin_rate_label') }} <x-required-mark />
                            </label>
                            <input
                                id="margin_rate"
                                type="number"
                                min="0"
                                wire:model="margin_rate"
                                placeholder="{{ __('admin.settings.margin_rate_placeholder') }}"
                                class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                            >
                            @error('margin_rate')
                                <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="margin_min_fee" class="block text-sm font-medium text-ink">
                                {{ __('admin.settings.margin_min_fee_label') }} <x-required-mark />
                            </label>
                            <input
                                id="margin_min_fee"
                                type="number"
                                min="0"
                                wire:model="margin_min_fee"
                                placeholder="{{ __('admin.settings.margin_min_fee_placeholder') }}"
                                class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                            >
                            @error('margin_min_fee')
                                <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <p class="mt-3 text-xs text-ink-muted">{{ __('admin.settings.margin_help') }}</p>
                </div>

                <div class="rounded-lg border border-line bg-surface p-6 shadow-sm">
                    <h2 class="text-base font-semibold text-ink">{{ __('admin.settings.sender_section') }}</h2>

                    <div class="mt-4">
                        <label for="admin_sender_email" class="block text-sm font-medium text-ink">
                            {{ __('admin.settings.admin_sender_email_label') }} <x-required-mark />
                        </label>
                        <input
                            id="admin_sender_email"
                            type="email"
                            wire:model="admin_sender_email"
                            placeholder="{{ __('admin.settings.admin_sender_email_placeholder') }}"
                            class="mt-1.5 block w-full max-w-sm rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                        >
                        @error('admin_sender_email')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        <p class="mt-2 text-xs text-ink-muted">{{ __('admin.settings.admin_sender_email_help') }}</p>
                    </div>
                </div>

                <div class="flex items-center gap-4">
                    <button
                        type="submit"
                        class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700"
                        wire:loading.attr="disabled"
                        wire:target="save"
                    >
                        {{ __('admin.settings.save_button') }}
                    </button>
                </div>
            </form>
        @endif

        @if ($activeSection === 'countries')
            <div class="max-w-2xl rounded-lg border border-line bg-surface p-6 shadow-sm">
                <h2 class="text-base font-semibold text-ink">{{ __('admin.settings.countries_section') }}</h2>
                <p class="mt-1 text-xs text-ink-muted">{{ __('admin.settings.countries_help') }}</p>

                <div class="mt-4 flex items-end gap-3">
                    <div class="flex-1">
                        <label for="new_country_name" class="block text-sm font-medium text-ink">
                            {{ __('admin.settings.country_name_label') }} <x-required-mark />
                        </label>
                        <input
                            id="new_country_name"
                            type="text"
                            wire:model="new_country_name"
                            wire:keydown.enter.prevent="addCountry"
                            placeholder="{{ __('admin.settings.country_name_placeholder') }}"
                            class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                        >
                    </div>
                    <button
                        type="button"
                        wire:click="addCountry"
                        wire:loading.attr="disabled"
                        wire:target="addCountry"
                        class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{ __('admin.settings.add_country_button') }}
                    </button>
                </div>
                @error('new_country_name')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror

                <div class="mt-4">
                    <input
                        type="search"
                        wire:model.live.debounce.300ms="countrySearch"
                        placeholder="{{ __('admin.settings.country_search_placeholder') }}"
                        class="w-full max-w-sm rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                    >
                </div>

                <div class="mt-4 max-h-80 overflow-y-auto overflow-x-auto rounded-md border border-line">
                    <table class="min-w-full divide-y divide-line text-sm">
                        <thead class="sticky top-0 bg-surface-muted">
                            <tr class="text-left text-xs font-medium uppercase tracking-wide text-ink-muted">
                                <th class="px-4 py-2.5">{{ __('admin.settings.country_table.name') }}</th>
                                <th class="px-4 py-2.5">{{ __('admin.settings.country_table.status') }}</th>
                                <th class="px-4 py-2.5">{{ __('admin.settings.country_table.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @forelse ($countries as $country)
                                <tr wire:key="country-{{ $country->id }}" class="{{ $country->is_active ? '' : 'opacity-60' }}">
                                    @if ($editingCountryId === $country->id)
                                        <td class="px-4 py-2.5" colspan="2">
                                            <input
                                                type="text"
                                                wire:model="editing_country_name"
                                                wire:keydown.enter.prevent="saveCountry"
                                                class="block w-full rounded-md border border-line bg-surface px-2 py-1 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                                            >
                                            @error('editing_country_name')
                                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                            @enderror
                                        </td>
                                        <td class="px-4 py-2.5 text-right">
                                            <button type="button" wire:click="saveCountry" class="text-sm font-medium text-brand-700 hover:text-brand-800">
                                                {{ __('admin.settings.save_country_button') }}
                                            </button>
                                            <button type="button" wire:click="cancelEditingCountry" class="ml-3 text-sm font-medium text-ink-muted hover:text-ink">
                                                {{ __('admin.settings.cancel_button') }}
                                            </button>
                                        </td>
                                    @else
                                        <td class="px-4 py-2.5 font-medium text-ink">{{ $country->name }}</td>
                                        <td class="px-4 py-2.5">
                                            @if ($country->is_active)
                                                <span class="inline-flex rounded-full bg-green-50 px-2.5 py-1 text-xs font-medium text-green-700">
                                                    {{ __('admin.settings.country_status.active') }}
                                                </span>
                                            @else
                                                <span class="inline-flex rounded-full bg-surface-muted px-2.5 py-1 text-xs font-medium text-ink-muted">
                                                    {{ __('admin.settings.country_status.inactive') }}
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-2.5 text-right">
                                            <button type="button" wire:click="startEditingCountry({{ $country->id }})" class="text-sm font-medium text-brand-700 hover:text-brand-800">
                                                {{ __('admin.settings.edit_country_button') }}
                                            </button>
                                            <button
                                                type="button"
                                                wire:click="toggleCountryActive({{ $country->id }})"
                                                class="ml-3 text-sm font-medium {{ $country->is_active ? 'text-red-600 hover:text-red-700' : 'text-brand-700 hover:text-brand-800' }}"
                                            >
                                                {{ $country->is_active ? __('admin.settings.deactivate_country_button') : __('admin.settings.activate_country_button') }}
                                            </button>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-4 py-8 text-center text-ink-muted">
                                        {{ $countrySearch ? __('admin.settings.country_empty_search') : __('admin.settings.country_empty') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($activeSection === 'makers')
            <div class="max-w-2xl rounded-lg border border-line bg-surface p-6 shadow-sm">
                <h2 class="text-base font-semibold text-ink">{{ __('admin.settings.makers_section') }}</h2>
                <p class="mt-1 text-xs text-ink-muted">{{ __('admin.settings.makers_help') }}</p>

                <div class="mt-4 flex items-end gap-3">
                    <div class="flex-1">
                        <label for="new_maker_name" class="block text-sm font-medium text-ink">
                            {{ __('admin.settings.maker_name_label') }} <x-required-mark />
                        </label>
                        <input
                            id="new_maker_name"
                            type="text"
                            wire:model="new_maker_name"
                            wire:keydown.enter.prevent="addMaker"
                            placeholder="{{ __('admin.settings.maker_name_placeholder') }}"
                            class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                        >
                    </div>
                    <button
                        type="button"
                        wire:click="addMaker"
                        wire:loading.attr="disabled"
                        wire:target="addMaker"
                        class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{ __('admin.settings.add_maker_button') }}
                    </button>
                </div>
                @error('new_maker_name')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror

                <div class="mt-4">
                    <input
                        type="search"
                        wire:model.live.debounce.300ms="makerSearch"
                        placeholder="{{ __('admin.settings.maker_search_placeholder') }}"
                        class="w-full max-w-sm rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                    >
                </div>

                <div class="mt-4 max-h-80 overflow-y-auto overflow-x-auto rounded-md border border-line">
                    <table class="min-w-full divide-y divide-line text-sm">
                        <thead class="sticky top-0 bg-surface-muted">
                            <tr class="text-left text-xs font-medium uppercase tracking-wide text-ink-muted">
                                <th class="px-4 py-2.5">{{ __('admin.settings.maker_table.name') }}</th>
                                <th class="px-4 py-2.5">{{ __('admin.settings.maker_table.status') }}</th>
                                <th class="px-4 py-2.5">{{ __('admin.settings.maker_table.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @forelse ($makers as $maker)
                                <tr wire:key="maker-{{ $maker->id }}" class="{{ $maker->is_active ? '' : 'opacity-60' }}">
                                    @if ($editingMakerId === $maker->id)
                                        <td class="px-4 py-2.5" colspan="2">
                                            <input
                                                type="text"
                                                wire:model="editing_maker_name"
                                                wire:keydown.enter.prevent="saveMaker"
                                                class="block w-full rounded-md border border-line bg-surface px-2 py-1 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                                            >
                                            @error('editing_maker_name')
                                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                            @enderror
                                        </td>
                                        <td class="px-4 py-2.5 text-right">
                                            <button type="button" wire:click="saveMaker" class="text-sm font-medium text-brand-700 hover:text-brand-800">
                                                {{ __('admin.settings.save_maker_button') }}
                                            </button>
                                            <button type="button" wire:click="cancelEditingMaker" class="ml-3 text-sm font-medium text-ink-muted hover:text-ink">
                                                {{ __('admin.settings.cancel_button') }}
                                            </button>
                                        </td>
                                    @else
                                        <td class="px-4 py-2.5 font-medium text-ink">{{ $maker->name }}</td>
                                        <td class="px-4 py-2.5">
                                            @if ($maker->is_active)
                                                <span class="inline-flex rounded-full bg-green-50 px-2.5 py-1 text-xs font-medium text-green-700">
                                                    {{ __('admin.settings.maker_status.active') }}
                                                </span>
                                            @else
                                                <span class="inline-flex rounded-full bg-surface-muted px-2.5 py-1 text-xs font-medium text-ink-muted">
                                                    {{ __('admin.settings.maker_status.inactive') }}
                                                </span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-2.5 text-right">
                                            <button type="button" wire:click="startEditingMaker({{ $maker->id }})" class="text-sm font-medium text-brand-700 hover:text-brand-800">
                                                {{ __('admin.settings.edit_maker_button') }}
                                            </button>
                                            <button
                                                type="button"
                                                wire:click="toggleMakerActive({{ $maker->id }})"
                                                class="ml-3 text-sm font-medium {{ $maker->is_active ? 'text-red-600 hover:text-red-700' : 'text-brand-700 hover:text-brand-800' }}"
                                            >
                                                {{ $maker->is_active ? __('admin.settings.deactivate_maker_button') : __('admin.settings.activate_maker_button') }}
                                            </button>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-4 py-8 text-center text-ink-muted">
                                        {{ $makerSearch ? __('admin.settings.maker_empty_search') : __('admin.settings.maker_empty') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($activeSection === 'shipping_brackets')
            <div class="max-w-2xl rounded-lg border border-line bg-surface p-6 shadow-sm">
                <h2 class="text-base font-semibold text-ink">{{ __('admin.settings.shipping_brackets_section') }}</h2>
                <p class="mt-1 text-xs text-ink-muted">{{ __('admin.settings.shipping_brackets_help') }}</p>

                <div class="mt-4 flex items-end gap-3">
                    <div>
                        <label for="new_bracket_upper_kg" class="block text-sm font-medium text-ink">
                            {{ __('admin.settings.bracket_upper_kg_label') }}
                        </label>
                        <input
                            id="new_bracket_upper_kg"
                            type="number"
                            step="0.01"
                            min="0.01"
                            wire:model="new_bracket_upper_kg"
                            placeholder="{{ __('admin.settings.bracket_upper_kg_placeholder') }}"
                            class="mt-1.5 block w-40 rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                        >
                        <p class="mt-1 text-xs text-ink-muted">{{ __('admin.settings.bracket_upper_kg_help') }}</p>
                    </div>
                    <div>
                        <label for="new_bracket_fee" class="block text-sm font-medium text-ink">
                            {{ __('admin.settings.bracket_fee_label') }} <x-required-mark />
                        </label>
                        <input
                            id="new_bracket_fee"
                            type="number"
                            min="0"
                            wire:model="new_bracket_fee"
                            placeholder="{{ __('admin.settings.bracket_fee_placeholder') }}"
                            class="mt-1.5 block w-48 rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                        >
                    </div>
                    <button
                        type="button"
                        wire:click="addBracket"
                        wire:loading.attr="disabled"
                        wire:target="addBracket"
                        class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{ __('admin.settings.add_bracket_button') }}
                    </button>
                </div>
                @error('new_bracket_upper_kg')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror
                @error('new_bracket_fee')
                    <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                @enderror

                <div class="mt-4 overflow-x-auto rounded-md border border-line">
                    <table class="min-w-full divide-y divide-line text-sm">
                        <thead class="bg-surface-muted">
                            <tr class="text-left text-xs font-medium uppercase tracking-wide text-ink-muted">
                                <th class="px-4 py-2.5">{{ __('admin.settings.bracket_table.range') }}</th>
                                <th class="px-4 py-2.5">{{ __('admin.settings.bracket_table.fee') }}</th>
                                <th class="px-4 py-2.5">{{ __('admin.settings.bracket_table.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @php $previousUpperKg = 0; @endphp
                            @forelse ($brackets as $bracket)
                                <tr wire:key="bracket-{{ $bracket->id }}">
                                    @if ($editingBracketId === $bracket->id)
                                        <td class="px-4 py-2.5" colspan="2">
                                            <div class="flex gap-3">
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="0.01"
                                                    wire:model="editing_bracket_upper_kg"
                                                    placeholder="{{ __('admin.settings.bracket_upper_kg_placeholder') }}"
                                                    class="block w-32 rounded-md border border-line bg-surface px-2 py-1 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                                                >
                                                <input
                                                    type="number"
                                                    min="0"
                                                    wire:model="editing_bracket_fee"
                                                    class="block w-48 rounded-md border border-line bg-surface px-2 py-1 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                                                >
                                            </div>
                                            @error('editing_bracket_upper_kg')
                                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                            @enderror
                                            @error('editing_bracket_fee')
                                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                            @enderror
                                        </td>
                                        <td class="px-4 py-2.5 text-right">
                                            <button type="button" wire:click="saveBracket" class="text-sm font-medium text-brand-700 hover:text-brand-800">
                                                {{ __('admin.settings.save_bracket_button') }}
                                            </button>
                                            <button type="button" wire:click="cancelEditingBracket" class="ml-3 text-sm font-medium text-ink-muted hover:text-ink">
                                                {{ __('admin.settings.cancel_button') }}
                                            </button>
                                        </td>
                                    @else
                                        <td class="px-4 py-2.5 font-medium text-ink">
                                            @if ($bracket->upper_kg === null)
                                                {{ __('admin.settings.bracket_range_and_above', ['from' => $previousUpperKg]) }}
                                            @elseif ($previousUpperKg == 0)
                                                {{ __('admin.settings.bracket_range_from_zero', ['to' => $bracket->upper_kg]) }}
                                            @else
                                                {{ __('admin.settings.bracket_range', ['from' => $previousUpperKg, 'to' => $bracket->upper_kg]) }}
                                            @endif
                                        </td>
                                        <td class="px-4 py-2.5 text-ink">¥{{ number_format($bracket->fee) }}</td>
                                        <td class="px-4 py-2.5 text-right">
                                            <button type="button" wire:click="startEditingBracket({{ $bracket->id }})" class="text-sm font-medium text-brand-700 hover:text-brand-800">
                                                {{ __('admin.settings.edit_bracket_button') }}
                                            </button>
                                            <button
                                                type="button"
                                                wire:click="deleteBracket({{ $bracket->id }})"
                                                wire:confirm="{{ __('admin.settings.delete_bracket_confirm') }}"
                                                class="ml-3 text-sm font-medium text-red-600 hover:text-red-700"
                                            >
                                                {{ __('admin.settings.delete_bracket_button') }}
                                            </button>
                                        </td>
                                    @endif
                                </tr>
                                @php $previousUpperKg = $bracket->upper_kg ?? $previousUpperKg; @endphp
                            @empty
                                <tr>
                                    <td colspan="3" class="px-4 py-8 text-center text-ink-muted">
                                        {{ __('admin.settings.bracket_empty') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($activeSection === 'company_addresses')
            <div class="max-w-2xl space-y-6">
                <div class="rounded-lg border border-line bg-surface p-6 shadow-sm">
                    <h2 class="text-base font-semibold text-ink">{{ __('admin.settings.company_addresses_section') }}</h2>
                    <p class="mt-1 text-xs text-ink-muted">{{ __('admin.settings.company_addresses_help') }}</p>

                    <ul class="mt-4 divide-y divide-line rounded-md border border-line">
                        @forelse ($companyAddresses as $address)
                            <li wire:key="company-address-{{ $address->id }}" class="flex flex-wrap items-start justify-between gap-3 px-4 py-3 text-sm {{ $editingCompanyAddressId === $address->id ? 'bg-brand-50' : '' }}">
                                <div class="min-w-0">
                                    <p class="font-medium text-ink">{{ $address->label }}</p>
                                    <p class="mt-0.5 text-ink-muted">
                                        〒{{ $address->postal_code }} {{ $address->prefecture }} {{ $address->city }} {{ $address->address_line1 }}@if ($address->address_line2) {{ $address->address_line2 }}@endif
                                    </p>
                                    <p class="text-ink-muted">
                                        @if ($address->recipient_name){{ $address->recipient_name }} · @endif{{ $address->phone }}
                                    </p>
                                </div>
                                <div class="shrink-0">
                                    <button type="button" wire:click="startEditingCompanyAddress({{ $address->id }})" class="text-sm font-medium text-brand-700 hover:text-brand-800">
                                        {{ __('admin.settings.edit_company_address_button') }}
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="deleteCompanyAddress({{ $address->id }})"
                                        wire:confirm="{{ __('admin.settings.delete_company_address_confirm', ['label' => $address->label]) }}"
                                        class="ml-3 text-sm font-medium text-red-600 hover:text-red-700"
                                    >
                                        {{ __('admin.settings.delete_company_address_button') }}
                                    </button>
                                </div>
                            </li>
                        @empty
                            <li class="px-4 py-6 text-center text-sm text-ink-muted">{{ __('admin.settings.company_address_empty') }}</li>
                        @endforelse
                    </ul>
                </div>

                <form wire:submit="saveCompanyAddress" class="rounded-lg border border-line bg-surface p-6 shadow-sm">
                    <h2 class="text-base font-semibold text-ink">
                        {{ $editingCompanyAddressId ? __('admin.settings.company_address_edit_heading') : __('admin.settings.company_address_add_heading') }}
                    </h2>
                    <p class="mt-1 text-xs text-ink-muted">{{ __('admin.settings.company_address_japanese_hint') }}</p>

                    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="company_address_label" class="block text-sm font-medium text-ink">
                                {{ __('admin.settings.company_address_label_label') }} <x-required-mark />
                            </label>
                            <input
                                id="company_address_label"
                                type="text"
                                wire:model="company_address_label"
                                placeholder="{{ __('admin.settings.company_address_label_placeholder') }}"
                                class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                            >
                            <p class="mt-1 text-xs text-ink-muted">{{ __('admin.settings.company_address_label_help') }}</p>
                            @error('company_address_label')
                                <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="company_address_recipient_name" class="block text-sm font-medium text-ink">
                                {{ __('admin.settings.company_address_recipient_name_label') }}
                            </label>
                            <input
                                id="company_address_recipient_name"
                                type="text"
                                wire:model="company_address_recipient_name"
                                placeholder="{{ __('admin.settings.company_address_recipient_name_placeholder') }}"
                                class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                            >
                            @error('company_address_recipient_name')
                                <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="company_address_phone" class="block text-sm font-medium text-ink">
                                {{ __('admin.settings.company_address_phone_label') }} <x-required-mark />
                            </label>
                            <input
                                id="company_address_phone"
                                type="tel"
                                wire:model="company_address_phone"
                                placeholder="{{ __('admin.settings.company_address_phone_placeholder') }}"
                                class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                            >
                            @error('company_address_phone')
                                <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="company_address_postal_code" class="block text-sm font-medium text-ink">
                                {{ __('admin.settings.company_address_postal_code_label') }} <x-required-mark />
                            </label>
                            <input
                                id="company_address_postal_code"
                                type="text"
                                wire:model="company_address_postal_code"
                                placeholder="{{ __('admin.settings.company_address_postal_code_placeholder') }}"
                                class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                            >
                            @error('company_address_postal_code')
                                <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="company_address_prefecture" class="block text-sm font-medium text-ink">
                                {{ __('admin.settings.company_address_prefecture_label') }} <x-required-mark />
                            </label>
                            <input
                                id="company_address_prefecture"
                                type="text"
                                wire:model="company_address_prefecture"
                                placeholder="{{ __('admin.settings.company_address_prefecture_placeholder') }}"
                                class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                            >
                            @error('company_address_prefecture')
                                <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="company_address_city" class="block text-sm font-medium text-ink">
                                {{ __('admin.settings.company_address_city_label') }} <x-required-mark />
                            </label>
                            <input
                                id="company_address_city"
                                type="text"
                                wire:model="company_address_city"
                                placeholder="{{ __('admin.settings.company_address_city_placeholder') }}"
                                class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                            >
                            @error('company_address_city')
                                <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label for="company_address_line1" class="block text-sm font-medium text-ink">
                                {{ __('admin.settings.company_address_line1_label') }} <x-required-mark />
                            </label>
                            <input
                                id="company_address_line1"
                                type="text"
                                wire:model="company_address_line1"
                                placeholder="{{ __('admin.settings.company_address_line1_placeholder') }}"
                                class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                            >
                            @error('company_address_line1')
                                <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label for="company_address_line2" class="block text-sm font-medium text-ink">
                                {{ __('admin.settings.company_address_line2_label') }}
                            </label>
                            <input
                                id="company_address_line2"
                                type="text"
                                wire:model="company_address_line2"
                                placeholder="{{ __('admin.settings.company_address_line2_placeholder') }}"
                                class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"
                            >
                            @error('company_address_line2')
                                <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="mt-5 flex items-center gap-3">
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="saveCompanyAddress"
                            class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {{ $editingCompanyAddressId ? __('admin.settings.save_company_address_button') : __('admin.settings.add_company_address_button') }}
                        </button>
                        @if ($editingCompanyAddressId)
                            <button type="button" wire:click="cancelEditingCompanyAddress" class="rounded-md border border-line px-4 py-2 text-sm font-medium text-ink-muted hover:text-ink">
                                {{ __('admin.settings.cancel_button') }}
                            </button>
                        @endif
                    </div>
                </form>
            </div>
        @endif

        @if ($activeSection === 'branding')
            {{-- Company / Branding: the issuer block on the buyer's payment
            receipt (App\Services\CompanyBranding). --}}
            <form wire:submit="saveBranding" class="max-w-2xl space-y-8">
                <div class="space-y-5 rounded-lg border border-line bg-surface p-6 shadow-sm">
                    <div>
                        <h2 class="text-base font-semibold text-ink">{{ __('admin.settings.branding_section') }}</h2>
                        <p class="mt-1 text-xs text-ink-muted">{{ __('admin.settings.branding_help') }}</p>
                    </div>

                    <div>
                        <span class="block text-sm font-medium text-ink">{{ __('admin.settings.branding_logo_label') }}</span>

                        <div class="mt-2 flex flex-wrap items-center gap-4">
                            <div class="flex h-20 w-48 items-center justify-center rounded-md border border-dashed border-line bg-surface-muted p-2">
                                @if ($company_logo && ! $errors->has('company_logo'))
                                    <img src="{{ $company_logo->temporaryUrl() }}" alt="{{ __('admin.settings.branding_logo_new') }}" class="max-h-full max-w-full object-contain">
                                @elseif ($logoUrl)
                                    <img src="{{ $logoUrl }}" alt="{{ __('admin.settings.branding_logo_current') }}" class="max-h-full max-w-full object-contain">
                                @else
                                    <span class="text-xs text-ink-muted">{{ __('admin.settings.branding_logo_none') }}</span>
                                @endif
                            </div>

                            <div class="flex items-center gap-3">
                                <label for="company_logo" class="cursor-pointer rounded-md border border-line bg-surface px-3 py-1.5 text-sm font-medium text-ink shadow-sm transition hover:bg-surface-muted">
                                    {{ $logoUrl ? __('admin.settings.branding_logo_replace') : __('admin.settings.branding_logo_choose') }}
                                </label>
                                <input id="company_logo" type="file" wire:model="company_logo" accept="image/png,image/jpeg,image/webp" class="sr-only">

                                @if ($logoUrl)
                                    <button
                                        type="button"
                                        wire:click="removeLogo"
                                        wire:confirm="{{ __('admin.settings.branding_logo_remove_confirm') }}"
                                        class="text-sm font-medium text-red-600 hover:text-red-700"
                                    >
                                        {{ __('admin.settings.branding_logo_remove') }}
                                    </button>
                                @endif
                            </div>
                        </div>

                        @if ($company_logo && ! $errors->has('company_logo'))
                            <p class="mt-1.5 text-xs font-medium text-brand-700">{{ __('admin.settings.branding_logo_new') }}</p>
                        @endif
                        @error('company_logo')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        <p class="mt-1.5 text-xs text-ink-muted">{{ __('admin.settings.branding_logo_help') }}</p>
                    </div>

                    <div>
                        <label for="company_name" class="block text-sm font-medium text-ink">
                            {{ __('admin.settings.branding_name_label') }} <x-required-mark />
                        </label>
                        <input id="company_name" type="text" wire:model="company_name" placeholder="{{ __('admin.settings.branding_name_placeholder') }}" class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
                        @error('company_name')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="company_address" class="block text-sm font-medium text-ink">
                            {{ __('admin.settings.branding_address_label') }}
                        </label>
                        <textarea id="company_address" rows="3" wire:model="company_address" placeholder="{{ __('admin.settings.branding_address_placeholder') }}" class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500"></textarea>
                        @error('company_address')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="company_registration_number" class="block text-sm font-medium text-ink">
                            {{ __('admin.settings.branding_registration_label') }}
                        </label>
                        <input id="company_registration_number" type="text" wire:model="company_registration_number" placeholder="{{ __('admin.settings.branding_registration_placeholder') }}" class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
                        @error('company_registration_number')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        <p class="mt-1.5 text-xs text-ink-muted">{{ __('admin.settings.branding_registration_help') }}</p>
                    </div>

                    <div>
                        <label for="company_contact_email" class="block text-sm font-medium text-ink">
                            {{ __('admin.settings.branding_contact_email_label') }}
                        </label>
                        <input id="company_contact_email" type="email" wire:model="company_contact_email" placeholder="{{ __('admin.settings.branding_contact_email_placeholder') }}" class="mt-1.5 block w-full rounded-md border border-line bg-surface px-3 py-2 text-sm text-ink shadow-sm focus:border-brand-500 focus:outline-none focus:ring-1 focus:ring-brand-500">
                        @error('company_contact_email')
                            <p class="mt-1.5 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        <p class="mt-1.5 text-xs text-ink-muted">{{ __('admin.settings.branding_contact_email_help') }}</p>
                    </div>
                </div>

                <div class="flex items-center gap-4">
                    <button
                        type="submit"
                        class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-50"
                        wire:loading.attr="disabled"
                        wire:target="saveBranding,company_logo"
                    >
                        {{ __('admin.settings.save_button') }}
                    </button>
                </div>
            </form>
        @endif
    </div>
</div>
