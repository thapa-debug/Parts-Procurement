{{--
    Admin Settings (heiwa-design-system.md): page header per §3.2, a left
    section nav styled like the shell's nav (§3.1 -- selected = #f1f4f9,
    ink, 600), and one section at a time ($activeSection, kept in the URL as
    ?section=). Every section is an <x-ui.card> with the same 16/650 heading
    + muted subline; fields are <x-ui.field>/<x-ui.textarea>, actions are
    <x-ui.button> (primary = save/add, secondary = cancel/edit, danger =
    delete/deactivate). Forms are novalidate: the server-side rules in
    App\Livewire\Admin\Settings are the only validation, shown under each
    field.
--}}
@php
    $sectionHeading = 'text-base font-[650] text-ink';
    $sectionHelp = 'mt-1 text-[13px] text-ink-muted';
    $tableWrap = 'overflow-x-auto rounded-field border border-line';
    $tableHead = 'bg-[#fafbfc] text-left text-xs font-semibold text-ink-muted';
    $searchInput = 'h-[38px] w-full rounded-full border border-line-input bg-surface pl-9 pr-4 text-sm text-ink outline-none placeholder:text-ink-faint focus:border-2 focus:border-brand focus:shadow-[0_0_0_3px_rgba(41,84,166,0.14)]';
    // §2.1 "Paid" green for Active; the neutral "Free" grey for Inactive.
    $pillActive = 'inline-flex items-center gap-1.5 rounded-full bg-[#e2f4e8] py-[3px] pl-2 pr-2.5 text-xs font-semibold text-[#17603a]';
    $pillInactive = 'inline-flex items-center gap-1.5 rounded-full bg-[#f1f3f6] py-[3px] pl-2 pr-2.5 text-xs font-semibold text-ink-muted';
@endphp

