<?php

namespace App\Livewire\Buyer;

use App\Actions\CancelCheckoutAction;
use App\Actions\CheckoutAction;
use App\Actions\ConfirmFreeOrderAction;
use App\Actions\CreateBuyerAddressAction;
use App\Actions\ReconcileStripePaymentAction;
use App\Actions\ResumeStripePaymentAction;
use App\Enums\PaymentReconciliation;
use App\Enums\RequestStatus;
use App\Enums\ShippingMethod;
use App\Exceptions\CheckoutCancelNotAllowedException;
use App\Exceptions\CheckoutNotAllowedException;
use App\Exceptions\CheckoutTotalChangedException;
use App\Exceptions\FreeOrderNotAllowedException;
use App\Exceptions\PaymentFailedException;
use App\Exceptions\PaymentResumeNotAllowedException;
use App\Exceptions\ShippingAddressNotAllowedException;
use App\Http\Requests\StoreBuyerAddressRequest;
use App\Models\BuyerAddress;
use App\Models\BuyerProfile;
use App\Models\Country;
use App\Models\PartRequest;
use App\Models\Payment;
use App\Models\User;
use App\Models\VendorResponse;
use App\Payments\PaymentGateway;
use App\Services\ShippingFeeService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Stripe\StripeClient;
use Throwable;

/**
 * 有償 checkout (CLAUDE.md §14 Phase 4): pick a saved address (or add one
 * inline), see the fee breakdown, and pay via CheckoutAction. There is no
 * shipping method to pick any more (rule-based shipping v1): the fee was
 * already fixed by SelectQuoteAction the moment the buyer chose their
 * quote, so this screen only ever displays it. Only the id is kept as
 * component state, and render() re-fetches with an explicit narrow
 * select() -- same serialization-safety discipline as
 * App\Livewire\Buyer\RequestDetail: cost_price/applied_rate/
 * selected_response_id must never reach the buyer's own browser.
 *
 * Also serves the 無償 (free) flow (CLAUDE.md §14 Phase 4 slice 5) on this
 * same screen, per the confirmed design: a free request skips payment
 * entirely, but the buyer still confirms/picks a shipping address --
 * their default isn't necessarily right for this particular shipment. The
 * Blade view branches on $partRequest->is_free to show the address picker
 * either alongside the fee breakdown + pay() (real charge, CheckoutAction)
 * or alone + confirmFree() (¥0 confirmed payment, ConfirmFreeOrderAction).
 * Two sibling methods calling two sibling actions, never one shared method
 * with a flag (CLAUDE.md §8) -- each is already guarded against running on
 * the other's kind of request by its own action.
 */
class Checkout extends Component
{
    public int $partRequestId;

    public ?int $selectedAddressId = null;

    /**
     * Regular by default. Bound .live so the server re-renders the fee and
     * total for the current choice; the radios are disabled once the card
     * form is mounted, so that re-render can never wipe it.
     */
    public string $shippingMethod = ShippingMethod::Standard->value;

    /**
     * What Stripe said when this page opened on an awaiting_payment
     * request (a PaymentReconciliation value), or null. Decides between the
     * resume card form and "payment received, confirming" -- never a card
     * form for money Stripe has already taken.
     */
    public ?string $reconciliation = null;

    public bool $showNewAddressForm = false;

    public string $recipient_name = '';

    public string $phone = '';

    public string $postal_code = '';

    public string $country_id = '';

    public string $state = '';

    public string $city = '';

    public string $address_line1 = '';

    public string $address_line2 = '';

