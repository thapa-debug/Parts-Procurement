<?php

namespace App\Http\Controllers;

use App\Models\PartRequest;
use App\Services\ReceiptService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Downloads the buyer's payment receipt as a PDF. Served from two routes,
 * one per portal (buyer.requests.receipt, admin.requests.receipt), both
 * checked by PartRequestPolicy::downloadReceipt() -- the owning buyer or an
 * admin. A request with no receipt (unpaid, or a free order) is a 404.
 */
class ReceiptController extends Controller
{
    public function __invoke(PartRequest $partRequest, ReceiptService $receipts): Response
    {
        Gate::authorize('downloadReceipt', $partRequest);

        $payment = $receipts->payment($partRequest);
        abort_if($payment === null, 404);

        // Font subsetting embeds only the glyphs the receipt uses -- without
        // it every receipt carries the whole font (~1 MB instead of ~30 KB).
        return Pdf::setOption('enable_font_subsetting', true)
            ->loadHTML($receipts->html($partRequest))
            ->setPaper('a4')
            ->download($receipts->filename($payment));
    }
}
