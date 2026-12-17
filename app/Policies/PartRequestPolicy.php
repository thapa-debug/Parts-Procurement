<?php

namespace App\Policies;

use App\Models\PartRequest;
use App\Models\User;

class PartRequestPolicy
{
    /**
     * Coarse, admin-or-buyer structural check -- currently unused by any
     * actual screen (the admin board uses the narrower viewBoard() below,
     * and the buyer's own list uses viewOwnRequests()), kept only because
     * it's the conventional Policy method Laravel expects to exist.
     */
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isBuyer();
    }

    /**
     * The buyer's own "my requests" list -- buyer-only, no admin bypass.
     * Deliberately not viewAny() above: that also permits an admin, and
     * admin has its own dedicated /admin/requests board -- letting an
     * admin through this buyer-only screen's component (bypassing route
     * middleware in a Livewire::test(), the same gap viewBoard vs view()
     * already guards against elsewhere in this policy) would be a second,
     * unintended way to reach the same data. Scoping to "own only" happens
     * in the list's own query, not here.
     */
    public function viewOwnRequests(User $user): bool
    {
        return $user->isBuyer();
    }

    /**
     * One specific request, from the buyer's own portal -- buyer AND owner,
     * no admin bypass, for the same reason as viewOwnRequests() above.
     * Deliberately not view() below: that permits an admin (correctly, for
     * the admin's own screens), which would let an admin's session mount
     * this buyer-only component too if it were ever reached directly.
     */
    public function viewOwn(User $user, PartRequest $partRequest): bool
    {
        return $user->isBuyer() && $user->buyerProfile?->id === $partRequest->buyer_id;
    }

    /**
     * The admin request board specifically -- distinct from viewAny, which
     * also permits a buyer to see their own future "my requests" list. The
     * board itself is admin-only, full stop (today just `isAdmin()`, the
     * same owner/staff permission slot as everywhere else in `/admin`).
     */
    public function viewBoard(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * The admin dashboard's sales/margin KPIs. Admin-only today. Margin is
     * exactly what CLAUDE.md §4's staff tier must NOT see, so this is where
     * the Phase 2 owner/manager-only permission check slots in.
     */
    public function viewDashboard(User $user): bool
    {
        return $user->isAdmin();
    }

    /**
     * The admin sees any request; a buyer sees only their own. A vendor
     * never sees a part_request directly through this policy -- CLAUDE.md
     * §4 isolation, and the (held-back) vendor-inquiry workflow will expose
     * only a deliberately narrow, buyer-identity-free view, not this model.
     */
    public function view(User $user, PartRequest $partRequest): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isBuyer() && $user->buyerProfile?->id === $partRequest->buyer_id;
    }

    /**
     * Structural check only: is this account shaped like something that's
     * ever allowed to submit a request. The CLAUDE.md §14 "act" gate
     * (verified + approved) is a separate, additional check the caller
     * makes via `authorize('act')` per CONVENTIONS.md -- not folded in here,
     * so this policy answers "a buyer" and the gate answers "this buyer,
     * right now".
     */
    public function create(User $user): bool
    {
        return $user->isBuyer();
    }

    /**
     * Broadcasting a request to vendors (打診) is operational admin work --
     * today just `isAdmin()`, the same owner/staff permission slot as
     * viewBoard/create. The request's own eligibility (must still be
     * `new`) is a business rule BroadcastRequestAction enforces itself,
     * not a role check, so it doesn't belong here.
     */
    public function broadcast(User $user, PartRequest $partRequest): bool
    {
        return $user->isAdmin();
    }

    /**
     * The vendor inbox list -- any vendor may view their own inbox; scoping
     * to only the requests actually broadcast to them happens in the
     * inbox's own query, the same "coarse policy + query does the
     * narrowing" shape as viewAny above.
     */
    public function viewVendorInbox(User $user): bool
    {
        return $user->isVendor();
    }

    /**
     * A vendor may open or respond to ONE specific request only if it was
     * actually broadcast to them (request_vendor pivot). Unlike broadcast()
     * above, this can't be a coarse role check: showing an uninvited vendor
     * a request's detail page at all would leak that the request exists
     * and what's in it, even though nothing rendered there is "buyer
     * identity" per se. SubmitVendorResponseAction re-checks the same
     * eligibility itself -- defense-in-depth, the same shape as
     * BroadcastRequestAction re-checking vendor status.
     */
    public function respond(User $user, PartRequest $partRequest): bool
    {
        if (! $user->isVendor() || ! $user->vendorProfile) {
            return false;
        }

        return $partRequest->vendors()->where('vendor_profiles.id', $user->vendorProfile->id)->exists();
    }

    /**
     * Presenting a priced quote to the buyer (見積もり提示) is operational
     * admin work -- today just `isAdmin()`, the same owner/staff permission
     * slot as broadcast()/viewBoard()/create(). Which response is eligible
     * (must belong to this request, must not be a no-stock reply) and
     * whether the request itself is in the right status are business rules
     * PresentQuoteAction enforces itself, not role checks, so they don't
     * belong here.
     */
    public function presentQuote(User $user, PartRequest $partRequest): bool
    {
        return $user->isAdmin();
    }

    /**
     * The buyer picking (or re-picking) one of their own request's
     * presented quotes -- buyer AND owner, no admin bypass, same shape as
     * viewOwn(). Whether the request is still open to selection (not yet
     * paid) is a business rule SelectQuoteAction enforces itself, not a
     * role check.
     */
    public function selectQuote(User $user, PartRequest $partRequest): bool
    {
        return $user->isBuyer() && $user->buyerProfile?->id === $partRequest->buyer_id;
    }

    /**
     * The buyer paying for their own request's selected quote (CLAUDE.md
     * §14 Phase 4 slice 3) -- buyer AND owner, no admin bypass, same shape
     * as viewOwn()/selectQuote(). Whether the request is actually eligible
     * (status quoted, a quote selected, not DHL) is a business rule
     * CheckoutAction enforces itself, not a role check.
     */
    public function checkout(User $user, PartRequest $partRequest): bool
    {
        return $user->isBuyer() && $user->buyerProfile?->id === $partRequest->buyer_id;
    }

    /**
     * The buyer confirming a shipping address on their own 無償 (free)
     * request (CLAUDE.md §14 Phase 4 slice 5) -- ConfirmFreeOrderAction's
     * mirror of checkout(), same buyer-and-owner shape and no admin bypass.
     * Whether the request is actually free/eligible is, again, a business
     * rule the action enforces itself.
     */
    public function confirmFreeOrder(User $user, PartRequest $partRequest): bool
    {
        return $user->isBuyer() && $user->buyerProfile?->id === $partRequest->buyer_id;
    }

    /**
     * Confirming the vendor purchase (CLAUDE.md §6.3/§14 Phase 4) is
     * operational admin work -- today just `isAdmin()`, the same
     * owner/staff permission slot as broadcast()/presentQuote()/viewBoard().
     * The hard payment gate itself (§6.3) is a business rule
     * ConfirmOrderToVendorAction enforces itself, not a role check.
     */
    public function confirmOrderToVendor(User $user, PartRequest $partRequest): bool
    {
        return $user->isAdmin();
    }

    /**
     * Sourcing a request from its reference URL and pricing it
     * (SetUrlPriceAction) -- operational admin work today, the same
     * owner/staff permission slot as presentQuote(). It sets the margin
     * snapshot but not the margin rate itself (that's Settings), so it is
     * presentQuote()'s equivalent, not an owner-only action. Eligibility
     * (new, has a reference URL) is the action's business rule.
     */
    public function setUrlPrice(User $user, PartRequest $partRequest): bool
    {
        return $user->isAdmin();
    }

    /**
     * Marking a URL-sourced request purchased (MarkPurchasedFromUrlAction)
     * -- confirmOrderToVendor()'s counterpart, same admin-only slot. The
     * §6.3 payment gate is the action's own check, not a role check.
     */
    public function markPurchasedFromUrl(User $user, PartRequest $partRequest): bool
    {
        return $user->isAdmin();
    }

    /**
     * Leg 1 of fulfilment (MarkVendorShippedAction): only the vendor this
     * order was confirmed to. Whether the order is in the right status is
     * the action's own business rule, not a role check.
     */
    public function markVendorShipped(User $user, PartRequest $partRequest): bool
    {
        return $this->isConfirmedVendor($user, $partRequest);
    }

    /**
     * Receiving the part at the warehouse (MarkReceivedAtWarehouseAction)
     * is operational admin work -- the same owner/staff slot as
     * confirmOrderToVendor(). Which status it may run from is the action's
     * own business rule.
     */
    public function markReceivedAtWarehouse(User $user, PartRequest $partRequest): bool
    {
        return $user->isAdmin();
    }

    /**
     * Shipping the part on to the buyer (ShipToBuyerAction) -- operational
     * admin work, the same owner/staff slot as markReceivedAtWarehouse().
     * The at_warehouse status rule is the action's own.
     */
    public function shipToBuyer(User $user, PartRequest $partRequest): bool
    {
        return $user->isAdmin();
    }

    /**
     * The buyer's payment receipt (PDF): the buyer who owns the request, or
     * an admin. Nobody else -- not another buyer, not the vendor. Whether a
     * receipt exists at all (paid, not free) is ReceiptService's rule.
     */
    public function downloadReceipt(User $user, PartRequest $partRequest): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isBuyer() && $user->buyerProfile?->id === $partRequest->buyer_id;
    }

    /**
     * Confirming delivery (ConfirmDeliveryAction): the buyer who owns the
     * request, or an admin as an override when the buyer never confirms.
     * Nobody else -- not another buyer, not the vendor. The shipped status
     * rule is the action's own.
     */
    public function confirmDelivery(User $user, PartRequest $partRequest): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isBuyer() && $user->buyerProfile?->id === $partRequest->buyer_id;
    }

    /**
     * The vendor's uploaded invoice (vendor_invoice_path): the admin and
     * the vendor who uploaded it -- never the buyer, never another vendor
     * (fulfillment_shipment_spec.md §6).
     */
    public function viewVendorInvoice(User $user, PartRequest $partRequest): bool
    {
        return $user->isAdmin() || $this->isConfirmedVendor($user, $partRequest);
    }

    private function isConfirmedVendor(User $user, PartRequest $partRequest): bool
    {
        return $user->isVendor()
            && $user->vendorProfile !== null
            && $partRequest->confirmed_vendor_id !== null
            && $partRequest->confirmed_vendor_id === $user->vendorProfile->id;
    }

    /**
     * No direct field-level edits are planned -- every status transition
     * is owned by a guarded Action (CLAUDE.md §5), not a raw model update.
     * Defined (false) for completeness/consistency with the other policies
     * rather than left unspecified.
     */
    public function update(User $user, PartRequest $partRequest): bool
    {
        return false;
    }

    public function delete(User $user, PartRequest $partRequest): bool
    {
        return false;
    }

    public function restore(User $user, PartRequest $partRequest): bool
    {
        return false;
    }

    public function forceDelete(User $user, PartRequest $partRequest): bool
    {
        return false;
    }
}