    public function mount(PartRequest $partRequest): void
    {
        // Two abilities, same buyer-and-owner check underneath (CLAUDE.md
        // §14 Phase 4 slice 5) -- which one applies depends on is_free,
        // exactly the same branching the Blade view and pay()/confirmFree()
        // below use.
        $this->authorize($partRequest->is_free ? 'confirmFreeOrder' : 'checkout', $partRequest);

        $this->partRequestId = $partRequest->id;

        $defaultAddressId = $this->buyer()->addresses()->where('is_default', true)->value('id');
        $this->selectedAddressId = $defaultAddressId;

        // An abandoned checkout may in fact have been paid (the webhook
        // never arrived): ask Stripe before offering any card form, so a
        // buyer is never asked to pay for money Stripe already took.
        if ($this->isStripeGateway() && $partRequest->status === RequestStatus::AwaitingPayment) {
            $outcome = app(ReconcileStripePaymentAction::class)->execute($partRequest);

            if (in_array($outcome, [PaymentReconciliation::Confirmed, PaymentReconciliation::AlreadyConfirmed], true)) {
                session()->flash('status', __('buyer.checkout.already_paid', ['code' => $partRequest->request_code]));
                $this->redirect(route('buyer.requests.show', $partRequest->id));

                return;
            }

            $this->reconciliation = $outcome->value;
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'selectedAddressId' => ['required', 'integer', Rule::exists('buyer_addresses', 'id')->where('buyer_id', $this->buyer()->id)],
            'shippingMethod' => ['required', Rule::enum(ShippingMethod::class)],
        ];
    }

    public function toggleNewAddressForm(): void
    {
        $this->showNewAddressForm = ! $this->showNewAddressForm;
        $this->resetErrorBag(['recipient_name', 'phone', 'postal_code', 'country_id', 'state', 'city', 'address_line1', 'address_line2']);
    }

    public function addAddress(CreateBuyerAddressAction $action): void
    {
        $this->authorize('create', BuyerAddress::class);

        // is_default is deliberately dropped -- Checkout has no such
        // property (an address added here is simply auto-selected for
        // this checkout, not necessarily made the buyer's default).
        $rules = (new StoreBuyerAddressRequest)->rules();
        unset($rules['is_default']);

        $validated = $this->validate($rules);
        $validated['country_id'] = (int) $validated['country_id'];
        $validated['state'] = $validated['state'] ?: null;
        $validated['address_line2'] = $validated['address_line2'] ?: null;

        $address = $action->execute($this->buyer(), $validated);

        $this->selectedAddressId = $address->id;
        $this->showNewAddressForm = false;
        $this->reset(['recipient_name', 'phone', 'postal_code', 'country_id', 'state', 'city', 'address_line1', 'address_line2']);

        $isFree = PartRequest::findOrFail($this->partRequestId)->is_free;

        if ($this->cardStepReady($isFree)) {
            // A normal in-place Livewire update from here is unsafe once
            // the Stripe-driven card step is (or is about to become) part
            // of the page: the <form> is gaining x-data/x-init for the
            // first time mid-session -- and Alpine only reliably
            // initializes a directive when the element carrying it is
            // first inserted into the DOM, not when an already-existing
            // element's attributes change underneath it via a Livewire
            // morph, which is exactly what happens here (the buyer's very
            // first address turns this form Stripe-driven). Symptom
            // reported live: the Pay button rendered half-initialized
            // after adding a first address -- collapsed height, its
            // x-text never actually bound. A full page reload sidesteps
            // all of it: it boots Alpine fresh, exactly like the buyer's
            // original page load, with the new address already selected.
            $this->redirect(route('buyer.requests.checkout', $this->partRequestId));

            return;
        }

        $this->dispatch('toast', message: __('buyer.checkout.address_added'), type: 'success');
    }

