<?php

namespace App\Livewire\Vendor;

use App\Actions\MarkVendorShippedAction;
use App\Actions\SubmitVendorResponseAction;
use App\Enums\LeadTime;
use App\Enums\QualityRank;
use App\Enums\RequestStatus;
use App\Exceptions\VendorResponseNotAllowedException;
use App\Exceptions\VendorShipmentNotAllowedException;
use App\Models\PartRequest;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class RequestResponse extends Component
{
    use WithFileUploads;

    /**
     * Only the id is kept as component state -- never the PartRequest
     * model itself. A public Eloquent-model property gets its full
     * attribute set serialized into Livewire's client-side snapshot, which
     * would put buyer_id (and everything else on the row) into the
     * vendor's own browser regardless of what the Blade view renders.
     * render() below re-fetches with an explicit narrow ->select() every
     * time instead.
     */
    public int $partRequestId;

    public string $cost_price = '';

    public string $quality_rank = '';

    public string $lead_time = '';

    public string $comment = '';

    /**
     * Weight and dimensions of the part as the vendor would ship it --
     * required on a real quote (not on a no-stock reply), so admin->buyer
     * shipping cost can be calculated later (Phase 4 checkout) without
     * going back to the vendor after the fact, while they still have the
     * part in hand to measure accurately.
     */
    public string $weight_kg = '';

    public string $length_cm = '';

    public string $width_cm = '';

    public string $height_cm = '';

    /**
     * Array-typed, and uploaded one file at a time. Livewire's S3 upload
     * driver flatly rejects a request where the client reports more than
     * one file in a single upload (`S3DoesntSupportMultipleFileUploads`),
     * so the file input in the Blade view has NO wire:model: its `multiple`
     * attribute only lets the vendor pick several files in the dialog.
     * Both entry points (click-to-browse and drag-and-drop) funnel through
     * the same Alpine `uploadFiles()` helper, which loops over whatever
     * `FileList` it's given and calls `$wire.$upload()` once per file,
     * sequentially -- never `$wire.$uploadMultiple()`. Each call is a
     * single-file upload (`$isMultiple` is false), and
     * `WithFileUploads::_finishUpload()` appends it onto this array rather
     * than replacing it (see the vendor's own "if the property is an array,
     * but the upload ISN'T set to multiple, then APPEND" comment in that
     * method). removePhoto() below lets the vendor drop one before
     * submitting.
     *
     * @var array<int, TemporaryUploadedFile>
     */
    public array $photos = [];

    /**
     * @var 'unverified'|null
     */
    public ?string $blockedReason = null;

    public bool $submitted = false;

    /**
     * The "Mark as shipped / handed over" form on a confirmed order
     * (fulfillment_shipment_spec.md §7, Leg 1). ship_mode is 'handover' or
     * 'ship'; mount() presets it when the vendor's delivery_method only
     * allows one. vendor_carrier is a config('carriers.domestic') key, and
     * vendor_carrier_other the typed name when that key is 'other'.
     */
    public string $ship_mode = '';

    public string $vendor_carrier = '';

    public string $vendor_carrier_other = '';

    public string $vendor_tracking = '';

    /**
     * Optional invoice (§6) -- a single file, so a plain wire:model upload
     * (not the one-at-a-time photo loop above).
     *
     * @var TemporaryUploadedFile|null
     */
    public $vendor_invoice = null;

    public function mount(PartRequest $partRequest): void
    {
        $this->authorize('respond', $partRequest);

        $this->partRequestId = $partRequest->id;

        /** @var User $user */
        $user = auth()->user();
        $this->blockedReason = $user->hasVerifiedEmail() ? null : 'unverified';

        $this->submitted = VendorResponse::query()
            ->where('part_request_id', $this->partRequestId)
            ->where('vendor_id', $this->vendorProfile()->id)
            ->exists();

        $deliveryMethod = $this->vendorProfile()->delivery_method;
        $this->ship_mode = match (true) {
            ! $deliveryMethod->allowsShipping() => 'handover',
            ! $deliveryMethod->allowsHandOver() => 'ship',
            default => '',
        };
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'cost_price' => ['required', 'integer', 'min:1'],
            'quality_rank' => ['required', Rule::enum(QualityRank::class)],
            'lead_time' => ['required', Rule::enum(LeadTime::class)],
            'comment' => ['nullable', 'string', 'max:2000'],
            'weight_kg' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'length_cm' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'width_cm' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'height_cm' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'photos' => ['required', 'array', 'min:1', 'max:'.$this->maxPhotos()],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ];
    }

    /**
     * Belt-and-suspenders against the configured max: the Blade view hides
     * the drop zone/file input once the cap is reached, but a drag-and-drop
     * or selection made just before that re-render still lands here. Drop
     * whatever's newest beyond the cap rather than silently accepting it.
     */
    public function updatedPhotos(): void
    {
        $max = $this->maxPhotos();

        if (count($this->photos) > $max) {
            $this->photos = array_slice($this->photos, 0, $max);
            $this->addError('photos', __('vendor.request_response.max_photos_error', ['max' => $max]));
        }
    }

    /**
     * Configurable rather than a hardcoded magic number (config/vendor.php)
     * so it's easy to raise or lower later.
     */
    public function maxPhotos(): int
    {
        return (int) config('vendor.max_response_photos', 10);
    }

    public function removePhoto(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
        $this->resetErrorBag('photos');
    }

    public function sendResponse(SubmitVendorResponseAction $action): void
    {
        $this->authorize('act');

        $partRequest = PartRequest::findOrFail($this->partRequestId);
        $this->authorize('respond', $partRequest);

        $validated = $this->validate();

        try {
            $action->execute($partRequest, $this->vendorProfile(), [
                'cost_price' => (int) $validated['cost_price'],
                'quality_rank' => $validated['quality_rank'],
                'lead_time' => $validated['lead_time'],
                'comment' => $validated['comment'] ?: null,
                'weight_kg' => (float) $validated['weight_kg'],
                'length_cm' => (float) $validated['length_cm'],
                'width_cm' => (float) $validated['width_cm'],
                'height_cm' => (float) $validated['height_cm'],
                'is_no_stock' => false,
            ], $validated['photos']);
        } catch (VendorResponseNotAllowedException $e) {
            report($e);
            $message = __('vendor.request_response.submit_error');
            $this->addError('cost_price', $message);
            $this->dispatch('toast', message: $message, type: 'error');

            return;
        }

        $this->submitted = true;
        $this->reset([
            'cost_price', 'quality_rank', 'lead_time', 'comment',
            'weight_kg', 'length_cm', 'width_cm', 'height_cm', 'photos',
        ]);

        $this->dispatch('toast', message: __('vendor.request_response.submitted_quote', [
            'price' => number_format((int) $validated['cost_price']),
            'rank' => strtoupper($validated['quality_rank']),
            'lead_time' => __('enums.lead_time.'.$validated['lead_time']),
        ]), type: 'success');
    }

    public function sendNoStock(SubmitVendorResponseAction $action): void
    {
        $this->authorize('act');

        $partRequest = PartRequest::findOrFail($this->partRequestId);
        $this->authorize('respond', $partRequest);

        try {
            $action->execute($partRequest, $this->vendorProfile(), ['is_no_stock' => true]);
        } catch (VendorResponseNotAllowedException $e) {
            report($e);
            $message = __('vendor.request_response.submit_error');
            $this->addError('cost_price', $message);
            $this->dispatch('toast', message: $message, type: 'error');

            return;
        }

        $this->submitted = true;
        $this->dispatch('toast', message: __('vendor.request_response.submitted_no_stock'), type: 'success');
    }

    public function markShipped(MarkVendorShippedAction $action): void
    {
        $this->authorize('act');

        $partRequest = PartRequest::findOrFail($this->partRequestId);
        $this->authorize('markVendorShipped', $partRequest);

        $deliveryMethod = $this->vendorProfile()->delivery_method;
        $modes = array_values(array_filter([
            $deliveryMethod->allowsHandOver() ? 'handover' : null,
            $deliveryMethod->allowsShipping() ? 'ship' : null,
        ]));
        $shipping = $this->ship_mode === 'ship';

        $validated = $this->validate([
            'ship_mode' => ['required', Rule::in($modes)],
            'vendor_carrier' => [Rule::requiredIf($shipping), 'nullable', Rule::in(config('carriers.domestic'))],
            'vendor_carrier_other' => [Rule::requiredIf($shipping && $this->vendor_carrier === 'other'), 'nullable', 'string', 'max:100'],
            'vendor_tracking' => [Rule::requiredIf($shipping), 'nullable', 'string', 'max:100'],
            'vendor_invoice' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [], [
            'ship_mode' => __('vendor.request_response.ship.mode_label'),
            'vendor_carrier' => __('vendor.request_response.ship.carrier_label'),
            'vendor_carrier_other' => __('vendor.request_response.ship.carrier_other_label'),
            'vendor_tracking' => __('vendor.request_response.ship.tracking_label'),
            'vendor_invoice' => __('vendor.request_response.ship.invoice_label'),
        ]);

        $carrier = $validated['vendor_carrier'] === 'other' ? $validated['vendor_carrier_other'] : $validated['vendor_carrier'];

        try {
            $action->execute(
                $partRequest,
                $this->vendorProfile(),
                handedOver: ! $shipping,
                carrier: $shipping ? $carrier : null,
                tracking: $shipping ? $validated['vendor_tracking'] : null,
                invoice: $validated['vendor_invoice'] ?? null,
            );
        } catch (VendorShipmentNotAllowedException $e) {
            report($e);
            $message = __('vendor.request_response.ship.submit_error');
            $this->addError('ship_mode', $message);
            $this->dispatch('toast', message: $message, type: 'error');

            return;
        }

        $this->reset(['vendor_carrier', 'vendor_carrier_other', 'vendor_tracking', 'vendor_invoice']);
        $this->dispatch('toast', message: __($shipping ? 'vendor.request_response.ship.shipped_toast' : 'vendor.request_response.ship.handed_over_toast'), type: 'success');
    }

    protected function vendorProfile(): VendorProfile
    {
        /** @var User $user */
        $user = auth()->user();

        /** @var VendorProfile $vendorProfile */
        $vendorProfile = $user->vendorProfile;

        return $vendorProfile;
    }

    public function render(): View
    {
        $partRequest = PartRequest::query()
            ->select(['id', 'request_code', 'part_type', 'maker_id', 'car_model', 'vin', 'oem_part_number', 'part_name', 'reference_url', 'memo', 'created_at'])
            ->with('maker')
            ->findOrFail($this->partRequestId);

        // Where to deliver the part -- only for the vendor this order was
        // actually confirmed to (CLAUDE.md §14 Phase 4 slice 6), and only
        // the company receiving address snapshot. A separate, narrow query
        // so another invited vendor's page never even loads these columns,
        // and nothing about the buyer (shipping_*, buyer_id) is selected.
        // It also carries this vendor's own Leg 1 shipment record (vendor_*,
        // received_at_warehouse_at) -- never Leg 2, which is the buyer's.
        $deliveryAddress = PartRequest::query()
            ->select([
                'id', 'request_code', 'status', 'is_url_sourced', 'receiving_label', 'receiving_recipient_name', 'receiving_phone',
                'receiving_postal_code', 'receiving_prefecture', 'receiving_city',
                'receiving_address_line1', 'receiving_address_line2',
                'vendor_shipped_at', 'vendor_carrier', 'vendor_tracking', 'vendor_invoice_path',
                'received_at_warehouse_at',
            ])
            ->whereKey($this->partRequestId)
            ->where('confirmed_vendor_id', $this->vendorProfile()->id)
            ->whereNotNull('receiving_label')
            ->first();

        $myResponse = VendorResponse::query()
            ->with('photos')
            ->where('part_request_id', $this->partRequestId)
            ->where('vendor_id', $this->vendorProfile()->id)
            ->first();

        return view('livewire.vendor.request-response', [
            'partRequest' => $partRequest,
            'myResponse' => $myResponse,
            'deliveryAddress' => $deliveryAddress,
            // The vendor's own fixed delivery method -- picks the "bring /
            // ship / either" next-step line on a confirmed order.
            'deliveryMethod' => $deliveryAddress ? $this->vendorProfile()->delivery_method : null,
            // The Leg 1 form: only while the order is still waiting on them.
            'canMarkShipped' => $deliveryAddress
                && ! $deliveryAddress->is_url_sourced
                && $deliveryAddress->status === RequestStatus::OrderedToVendor,
            'domesticCarriers' => config('carriers.domestic'),
            'maxPhotos' => $this->maxPhotos(),
        ])->title($partRequest->request_code);
    }
}
