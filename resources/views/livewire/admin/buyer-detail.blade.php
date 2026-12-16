<x-admin.profile-edit-form
    :title="$buyerProfile->company_name"
    :back-route="route('admin.buyers.index')"
    :back-label="__('admin.buyer_master.back_link')"
    :account-fields="$accountFields"
    :fields="$fields"
>
    {{-- Approval status + the Approve entry point (CLAUDE.md §14's
    buyer-approval gate). The admin's "new buyer registered" email links
    here, so a pending buyer can be approved without going back to the
    list. Same ApproveBuyerAction + 'approve' policy as the list. --}}
    @if ($buyerProfile->isApproved())
        <div class="mt-6 flex items-start gap-3 rounded-lg border border-green-200 bg-green-50 p-4">
            <span class="inline-flex shrink-0 rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">
                {{ __('admin.buyer_master.approval.approved_badge') }}
            </span>
            <p class="text-sm text-green-800">
                @if ($buyerProfile->approvedBy)
                    {{ __('admin.buyer_detail.approval.approved_by', ['date' => $buyerProfile->approved_at->format('Y-m-d H:i'), 'admin' => $buyerProfile->approvedBy->name]) }}
                @else
                    {{ __('admin.buyer_detail.approval.approved', ['date' => $buyerProfile->approved_at->format('Y-m-d H:i')]) }}
                @endif
            </p>
        </div>
    @else
        <div class="mt-6 flex flex-col gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-3">
                <span class="inline-flex shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-700">
                    {{ __('admin.buyer_master.approval.pending_badge') }}
                </span>
                <div class="text-sm text-amber-800">
                    <p>{{ __('admin.buyer_detail.approval.pending') }}</p>
                    @unless ($buyerProfile->user->hasVerifiedEmail())
                        <p class="mt-1 text-xs">{{ __('admin.buyer_detail.approval.unverified_note') }}</p>
                    @endunless
                </div>
            </div>

            <button
                type="button"
                wire:click="approve"
                wire:loading.attr="disabled"
                wire:target="approve"
                class="shrink-0 rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
            >
                {{ __('admin.buyer_master.approval.approve_button') }}
            </button>
        </div>
    @endif
</x-admin.profile-edit-form>
