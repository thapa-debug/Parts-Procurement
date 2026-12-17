<div class="max-w-[56rem]">
    @php
        // Same look as <x-ui.field>'s input (heiwa-design-system.md §3.4), for
        // the two controls it doesn't render: the maker <select> and the
        // notes <textarea>.
        $controlClass = fn (string $name) => 'w-full rounded-field border bg-surface px-3.5 text-base font-normal text-ink outline-none '
            .'focus:border-2 focus:border-brand focus:shadow-[0_0_0_3px_rgba(41,84,166,0.14)] '
            .($errors->has($name) ? 'border-danger' : 'border-line-input');
    @endphp

    {{-- Header (§3.2) --}}
    <a href="{{ route('buyer.requests.index') }}" class="text-sm text-ink-muted hover:text-ink">&larr; {{ __('buyer.request_form.back_link') }}</a>
    <h1 class="mt-3 text-2xl font-[650] tracking-[-0.02em] text-ink">{{ __('buyer.request_form.heading') }}</h1>
    <p class="mt-1 text-sm text-ink-muted">{{ __('buyer.request_form.subheading') }}</p>

    @if ($submittedCode)
        <div class="mt-6 flex items-start gap-3 rounded-card border border-success/30 bg-[#e2f4e8] p-4" role="status">
            <svg class="mt-0.5 size-5 shrink-0 text-success" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd" />
            </svg>
            <div>
                <p class="text-sm font-semibold text-[#17603a]">{{ __('buyer.request_form.submitted_heading') }}</p>
                <p class="mt-0.5 text-sm text-ink-muted">{{ __('buyer.request_form.submitted', ['code' => $submittedCode]) }}</p>
            </div>
        </div>
    @endif

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,560px)_300px]">
        @if ($blockedReason)
            <div class="flex items-start gap-3 rounded-card border border-[#f3d48b] bg-[#fff3d6] p-5">
                <svg class="mt-0.5 size-5 shrink-0 text-[#8a4b00]" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 5a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0v-3.5A.75.75 0 0 1 10 5Zm0 9a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd" />
                </svg>
                <div>
                    <h2 class="text-sm font-semibold text-[#8a4b00]">
                        {{ __('buyer.request_form.blocked.'.$blockedReason.'_heading') }}
                    </h2>
                    <p class="mt-1 text-sm text-[#8a4b00]">
                        {{ __('buyer.request_form.blocked.'.$blockedReason.'_body') }}
                    </p>
                </div>
            </div>
        @else
            {{-- novalidate: SubmitPartRequestRequest's rules are the only
            validation, so every error shows in the same styled place
            instead of a native browser tooltip. --}}
            <form wire:submit="submit" novalidate class="space-y-6">
                {{-- 1. Vehicle --}}
                <x-ui.card>
                    <x-buyer.step-heading number="1">{{ __('buyer.request_form.section_vehicle') }}</x-buyer.step-heading>

                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5">
                            <label for="maker_id" class="text-[13px] font-semibold text-ink">
                                {{ __('buyer.request_form.maker_label') }} <x-required-mark />
                            </label>
                            <select
                                id="maker_id"
                                wire:model="maker_id"
                                @error('maker_id') aria-invalid="true" aria-describedby="maker_id-error" @enderror
                                class="{{ $controlClass('maker_id') }} h-[46px]"
                            >
                                <option value="">{{ __('buyer.request_form.maker_placeholder_option') }}</option>
                                @foreach ($activeMakers as $makerOption)
                                    <option value="{{ $makerOption->id }}">{{ $makerOption->name }}</option>
                                @endforeach
                            </select>
                            @error('maker_id')
                                <p id="maker_id-error" class="text-[13px] text-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <x-ui.field
                            name="car_model"
                            :label="__('buyer.request_form.car_model_label')"
                            required
                            wire:model="car_model"
                            :placeholder="__('buyer.request_form.car_model_placeholder')"
                        />

                        <div class="sm:col-span-2">
                            <x-ui.field
                                name="vin"
                                :label="__('buyer.request_form.vin_label')"
                                required
                                :help="__('buyer.request_form.vin_help')"
                                wire:model="vin"
                                :placeholder="__('buyer.request_form.vin_placeholder')"
                                class="font-mono"
                            />
                        </div>
                    </div>
                </x-ui.card>

                {{-- 2. Part --}}
                <x-ui.card>
                    <x-buyer.step-heading number="2">{{ __('buyer.request_form.section_part') }}</x-buyer.step-heading>

                    <div class="mt-5 space-y-4">
                        <x-ui.field
                            name="part_name"
                            :label="__('buyer.request_form.part_name_label')"
                            required
                            wire:model="part_name"
                            :placeholder="__('buyer.request_form.part_name_placeholder')"
                        />

                        <x-ui.field
                            name="oem_part_number"
                            :label="__('buyer.request_form.oem_part_number_label')"
                            wire:model="oem_part_number"
                            :placeholder="__('buyer.request_form.oem_part_number_placeholder')"
                            class="font-mono"
                        />

                        <x-ui.field
                            name="reference_url"
                            type="url"
                            :label="__('buyer.request_form.reference_url_label')"
                            :help="__('buyer.request_form.reference_url_help')"
                            wire:model="reference_url"
                            :placeholder="__('buyer.request_form.reference_url_placeholder')"
                            class="font-mono"
                        />

                        <div class="flex flex-col gap-1.5">
                            <label for="memo" class="text-[13px] font-semibold text-ink">{{ __('buyer.request_form.memo_label') }}</label>
                            <textarea
                                id="memo"
                                rows="3"
                                wire:model="memo"
                                placeholder="{{ __('buyer.request_form.memo_placeholder') }}"
                                @error('memo') aria-invalid="true" aria-describedby="memo-error" @enderror
                                class="{{ $controlClass('memo') }} py-2.5"
                            ></textarea>
                            @error('memo')
                                <p id="memo-error" class="text-[13px] text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </x-ui.card>

                <div class="flex justify-end">
                    <x-ui.button type="submit" busy-target="submit">{{ __('buyer.request_form.submit') }}</x-ui.button>
                </div>
            </form>
        @endif

        {{-- Sidebar: what happens after submitting. --}}
        <aside class="space-y-4">
            <x-ui.card>
                <h2 class="text-[15px] font-semibold text-ink">{{ __('buyer.request_form.next_heading') }}</h2>
                <ol class="mt-4 space-y-4">
                    @foreach (__('buyer.request_form.next_steps') as $step)
                        <li class="flex gap-3">
                            <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-brand-tint text-xs font-bold text-brand-deep" aria-hidden="true">{{ $loop->iteration }}</span>
                            <div>
                                <p class="text-sm font-semibold text-ink">{{ $step['title'] }}</p>
                                <p class="mt-0.5 text-[13px] text-ink-muted">{{ $step['body'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </x-ui.card>

            <div class="rounded-card border border-brand/20 bg-brand-tint p-4">
                <p class="text-sm text-brand-deep">{{ __('buyer.request_form.no_payment_note') }}</p>
            </div>
        </aside>
    </div>
</div>