    /**
     * For the stub gateway (dev/test), CheckoutAction's own success is
     * already the whole story -- redirect immediately, same as always.
     *
     * For Stripe, this is the server-side half of the buyer's explicit
     * "Proceed to payment" click (resources/views/livewire/buyer/
     * checkout.blade.php's Alpine proceedToPayment()) -- CheckoutAction's
     * success only means "the PaymentIntent was created" (CLAUDE.md §14
     * stripe integration), nothing has been confirmed yet. This returns
     * the PaymentIntent's client secret to the browser, which then
     * initializes Stripe Elements *directly with that client secret*
     * (`stripe.elements({clientSecret})`) rather than the account's
     * generic "deferred" mode -- deliberately, so there is structurally
     * only ever one PaymentIntent in play client-side, the exact one
     * this method just created and stored via
     * `$payment->update(['gateway_reference' => $intent->id])`
     * (StripePaymentGateway::charge()). A live bug traced to the account's
     * previous deferred-Elements setup (`stripe.elements({mode: ...})`
     * + a separately-passed clientSecret at confirm time) letting the
     * buyer's browser end up confirming a *different* PaymentIntent than
     * the one stored here -- the webhook then had no matching Payment row
     * at all ("unknown PaymentIntent"), so the gate never opened. See
     * CONVENTIONS.md for the full incident writeup. The client secret
     * itself is never persisted (StripePaymentGateway deliberately
     * doesn't store it -- Stripe's own docs: "should not be stored,
     * logged, or exposed to anyone other than the customer") -- it's
     * re-fetched here, fresh, for this one response, by retrieving the
     * PaymentIntent CheckoutAction/StripePaymentGateway already created
     * and stored the id of.
     *
     * Either way, actual confirmation is the webhook's job alone
     * (ConfirmStripePaymentAction) -- nothing here, and nothing the
     * browser does with this client secret, ever marks the payment
     * confirmed itself.
     *
     * $expectedTotal is the total the buyer is looking at when they click
     * (read from the rendered page). CheckoutAction refuses to charge if
     * it no longer matches the chosen shipping method's real total.
     *
     * @return array{clientSecret: string, redirectUrl: string}|array{error: string}|null
     */
    public function pay(CheckoutAction $action, ?int $expectedTotal = null): ?array
    {
        $partRequest = PartRequest::findOrFail($this->partRequestId);
        $this->authorize('checkout', $partRequest);

        // True exactly when Blade would have rendered the Stripe-driven
        // "Proceed to payment" step for this same state (cardStepReady()
        // -- $isFree is always false here since pay() is never
        // legitimately called against a free request, CheckoutAction
        // rejects that itself). Once this method succeeds, CheckoutAction
        // has already moved part_requests.status to `awaiting_payment` -- if this
        // response were allowed to render normally, $isEligible in
        // render() below would immediately flip to false (it requires
        // status === quoted) and Livewire would morph the whole checkout
        // form away into the "not eligible" message, right as the
        // browser's own JS continuation tries to mount the Payment
        // Element into a <div> that would no longer exist. skipRender()
        // next, applied before validate() can even throw, means every
        // failure from here on *also* reports back through this method's
        // return value instead of the error bag -- never a re-render,
        // for the same reason. A buyer who hasn't reached the card step
        // yet (no address selected) keeps the classic
        // validate-then-error-bag behaviour Blade's own
        // @error('selectedAddressId') already renders.
        $protectCardForm = $this->cardStepReady(isFree: false);

        if ($protectCardForm) {
            $this->skipRender();
        }

        try {
            $validated = $this->validate();
        } catch (ValidationException $e) {
            if ($protectCardForm) {
                return ['error' => $e->validator->errors()->first()];
            }

            throw $e;
        }

        $address = BuyerAddress::findOrFail($validated['selectedAddressId']);

        try {
            $result = $action->execute($partRequest, $address, ShippingMethod::from($validated['shippingMethod']), $expectedTotal);

            if ($this->isStripeGateway()) {
                $payment = Payment::query()
                    ->where('part_request_id', $result->id)
                    ->where('gateway', 'stripe')
                    ->latest('id')
                    ->firstOrFail();

                $clientSecret = app(StripeClient::class)
                    ->paymentIntents
                    ->retrieve($payment->gateway_reference)
                    ->client_secret;

                return [
                    'clientSecret' => $clientSecret,
                    'redirectUrl' => route('buyer.requests.show', $result->id),
                ];
            }
        } catch (CheckoutTotalChangedException $e) {
            report($e);

            return $this->reportPayError(__('buyer.checkout.error_total_changed'), $protectCardForm);
        } catch (CheckoutNotAllowedException|ShippingAddressNotAllowedException $e) {
            report($e);

            return $this->reportPayError(__('buyer.checkout.error_not_allowed'), $protectCardForm);
        } catch (PaymentFailedException $e) {
            Log::channel('payments')->warning('Checkout payment declined at the UI layer', ['part_request_id' => $partRequest->id]);
            report($e);

            return $this->reportPayError(__('buyer.checkout.error_payment_failed'), $protectCardForm);
        } catch (Throwable $e) {
            report($e);

            return $this->reportPayError(__('buyer.checkout.error_generic'), $protectCardForm);
        }

        // A toast alone is unreliable here: $this->redirect() below is a
        // full browser navigation, which can wipe an Alpine-side toast
        // before the buyer ever sees it. A flashed session('status') banner
        // (same mechanism as PasswordChange) survives the navigation and
        // renders on the destination page instead -- durable confirmation,
        // not a transient one, for the money-critical "did my payment go
        // through" moment.
        session()->flash('status', __('buyer.checkout.paid', ['code' => $result->request_code]));
        $this->redirect(route('buyer.requests.show', $result->id));

        return null;
    }

