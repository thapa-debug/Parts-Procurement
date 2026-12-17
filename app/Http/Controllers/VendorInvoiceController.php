<?php

namespace App\Http\Controllers;

use App\Models\PartRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a vendor's uploaded invoice (part_requests.vendor_invoice_path)
 * from the private default disk -- the file never has a public URL. Served
 * from two routes, one per portal (admin.requests.vendor-invoice and
 * vendor.inbox.invoice), both checked by PartRequestPolicy::
 * viewVendorInvoice(): the admin or the confirmed vendor, never the buyer.
 */
class VendorInvoiceController extends Controller
{
    public function __invoke(PartRequest $partRequest): StreamedResponse
    {
        Gate::authorize('viewVendorInvoice', $partRequest);

        $path = $partRequest->vendor_invoice_path;
        $disk = Storage::disk(config('filesystems.default'));

        abort_if($path === null || ! $disk->exists($path), 404);

        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return $disk->download($path, "{$partRequest->request_code}-vendor-invoice.{$extension}");
    }
}
