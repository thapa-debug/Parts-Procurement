<?php

namespace App\Livewire\Vendor;

use App\Models\PartRequest;
use App\Models\User;
use App\Models\VendorProfile;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Inbox extends Component
{
    public function mount(): void
    {
        $this->authorize('viewVendorInbox', PartRequest::class);
    }

    public function render(): View
    {
        /** @var User $user */
        $user = auth()->user();
        /** @var VendorProfile $vendorProfile */
        $vendorProfile = $user->vendorProfile;
        // Explicit select -- vin is the chassis number the vendor already
        // sees on the request page; it keeps buyer_id and every other admin-only
        // column (status, snapshotted price fields, etc.) out of this
        // vendor-facing list entirely, not just out of the rendered HTML.
        $invited = PartRequest::query()
            ->select(['id', 'request_code', 'part_type', 'maker_id', 'car_model', 'vin', 'oem_part_number', 'part_name', 'created_at'])
            ->with('maker')
            ->whereHas('vendors', fn ($query) => $query->where('vendor_profiles.id', $vendorProfile->id))
            ->withExists(['vendorResponses as responded' => fn ($query) => $query->where('vendor_id', $vendorProfile->id)])
            // Whether the order was confirmed to THIS vendor -- computed as a
            // boolean in SQL so confirmed_vendor_id itself (which, for a
            // vendor who wasn't chosen, is another vendor's id) never leaves
            // the database.
            ->selectRaw('confirmed_vendor_id = ? as confirmed_to_me', [$vendorProfile->id])
            ->withCasts(['confirmed_to_me' => 'boolean'])
            ->orderByDesc('created_at')
            ->get();

        $confirmed = $invited->filter(fn (PartRequest $request) => (bool) $request->getAttribute('confirmed_to_me'));
        $pending = $invited->where('responded', false)->values();

        return view('livewire.vendor.inbox', [
            'confirmed' => $confirmed->values(),
            'pending' => $pending,
            'responded' => $invited->where('responded', true)->diff($confirmed)->values(),
            'subline' => $this->subline($confirmed->count(), $pending->count()),
        ])->title(__('vendor.inbox.title'));
    }

    /**
     * The header line from the real group counts, e.g. "You have 2
     * confirmed orders and 3 inquiries waiting for a quote."
     */
    private function subline(int $confirmed, int $pending): string
    {
        $parts = array_filter([
            $confirmed > 0 ? trans_choice('vendor.inbox.subline_confirmed', $confirmed) : null,
            $pending > 0 ? trans_choice('vendor.inbox.subline_pending', $pending) : null,
        ]);

        return match (count($parts)) {
            0 => __('vendor.inbox.subline_none'),
            1 => __('vendor.inbox.subline', ['items' => reset($parts)]),
            default => __('vendor.inbox.subline', ['items' => __('vendor.inbox.subline_joiner', ['first' => $parts[0], 'second' => $parts[1]])]),
        };
    }
}
