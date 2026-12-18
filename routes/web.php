<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\VendorInvoiceController;
use App\Livewire\Admin\BuyerDetail;
use App\Livewire\Admin\BuyerMaster;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\RequestBoard;
use App\Livewire\Admin\RequestDetail;
use App\Livewire\Admin\Settings;
use App\Livewire\Admin\VendorDetail;
use App\Livewire\Admin\VendorMaster;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\PasswordChange;
use App\Livewire\Auth\Register;
use App\Livewire\Buyer\AddressBook;
use App\Livewire\Buyer\Checkout;
use App\Livewire\Buyer\RequestDetail as BuyerRequestDetail;
use App\Livewire\Buyer\RequestForm;
use App\Livewire\Buyer\RequestList as BuyerRequestList;
use App\Livewire\Vendor\Inbox;
use App\Livewire\Vendor\RequestResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    // The site's front door is the login page: a guest at the base URL
    // goes straight there (it links on to buyer signup). Logging out
    // redirects to '/', so it lands here too.
    if (auth()->guest()) {
        return redirect()->route('login');
    }

    // A vendor's home is their inbox, not the generic landing page --
    // this runs after EnsureMustChangePassword (global web-group
    // middleware, so it already redirected away if that flag is set)
    // and doesn't touch the "act" gate at all, since viewing the inbox
    // has never required email verification (CLAUDE.md §14: unverified
    // users can log in and browse, just not act).
    //
    // Anything flashed for '/' (e.g. VerifyEmailController's "Your email
    // address has been verified.") would expire on this second redirect --
    // a flash lives for exactly one request -- so a vendor or admin would
    // land on their home page without it. reflash() carries it one more
    // hop, to where it's actually rendered. (A buyer's '/' renders the page
    // itself, so their flash never needed this.)
    if (auth()->check() && auth()->user()->isVendor()) {
        session()->reflash();

        return redirect()->route('vendor.inbox');
    }

    // Likewise, an admin's home is the dashboard.
    if (auth()->check() && auth()->user()->isAdmin()) {
        session()->reflash();

        return redirect()->route('admin.dashboard');
    }

    return view('welcome');
});

Route::get('/login', Login::class)
    ->middleware('guest')
    ->name('login');
Route::post('/login', [AuthenticatedSessionController::class, 'store'])
    ->middleware('guest');
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::get('/register', Register::class)
    ->middleware('guest')
    ->name('register');

Route::get('/password/change', PasswordChange::class)
    ->middleware('auth')
    ->name('password.change');

Route::get('/email/verify/{id}/{hash}', VerifyEmailController::class)
    ->middleware(['auth', 'signed', 'throttle:6,1'])
    ->name('verification.verify');
Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
    ->middleware(['auth', 'throttle:6,1'])
    ->name('verification.send');

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', Dashboard::class)->name('dashboard');
    Route::get('/vendors', VendorMaster::class)->name('vendors.index');
    Route::get('/vendors/{vendorProfile}', VendorDetail::class)->name('vendors.show');
    Route::get('/buyers', BuyerMaster::class)->name('buyers.index');
    Route::get('/buyers/{buyerProfile}', BuyerDetail::class)->name('buyers.show');
    Route::get('/settings', Settings::class)->name('settings');
    Route::get('/requests', RequestBoard::class)->name('requests.index');
    Route::get('/requests/{partRequest}', RequestDetail::class)->name('requests.show');
    Route::get('/requests/{partRequest}/vendor-invoice', VendorInvoiceController::class)->name('requests.vendor-invoice');
    Route::get('/requests/{partRequest}/receipt', ReceiptController::class)->name('requests.receipt');
});

Route::prefix('buyer')->name('buyer.')->middleware(['auth', 'buyer'])->group(function () {
    Route::get('/requests/new', RequestForm::class)->name('requests.create');
    Route::get('/requests', BuyerRequestList::class)->name('requests.index');
    Route::get('/requests/{partRequest}', BuyerRequestDetail::class)->name('requests.show');
    Route::get('/requests/{partRequest}/checkout', Checkout::class)->name('requests.checkout');
    Route::get('/requests/{partRequest}/receipt', ReceiptController::class)->name('requests.receipt');
    Route::get('/addresses', AddressBook::class)->name('addresses.index');
});

Route::prefix('vendor')->name('vendor.')->middleware(['auth', 'vendor'])->group(function () {
    Route::get('/inbox', Inbox::class)->name('inbox');
    Route::get('/inbox/{partRequest}', RequestResponse::class)->name('inbox.show');
    Route::get('/inbox/{partRequest}/invoice', VendorInvoiceController::class)->name('inbox.invoice');
});

// Deliberately outside every auth/role middleware group above -- Stripe's
// server calls this directly, with no session and no CSRF token (see the
// exemption in bootstrap/app.php). The webhook's own signature check
// (StripeWebhookController) is what stands in for authentication here.
Route::post('/webhooks/stripe', StripeWebhookController::class)->name('webhooks.stripe');

// THROWAWAY: eyeball page for the shared UI components
// (resources/views/dev/ui.blade.php). Registered in the local environment
// only, so it never exists in production. Delete with the view.
if (app()->environment('local')) {
    Route::view('/_ui', 'dev.ui')->name('dev.ui');
}