    /**
     * Resumes an abandoned Stripe checkout on the SAME PaymentIntent
     * (ResumeStripePaymentAction) -- the server half of the resume form's
     * card step, called by the same Alpine flow as pay(). Never re-runs
     * CheckoutAction; the only time a new intent is created is when the old
     * one is confirmed canceled at Stripe (see the action). Always
     * skipRender()'d and always answers through the return value, same as
     * pay() once the card form is in play: a re-render would wipe the
     * Payment Element mount point out from under the buyer.
     *
     * Three answers: a client secret to mount the card form on; `paid` +
     * redirectUrl when Stripe says the payment already succeeded (it has
     * just been recorded -- the JS goes to the confirmed order instead of
     * mounting a card form); or an error message.
     *
     * @return array{clientSecret: string, redirectUrl: string}|array{paid: true, redirectUrl: string}|array{error: string}
     */
    public function resumePayment(ResumeStripePaymentAction $action): array
    {
        $this->skipRender();

        $partRequest = PartRequest::findOrFail($this->partRequestId);
        $this->authorize('checkout', $partRequest);

        try {
            $clientSecret = $action->execute($partRequest);
        } catch (PaymentResumeNotAllowedException $e) {
            report($e);

            // Stripe already took the money (webhook missed): record it
            // and send the buyer to their confirmed order -- never ask
            // them to pay again.
            if ($e->alreadyPaid) {
                app(ReconcileStripePaymentAction::class)->execute($partRequest);
                session()->flash('status', __('buyer.checkout.already_paid', ['code' => $partRequest->request_code]));

                return ['paid' => true, 'redirectUrl' => route('buyer.requests.show', $partRequest->id)];
            }

            return ['error' => $e->inProgress ? __('buyer.checkout.resume_in_progress') : __('buyer.checkout.resume_unavailable')];
        } catch (Throwable $e) {
            report($e);

            return ['error' => __('buyer.checkout.error_generic')];
        }

        return [
            'clientSecret' => $clientSecret,
            'redirectUrl' => route('buyer.requests.show', $partRequest->id),
        ];
    }

    /**
     * "Cancel payment and start over" on the resume form -- the way to
     * change the (locked) shipping address/method. CancelCheckoutAction
     * cancels the PaymentIntent at Stripe and takes the request back to
     * quoted; it refuses money that is already taken or in flight. Every
     * outcome redirects with a message, so the mounted card form is never
     * left half re-rendered.
     */
    public function cancelPayment(CancelCheckoutAction $action): void
    {
        $partRequest = PartRequest::findOrFail($this->partRequestId);
        $this->authorize('checkout', $partRequest);

        try {
            $action->execute($partRequest);
        } catch (CheckoutCancelNotAllowedException $e) {
            report($e);

            if ($e->alreadyPaid) {
                // Never cancel real money: they've paid -- record it.
                app(ReconcileStripePaymentAction::class)->execute($partRequest);
                session()->flash('status', __('buyer.checkout.already_paid', ['code' => $partRequest->request_code]));
                $this->redirect(route('buyer.requests.show', $partRequest->id));

                return;
            }

            session()->flash('error', $e->inProgress ? __('buyer.checkout.cancel_in_progress') : __('buyer.checkout.cancel_failed'));
            $this->redirect(route($e->inProgress ? 'buyer.requests.show' : 'buyer.requests.checkout', $partRequest->id));

            return;
        } catch (Throwable $e) {
            report($e);
            session()->flash('error', __('buyer.checkout.cancel_failed'));
            $this->redirect(route('buyer.requests.checkout', $partRequest->id));

            return;
        }

        session()->flash('status', __('buyer.checkout.payment_cancelled'));
        $this->redirect(route('buyer.requests.checkout', $partRequest->id));
    }