<div>
    <header>
        <h1 class="text-2xl font-[650] tracking-[-0.02em] text-ink">{{ __('admin.settings.heading') }}</h1>
        <p class="mt-1 max-w-3xl text-sm text-ink-muted">{{ __('admin.settings.subheading') }}</p>
    </header>

    <div class="mt-6 flex flex-col gap-8 lg:flex-row">
        <nav class="shrink-0 lg:sticky lg:top-6 lg:h-fit lg:w-56" aria-label="{{ __('admin.settings.heading') }}">
            <ul class="space-y-1">
                @foreach (\App\Livewire\Admin\Settings::sections() as $key => $label)
                    <li>
                        <button
                            type="button"
                            wire:click="showSection('{{ $key }}')"
                            @if ($activeSection === $key) aria-current="page" @endif
                            @class([
                                'block w-full rounded-field px-3 py-2 text-left text-sm transition duration-150',
                                'bg-[#f1f4f9] font-semibold text-ink' => $activeSection === $key,
                                'font-medium text-ink-muted hover:bg-canvas hover:text-ink' => $activeSection !== $key,
                            ])
                        >
                            {{ $label }}
                        </button>
                    </li>
                @endforeach
            </ul>
        </nav>

        <div class="min-w-0 flex-1">
            {{-- ===== General: margin + sender email ===== --}}
            @if ($activeSection === 'general')
                <form wire:submit="save" novalidate class="max-w-2xl space-y-5">
                    <x-ui.card>
                        <h2 class="{{ $sectionHeading }}">{{ __('admin.settings.margin_section') }}</h2>
                        <p class="{{ $sectionHelp }}">{{ __('admin.settings.margin_help') }}</p>

                        <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-ui.field
                                :label="__('admin.settings.margin_rate_label')"
                                name="margin_rate"
                                type="number"
                                min="0"
                                required
                                wire:model="margin_rate"
                                :placeholder="__('admin.settings.margin_rate_placeholder')"
                            />
                            <x-ui.field
                                :label="__('admin.settings.margin_min_fee_label')"
                                name="margin_min_fee"
                                type="number"
                                min="0"
                                required
                                wire:model="margin_min_fee"
                                :placeholder="__('admin.settings.margin_min_fee_placeholder')"
                            />
                        </div>
                    </x-ui.card>

                    <x-ui.card>
                        <h2 class="{{ $sectionHeading }}">{{ __('admin.settings.sender_section') }}</h2>

                        <div class="mt-5 max-w-sm">
                            <x-ui.field
                                :label="__('admin.settings.admin_sender_email_label')"
                                name="admin_sender_email"
                                type="email"
                                required
                                wire:model="admin_sender_email"
                                :placeholder="__('admin.settings.admin_sender_email_placeholder')"
                                :help="__('admin.settings.admin_sender_email_help')"
                            />
                        </div>
                    </x-ui.card>

                    <div>
                        <x-ui.button type="submit" busy-target="save" :busy-label="__('admin.settings.saving')">
                            {{ __('admin.settings.save_button') }}
                        </x-ui.button>
                    </div>
                </form>
            @endif

            {{-- ===== Countries ===== --}}
            @if ($activeSection === 'countries')
                <x-ui.card class="max-w-2xl">
                    <h2 class="{{ $sectionHeading }}">{{ __('admin.settings.countries_section') }}</h2>
                    <p class="{{ $sectionHelp }}">{{ __('admin.settings.countries_help') }}</p>

                    <div class="mt-5 flex items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <x-ui.field
                                :label="__('admin.settings.country_name_label')"
                                name="new_country_name"
                                required
                                wire:model="new_country_name"
                                wire:keydown.enter.prevent="addCountry"
                                :placeholder="__('admin.settings.country_name_placeholder')"
                            />
                        </div>
                        <div class="pt-[28px]">
                            <x-ui.button wire:click="addCountry" busy-target="addCountry" :busy-label="__('admin.settings.saving')">
                                {{ __('admin.settings.add_country_button') }}
                            </x-ui.button>
                        </div>
                    </div>

                    <div class="relative mt-5 max-w-sm">
                        <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-faint" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.452 4.391l3.328 3.329a.75.75 0 1 1-1.06 1.06l-3.329-3.328A7 7 0 0 1 2 9Z" clip-rule="evenodd" /></svg>
                        <input
                            type="search"
                            wire:model.live.debounce.300ms="countrySearch"
                            placeholder="{{ __('admin.settings.country_search_placeholder') }}"
                            aria-label="{{ __('admin.settings.country_search_placeholder') }}"
                            class="{{ $searchInput }}"
                        >
                    </div>

                    <div class="mt-4 max-h-80 overflow-y-auto {{ $tableWrap }}">
                        <table class="min-w-full text-sm">
                            <thead class="sticky top-0 z-10 {{ $tableHead }}">
                                <tr class="border-b border-line">
                                    <th class="px-4 py-2.5">{{ __('admin.settings.country_table.name') }}</th>
                                    <th class="px-4 py-2.5">{{ __('admin.settings.country_table.status') }}</th>
                                    <th class="px-4 py-2.5 text-right">{{ __('admin.settings.country_table.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($countries as $country)
                                    <tr wire:key="country-{{ $country->id }}" @class(['border-b border-line-soft last:border-b-0', 'opacity-60' => ! $country->is_active && $editingCountryId !== $country->id])>
                                        @if ($editingCountryId === $country->id)
                                            <td class="px-4 py-2" colspan="2">
                                                <x-ui.field
                                                    :label="__('admin.settings.country_table.name')"
                                                    label-hidden
                                                    size="sm"
                                                    name="editing_country_name"
                                                    wire:model="editing_country_name"
                                                    wire:keydown.enter.prevent="saveCountry"
                                                />
                                            </td>
                                            <td class="whitespace-nowrap px-4 py-2 text-right align-top">
                                                <x-ui.button size="sm" wire:click="saveCountry">{{ __('admin.settings.save_country_button') }}</x-ui.button>
                                                <x-ui.button size="sm" variant="secondary" wire:click="cancelEditingCountry" class="ml-1.5">{{ __('admin.settings.cancel_button') }}</x-ui.button>
                                            </td>
                                        @else
                                            <td class="px-4 py-2.5 font-medium text-ink">{{ $country->name }}</td>
                                            <td class="px-4 py-2.5">
                                                @if ($country->is_active)
                                                    <span class="{{ $pillActive }}"><span class="size-1.5 rounded-full bg-success" aria-hidden="true"></span>{{ __('admin.settings.country_status.active') }}</span>
                                                @else
                                                    <span class="{{ $pillInactive }}"><span class="size-1.5 rounded-full bg-[#8b95a3]" aria-hidden="true"></span>{{ __('admin.settings.country_status.inactive') }}</span>
                                                @endif
                                            </td>
                                            <td class="whitespace-nowrap px-4 py-2 text-right">
                                                <x-ui.button size="sm" variant="secondary" wire:click="startEditingCountry({{ $country->id }})">{{ __('admin.settings.edit_country_button') }}</x-ui.button>
                                                <x-ui.button size="sm" :variant="$country->is_active ? 'danger' : 'secondary'" wire:click="toggleCountryActive({{ $country->id }})" class="ml-1.5">
                                                    {{ $country->is_active ? __('admin.settings.deactivate_country_button') : __('admin.settings.activate_country_button') }}
                                                </x-ui.button>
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
                </x-ui.card>
            @endif

            {{-- ===== Makers ===== --}}
            @if ($activeSection === 'makers')
                <x-ui.card class="max-w-2xl">
                    <h2 class="{{ $sectionHeading }}">{{ __('admin.settings.makers_section') }}</h2>
                    <p class="{{ $sectionHelp }}">{{ __('admin.settings.makers_help') }}</p>

                    <div class="mt-5 flex items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <x-ui.field
                                :label="__('admin.settings.maker_name_label')"
                                name="new_maker_name"
                                required
                                wire:model="new_maker_name"
                                wire:keydown.enter.prevent="addMaker"
                                :placeholder="__('admin.settings.maker_name_placeholder')"
                            />
                        </div>
                        <div class="pt-[28px]">
                            <x-ui.button wire:click="addMaker" busy-target="addMaker" :busy-label="__('admin.settings.saving')">
                                {{ __('admin.settings.add_maker_button') }}
                            </x-ui.button>
                        </div>
                    </div>

                    <div class="relative mt-5 max-w-sm">
                        <svg class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-faint" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.452 4.391l3.328 3.329a.75.75 0 1 1-1.06 1.06l-3.329-3.328A7 7 0 0 1 2 9Z" clip-rule="evenodd" /></svg>
                        <input
                            type="search"
                            wire:model.live.debounce.300ms="makerSearch"
                            placeholder="{{ __('admin.settings.maker_search_placeholder') }}"
                            aria-label="{{ __('admin.settings.maker_search_placeholder') }}"
                            class="{{ $searchInput }}"
                        >
                    </div>

                    <div class="mt-4 max-h-80 overflow-y-auto {{ $tableWrap }}">
                        <table class="min-w-full text-sm">
                            <thead class="sticky top-0 z-10 {{ $tableHead }}">
                                <tr class="border-b border-line">
                                    <th class="px-4 py-2.5">{{ __('admin.settings.maker_table.name') }}</th>
                                    <th class="px-4 py-2.5">{{ __('admin.settings.maker_table.status') }}</th>
                                    <th class="px-4 py-2.5 text-right">{{ __('admin.settings.maker_table.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($makers as $maker)
                                    <tr wire:key="maker-{{ $maker->id }}" @class(['border-b border-line-soft last:border-b-0', 'opacity-60' => ! $maker->is_active && $editingMakerId !== $maker->id])>
                                        @if ($editingMakerId === $maker->id)
                                            <td class="px-4 py-2" colspan="2">
                                                <x-ui.field
                                                    :label="__('admin.settings.maker_table.name')"
                                                    label-hidden
                                                    size="sm"
                                                    name="editing_maker_name"
                                                    wire:model="editing_maker_name"
                                                    wire:keydown.enter.prevent="saveMaker"
                                                />
                                            </td>
                                            <td class="whitespace-nowrap px-4 py-2 text-right align-top">
                                                <x-ui.button size="sm" wire:click="saveMaker">{{ __('admin.settings.save_maker_button') }}</x-ui.button>
                                                <x-ui.button size="sm" variant="secondary" wire:click="cancelEditingMaker" class="ml-1.5">{{ __('admin.settings.cancel_button') }}</x-ui.button>
                                            </td>
                                        @else
                                            <td class="px-4 py-2.5 font-medium text-ink">{{ $maker->name }}</td>
                                            <td class="px-4 py-2.5">
                                                @if ($maker->is_active)
                                                    <span class="{{ $pillActive }}"><span class="size-1.5 rounded-full bg-success" aria-hidden="true"></span>{{ __('admin.settings.maker_status.active') }}</span>
                                                @else
                                                    <span class="{{ $pillInactive }}"><span class="size-1.5 rounded-full bg-[#8b95a3]" aria-hidden="true"></span>{{ __('admin.settings.maker_status.inactive') }}</span>
                                                @endif
                                            </td>
                                            <td class="whitespace-nowrap px-4 py-2 text-right">
                                                <x-ui.button size="sm" variant="secondary" wire:click="startEditingMaker({{ $maker->id }})">{{ __('admin.settings.edit_maker_button') }}</x-ui.button>
                                                <x-ui.button size="sm" :variant="$maker->is_active ? 'danger' : 'secondary'" wire:click="toggleMakerActive({{ $maker->id }})" class="ml-1.5">
                                                    {{ $maker->is_active ? __('admin.settings.deactivate_maker_button') : __('admin.settings.activate_maker_button') }}
                                                </x-ui.button>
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
                </x-ui.card>
            @endif

            {{-- ===== Shipping: weight brackets ===== --}}
            @if ($activeSection === 'shipping_brackets')
                <x-ui.card class="max-w-2xl">
                    <h2 class="{{ $sectionHeading }}">{{ __('admin.settings.shipping_brackets_section') }}</h2>
                    <p class="{{ $sectionHelp }}">{{ __('admin.settings.shipping_brackets_help') }}</p>

                    <div class="mt-5 flex flex-wrap items-start gap-3">
                        <div class="w-44">
                            <x-ui.field
                                :label="__('admin.settings.bracket_upper_kg_label')"
                                name="new_bracket_upper_kg"
                                type="number"
                                step="0.01"
                                min="0.01"
                                wire:model="new_bracket_upper_kg"
                                :placeholder="__('admin.settings.bracket_upper_kg_placeholder')"
                                :help="__('admin.settings.bracket_upper_kg_help')"
                            />
                        </div>
                        <div class="w-48">
                            <x-ui.field
                                :label="__('admin.settings.bracket_fee_label')"
                                name="new_bracket_fee"
                                type="number"
                                min="0"
                                required
                                wire:model="new_bracket_fee"
                                :placeholder="__('admin.settings.bracket_fee_placeholder')"
                            />
                        </div>
                        <div class="pt-[28px]">
                            <x-ui.button wire:click="addBracket" busy-target="addBracket" :busy-label="__('admin.settings.saving')">
                                {{ __('admin.settings.add_bracket_button') }}
                            </x-ui.button>
                        </div>
                    </div>

                    <div class="mt-5 {{ $tableWrap }}">
                        <table class="min-w-full text-sm tabular-nums">
                            <thead class="{{ $tableHead }}">
                                <tr class="border-b border-line">
                                    <th class="px-4 py-2.5">{{ __('admin.settings.bracket_table.range') }}</th>
                                    <th class="px-4 py-2.5">{{ __('admin.settings.bracket_table.fee') }}</th>
                                    <th class="px-4 py-2.5 text-right">{{ __('admin.settings.bracket_table.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php $previousUpperKg = 0; @endphp
                                @forelse ($brackets as $bracket)
                                    <tr wire:key="bracket-{{ $bracket->id }}" class="border-b border-line-soft last:border-b-0">
                                        @if ($editingBracketId === $bracket->id)
                                            <td class="px-4 py-2" colspan="2">
                                                <div class="flex flex-wrap items-start gap-3">
                                                    <div class="w-32">
                                                        <x-ui.field
                                                            :label="__('admin.settings.bracket_upper_kg_label')"
                                                            label-hidden
                                                            size="sm"
                                                            name="editing_bracket_upper_kg"
                                                            type="number"
                                                            step="0.01"
                                                            min="0.01"
                                                            wire:model="editing_bracket_upper_kg"
                                                            :placeholder="__('admin.settings.bracket_upper_kg_placeholder')"
                                                        />
                                                    </div>
                                                    <div class="w-44">
                                                        <x-ui.field
                                                            :label="__('admin.settings.bracket_fee_label')"
                                                            label-hidden
                                                            size="sm"
                                                            name="editing_bracket_fee"
                                                            type="number"
                                                            min="0"
                                                            wire:model="editing_bracket_fee"
                                                        />
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="whitespace-nowrap px-4 py-2 text-right align-top">
                                                <x-ui.button size="sm" wire:click="saveBracket">{{ __('admin.settings.save_bracket_button') }}</x-ui.button>
                                                <x-ui.button size="sm" variant="secondary" wire:click="cancelEditingBracket" class="ml-1.5">{{ __('admin.settings.cancel_button') }}</x-ui.button>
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
                                            <td class="whitespace-nowrap px-4 py-2 text-right">
                                                <x-ui.button size="sm" variant="secondary" wire:click="startEditingBracket({{ $bracket->id }})">{{ __('admin.settings.edit_bracket_button') }}</x-ui.button>
                                                <x-ui.button
                                                    size="sm"
                                                    variant="danger"
                                                    wire:click="deleteBracket({{ $bracket->id }})"
                                                    wire:confirm="{{ __('admin.settings.delete_bracket_confirm') }}"
                                                    class="ml-1.5"
                                                >
                                                    {{ __('admin.settings.delete_bracket_button') }}
                                                </x-ui.button>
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
                </x-ui.card>
            @endif

            {{-- ===== Receiving addresses ===== --}}
            @if ($activeSection === 'company_addresses')
                <div class="max-w-2xl space-y-5">
                    <x-ui.card>
                        <h2 class="{{ $sectionHeading }}">{{ __('admin.settings.company_addresses_section') }}</h2>
                        <p class="{{ $sectionHelp }}">{{ __('admin.settings.company_addresses_help') }}</p>

                        <ul class="mt-5 rounded-field border border-line">
                            @forelse ($companyAddresses as $address)
                                <li wire:key="company-address-{{ $address->id }}" @class(['flex flex-wrap items-start justify-between gap-3 border-b border-line-soft px-4 py-3 text-sm last:border-b-0', 'bg-brand-tint' => $editingCompanyAddressId === $address->id])>
                                    <div class="min-w-0">
                                        <p class="font-semibold text-ink">{{ $address->label }}</p>
                                        <p class="mt-0.5 text-ink-muted">
                                            〒{{ $address->postal_code }} {{ $address->prefecture }} {{ $address->city }} {{ $address->address_line1 }}@if ($address->address_line2) {{ $address->address_line2 }}@endif
                                        </p>
                                        <p class="text-ink-muted">
                                            @if ($address->recipient_name){{ $address->recipient_name }} · @endif{{ $address->phone }}
                                        </p>
                                    </div>
                                    <div class="shrink-0 whitespace-nowrap">
                                        <x-ui.button size="sm" variant="secondary" wire:click="startEditingCompanyAddress({{ $address->id }})">
                                            {{ __('admin.settings.edit_company_address_button') }}
                                        </x-ui.button>
                                        <x-ui.button
                                            size="sm"
                                            variant="danger"
                                            wire:click="deleteCompanyAddress({{ $address->id }})"
                                            wire:confirm="{{ __('admin.settings.delete_company_address_confirm', ['label' => $address->label]) }}"
                                            class="ml-1.5"
                                        >
                                            {{ __('admin.settings.delete_company_address_button') }}
                                        </x-ui.button>
                                    </div>
                                </li>
                            @empty
                                <li class="px-4 py-6 text-center text-sm text-ink-muted">{{ __('admin.settings.company_address_empty') }}</li>
                            @endforelse
                        </ul>
                    </x-ui.card>

                    <x-ui.card>
                        <form wire:submit="saveCompanyAddress" novalidate>
                            <h2 class="{{ $sectionHeading }}">
                                {{ $editingCompanyAddressId ? __('admin.settings.company_address_edit_heading') : __('admin.settings.company_address_add_heading') }}
                            </h2>
                            <p class="{{ $sectionHelp }}">{{ __('admin.settings.company_address_japanese_hint') }}</p>

                            <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div class="sm:col-span-2">
                                    <x-ui.field
                                        :label="__('admin.settings.company_address_label_label')"
                                        name="company_address_label"
                                        required
                                        wire:model="company_address_label"
                                        :placeholder="__('admin.settings.company_address_label_placeholder')"
                                        :help="__('admin.settings.company_address_label_help')"
                                    />
                                </div>
                                <x-ui.field
                                    :label="__('admin.settings.company_address_recipient_name_label')"
                                    name="company_address_recipient_name"
                                    wire:model="company_address_recipient_name"
                                    :placeholder="__('admin.settings.company_address_recipient_name_placeholder')"
                                />
                                <x-ui.field
                                    :label="__('admin.settings.company_address_phone_label')"
                                    name="company_address_phone"
                                    type="tel"
                                    required
                                    wire:model="company_address_phone"
                                    :placeholder="__('admin.settings.company_address_phone_placeholder')"
                                />
                                <x-ui.field
                                    :label="__('admin.settings.company_address_postal_code_label')"
                                    name="company_address_postal_code"
                                    required
                                    wire:model="company_address_postal_code"
                                    :placeholder="__('admin.settings.company_address_postal_code_placeholder')"
                                />
                                <x-ui.field
                                    :label="__('admin.settings.company_address_prefecture_label')"
                                    name="company_address_prefecture"
                                    required
                                    wire:model="company_address_prefecture"
                                    :placeholder="__('admin.settings.company_address_prefecture_placeholder')"
                                />
                                <div class="sm:col-span-2">
                                    <x-ui.field
                                        :label="__('admin.settings.company_address_city_label')"
                                        name="company_address_city"
                                        required
                                        wire:model="company_address_city"
                                        :placeholder="__('admin.settings.company_address_city_placeholder')"
                                    />
                                </div>
                                <div class="sm:col-span-2">
                                    <x-ui.field
                                        :label="__('admin.settings.company_address_line1_label')"
                                        name="company_address_line1"
                                        required
                                        wire:model="company_address_line1"
                                        :placeholder="__('admin.settings.company_address_line1_placeholder')"
                                    />
                                </div>
                                <div class="sm:col-span-2">
                                    <x-ui.field
                                        :label="__('admin.settings.company_address_line2_label')"
                                        name="company_address_line2"
                                        wire:model="company_address_line2"
                                        :placeholder="__('admin.settings.company_address_line2_placeholder')"
                                    />
                                </div>
                            </div>

                            <div class="mt-6 flex items-center gap-3">
                                <x-ui.button type="submit" busy-target="saveCompanyAddress" :busy-label="__('admin.settings.saving')">
                                    {{ $editingCompanyAddressId ? __('admin.settings.save_company_address_button') : __('admin.settings.add_company_address_button') }}
                                </x-ui.button>
                                @if ($editingCompanyAddressId)
                                    <x-ui.button variant="secondary" wire:click="cancelEditingCompanyAddress">
                                        {{ __('admin.settings.cancel_button') }}
                                    </x-ui.button>
                                @endif
                            </div>
                        </form>
                    </x-ui.card>
                </div>
            @endif

            {{-- ===== Company / Branding: the issuer block on the buyer's
            payment receipt (App\Services\CompanyBranding) ===== --}}
            @if ($activeSection === 'branding')
                <form wire:submit="saveBranding" novalidate class="max-w-2xl space-y-5">
                    <x-ui.card>
                        <h2 class="{{ $sectionHeading }}">{{ __('admin.settings.branding_section') }}</h2>
                        <p class="{{ $sectionHelp }}">{{ __('admin.settings.branding_help') }}</p>

                        <div class="mt-5">
                            <span class="text-[13px] font-semibold text-ink">{{ __('admin.settings.branding_logo_label') }}</span>

                            <div class="mt-1.5 flex flex-wrap items-center gap-4" x-data>
                                <div class="flex h-20 w-48 items-center justify-center rounded-field border border-dashed border-line-input bg-canvas p-2">
                                    @if ($company_logo && ! $errors->has('company_logo'))
                                        <img src="{{ $company_logo->temporaryUrl() }}" alt="{{ __('admin.settings.branding_logo_new') }}" class="max-h-full max-w-full object-contain">
                                    @elseif ($logoUrl)
                                        <img src="{{ $logoUrl }}" alt="{{ __('admin.settings.branding_logo_current') }}" class="max-h-full max-w-full object-contain">
                                    @else
                                        <span class="text-xs text-ink-faint">{{ __('admin.settings.branding_logo_none') }}</span>
                                    @endif
                                </div>

                                <div class="flex items-center gap-2">
                                    {{-- The visible control is a real button; it opens the
                                    hidden file input, whose wire:model upload is checked
                                    at pick time (Settings::updatedCompanyLogo()). --}}
                                    <input id="company_logo" x-ref="logoInput" type="file" wire:model="company_logo" accept="image/png,image/jpeg,image/webp" class="sr-only" tabindex="-1">
                                    <x-ui.button
                                        variant="secondary"
                                        size="sm"
                                        x-on:click="$refs.logoInput.click()"
                                        aria-controls="company_logo"
                                        busy-target="company_logo"
                                        :busy-label="__('admin.settings.branding_logo_uploading')"
                                    >
                                        {{ $logoUrl ? __('admin.settings.branding_logo_replace') : __('admin.settings.branding_logo_choose') }}
                                    </x-ui.button>

                                    @if ($logoUrl)
                                        <x-ui.button
                                            variant="danger"
                                            size="sm"
                                            wire:click="removeLogo"
                                            wire:confirm="{{ __('admin.settings.branding_logo_remove_confirm') }}"
                                        >
                                            {{ __('admin.settings.branding_logo_remove') }}
                                        </x-ui.button>
                                    @endif
                                </div>
                            </div>

                            @if ($company_logo && ! $errors->has('company_logo'))
                                <p class="mt-1.5 text-xs font-medium text-brand">{{ __('admin.settings.branding_logo_new') }}</p>
                            @endif
                            @error('company_logo')
                                <p class="mt-1.5 text-[13px] text-danger">{{ $message }}</p>
                            @enderror
                            <p class="mt-1.5 text-xs text-ink-muted">{{ __('admin.settings.branding_logo_help') }}</p>
                        </div>

                        <div class="mt-5 space-y-4">
                            <x-ui.field
                                :label="__('admin.settings.branding_name_label')"
                                name="company_name"
                                required
                                wire:model="company_name"
                                :placeholder="__('admin.settings.branding_name_placeholder')"
                            />
                            <x-ui.textarea
                                :label="__('admin.settings.branding_address_label')"
                                name="company_address"
                                rows="3"
                                wire:model="company_address"
                                :placeholder="__('admin.settings.branding_address_placeholder')"
                            />
                            <x-ui.field
                                :label="__('admin.settings.branding_registration_label')"
                                name="company_registration_number"
                                wire:model="company_registration_number"
                                :placeholder="__('admin.settings.branding_registration_placeholder')"
                                :help="__('admin.settings.branding_registration_help')"
                            />
                            <x-ui.field
                                :label="__('admin.settings.branding_contact_email_label')"
                                name="company_contact_email"
                                type="email"
                                wire:model="company_contact_email"
                                :placeholder="__('admin.settings.branding_contact_email_placeholder')"
                                :help="__('admin.settings.branding_contact_email_help')"
                            />
                        </div>
                    </x-ui.card>

                    <div>
                        <x-ui.button type="submit" busy-target="saveBranding" :busy-label="__('admin.settings.saving')" wire:loading.attr="disabled" wire:target="saveBranding,company_logo">
                            {{ __('admin.settings.save_button') }}
                        </x-ui.button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</div>