    /**
     * Single source of truth for "which gateway is actually bound right
     * now" -- both render() (which UI to show) and pay() (which success
     * path to take) read this, rather than each re-deriving it.
     */
    protected function isStripeGateway(): bool
    {
        return app(PaymentGateway::class)->name() === 'stripe';
    }

    /**
     * Reports a pay() failure the right way for whichever state produced
     * it. Once the Stripe card form is mounted ($protectCardForm), this
     * response is already skipRender()'d (see pay() above) -- an error
     * here must travel back through the return value, same as success,
     * or it would simply vanish. Before that point (no address selected
     * yet, nothing mounted to protect) it keeps the plain error-bag path
     * Blade's own @error('pay') already renders.
     *
     * @return array{error: string}|null
     */
    protected function reportPayError(string $message, bool $protectCardForm): ?array
    {
        if ($protectCardForm) {
            return ['error' => $message];
        }

        $this->addError('pay', $message);

        return null;
    }

    /**
     * The 無償 (free) mirror of pay() above -- same address validation and
     * redirect shape, but confirms via ConfirmFreeOrderAction instead of
     * charging anything.
     */
    public function confirmFree(ConfirmFreeOrderAction $action): void
    {
        $partRequest = PartRequest::findOrFail($this->partRequestId);
        $this->authorize('confirmFreeOrder', $partRequest);

        $validated = $this->validate();

        $address = BuyerAddress::findOrFail($validated['selectedAddressId']);

        try {
            $result = $action->execute($partRequest, $address);
        } catch (FreeOrderNotAllowedException|ShippingAddressNotAllowedException $e) {
            report($e);
            $this->addError('pay', __('buyer.checkout.error_not_allowed'));

            return;
        } catch (Throwable $e) {
            report($e);
            $this->addError('pay', __('buyer.checkout.error_generic'));

            return;
        }

        session()->flash('status', __('buyer.checkout.free_confirmed', ['code' => $result->request_code]));
        $this->redirect(route('buyer.requests.show', $result->id));
    }

    protected function buyer(): BuyerProfile
    {
        /** @var User $user */
        $user = auth()->user();
        /** @var BuyerProfile $buyer */
        $buyer = $user->buyerProfile;

        return $buyer;
    }

    /**
     * @return Collection<int, BuyerAddress>
     */
    protected function addresses(): Collection
    {
        return $this->buyer()->addresses()->with('country')->orderByDesc('is_default')->orderByDesc('id')->get();
    }

    /**
     * Single source of truth for "is the buyer eligible to reach the
     * Stripe-driven card step right now (or about to be, on this very
     * response)" -- render(), addAddress(), and pay()'s own
     * $protectCardForm all read this rather than repeating the condition
     * (pay() never needs $isFree: it's never legitimately called against
     * a free request in the first place).
     *
     * NOT the same thing as the Payment Element actually being mounted in
     * the browser -- that's a separate, later, buyer-driven step (see
     * checkout.blade.php's Alpine `cardMounted`/proceedToPayment()): this
     * only gates whether the card step is *reachable* (stripe active, not
     * a free request, and a shipping address already chosen).
     */
    protected function cardStepReady(bool $isFree): bool
    {
        return $this->isStripeGateway() && ! $isFree && $this->selectedAddressId !== null;
    }

    /**
     * Each method's fee for this request, keyed by method value. DHL is
     * priced for the selected address (the real DHL rate will depend on
     * it), so it stays null until one is selected.
     *
     * @return array<string, int|null>
     */
    protected function shippingFees(): array
    {
        $partRequest = PartRequest::findOrFail($this->partRequestId);
        $fees = app(ShippingFeeService::class);

        $address = $this->selectedAddressId === null
            ? null
            : $this->buyer()->addresses()->find($this->selectedAddressId);

        if ($address === null) {
            return [ShippingMethod::Standard->value => $fees->regularFee($partRequest), ShippingMethod::Dhl->value => null];
        }

        return $fees->feesFor($partRequest, $address);
    }

    public function render(): View
    {
        // Fetched separately from the main query below, and never selected
        // onto the $partRequest passed to the view -- same discipline as
        // RequestDetail: a raw internal FK to a vendor_response row has no
        // reason to ever reach the buyer's browser.
        // hasPricedQuote() is CheckoutAction's own rule: a selected
        // presented quote, or the admin's reference-URL price (which has
        // no selected response at all).
        $eligibility = PartRequest::query()
            ->select(['id', 'status', 'selected_response_id', 'is_url_sourced', 'buyer_price', 'shipping_fee'])
            ->findOrFail($this->partRequestId);
        $isEligible = $eligibility->status === RequestStatus::Quoted
            && $eligibility->hasPricedQuote()
            && $eligibility->shipping_fee !== null;

        // Explicit column allowlist -- cost_price, applied_rate,
        // applied_min_fee, and selected_response_id are deliberately
        // absent, same discipline as RequestDetail. buyer_price and
        // shipping_fee (already fixed by SelectQuoteAction) are the only
        // price columns a buyer is ever allowed to see.
        $partRequest = PartRequest::query()
            ->select([
                'id', 'request_code', 'part_name', 'status', 'buyer_price', 'shipping_fee', 'shipping_method', 'is_free',
                // The buyer's own snapshotted address -- shown read-only
                // on the resume form (it's fixed once checkout started).
                'shipping_recipient_name', 'shipping_postal_code', 'shipping_country',
                'shipping_state', 'shipping_city', 'shipping_address_line1', 'shipping_address_line2',
            ])
            ->findOrFail($this->partRequestId);

        $isStripeGateway = $this->isStripeGateway();

        // An abandoned Stripe checkout the buyer can finish: a cheap DB
        // check only -- whether Stripe still lets the intent be paid is
        // decided by resumePayment() when the card form asks for it.
        // ...and only if Stripe hasn't taken (or isn't taking) the money:
        // a payment in flight shows "confirming" instead, an amount
        // mismatch shows the contact-us note (never a card form).
        $paymentConfirming = $this->reconciliation === PaymentReconciliation::Processing->value;
        $canResumePayment = $isStripeGateway
            && $partRequest->hasResumablePayment()
            && ! in_array($this->reconciliation, [PaymentReconciliation::Processing->value, PaymentReconciliation::AmountMismatch->value], true);

        // The order-summary item: the chosen option's first photo and
        // grade, as plain values -- never the VendorResponse itself, and
        // never its id (same isolation discipline as RequestDetail). A
        // reference-URL request has no selected response: no photo, no grade.
        $selectedResponse = $eligibility->selected_response_id === null
            ? null
            : VendorResponse::query()->select(['id', 'quality_rank'])->with('photos')->find($eligibility->selected_response_id);

        $shippingFees = $isEligible && ! $partRequest->is_free ? $this->shippingFees() : [];
        $chosenMethod = ShippingMethod::tryFrom($this->shippingMethod) ?? ShippingMethod::Standard;

        return view('livewire.buyer.checkout', [
            'partRequest' => $partRequest,
            'isEligible' => $isEligible,
            // Fee per method (null = not known yet: DHL needs an address),
            // and the fee/total for the buyer's current choice -- the
            // total is also what the pay button sends back as
            // $expectedTotal.
            'shippingFees' => $shippingFees,
            'chosenShippingFee' => $shippingFees[$chosenMethod->value] ?? null,
            'checkoutTotal' => isset($shippingFees[$chosenMethod->value]) ? $partRequest->buyer_price + $shippingFees[$chosenMethod->value] : null,
            'partThumbnail' => $selectedResponse?->photos->first()?->url(),
            'partRank' => $selectedResponse?->quality_rank,
            'addresses' => $this->addresses(),
            'countryOptions' => Country::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'isStripeGateway' => $isStripeGateway,
            'canResumePayment' => $canResumePayment,
            'paymentConfirming' => $paymentConfirming,
            // Everywhere the view needs to know whether the card step is
            // reachable (the address radios' binding mode, the form's
            // x-data, the card section itself, the submit button) reads
            // this one flag -- see cardStepReady()'s own docblock.
            'cardStepReady' => $this->cardStepReady($partRequest->is_free),
            // The publishable key, not the secret -- safe to expose
            // client-side by design (that's what "publishable" means).
            // Only actually used by the view when isStripeGateway is true.
            'stripePublishableKey' => config('services.stripe.key'),
        ])->title(__('buyer.checkout.title', ['code' => $partRequest->request_code]));
    }
}
