<?php

use App\Enums\DeliveryMethod;
use App\Enums\LeadTime;
use App\Enums\QualityRank;
use App\Enums\RequestStatus;
use App\Livewire\Vendor\RequestResponse;
use App\Models\BuyerProfile;
use App\Models\PartRequest;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\S3DoesntSupportMultipleFileUploads;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// --- authorization -----------------------------------------------------

it('does not let a buyer, admin, or uninvited vendor mount the response form', function () {
    $buyer = User::factory()->buyer()->create();
    $admin = User::factory()->admin()->create();
    $uninvitedVendorUser = User::factory()->vendor()->create();
    VendorProfile::factory()->for($uninvitedVendorUser)->create();

    $request = PartRequest::factory()->create();

    Livewire::actingAs($buyer)->test(RequestResponse::class, ['partRequest' => $request])->assertForbidden();
    Livewire::actingAs($admin)->test(RequestResponse::class, ['partRequest' => $request])->assertForbidden();
    Livewire::actingAs($uninvitedVendorUser)->test(RequestResponse::class, ['partRequest' => $request])->assertForbidden();
});

it('lets the invited vendor mount and see the request details', function () {
    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create(['part_name' => 'Front bumper assembly']);
    $request->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSee($request->request_code)
        ->assertSee('Front bumper assembly');
});

// --- act gate -------------------------------------------------------------

it('blocks an unverified vendor from seeing the response form', function () {
    $vendorUser = User::factory()->vendor()->unverified()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create();
    $request->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSee(__('vendor.request_response.blocked.unverified_heading'))
        ->assertDontSee(__('vendor.request_response.submit_button'));
});

// --- submitting a quote -----------------------------------------------------

it('submits a quote with multiple photos, added one at a time, and shows a confirmation', function () {
    // Pin the disk regardless of the developer's own local FILESYSTEM_DISK
    // override (CONVENTIONS.md "Local dev without S3").
    config(['filesystems.default' => 's3']);
    Storage::fake('s3');

    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create();
    $request->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    // Each ->set() call below passes a single UploadedFile (never an array)
    // -- Livewire's test harness maps that to $isMultiple = false, exactly
    // mirroring both what a real single-file input does AND what the
    // Blade view's Alpine `selectPhotos()` handler does in the browser:
    // it calls $wire.$upload() once per file from the native multi-select
    // dialog's FileList, sequentially, never $wire.$uploadMultiple(). That's
    // what keeps this S3-safe: if the accumulation pattern ever regressed
    // to reporting more than one file per call, this would throw Livewire's
    // own S3DoesntSupportMultipleFileUploads here, since the disk is pinned
    // to 's3' above. See the dedicated regression test below for the
    // explicit "an array still throws" guard.
    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->set('cost_price', '45000')
        ->set('quality_rank', QualityRank::A->value)
        ->set('lead_time', LeadTime::Within1Week->value)
        ->set('comment', 'Clean, no damage.')
        ->set('weight_kg', '3.5')
        ->set('length_cm', '40')
        ->set('width_cm', '25')
        ->set('height_cm', '15')
        ->set('photos', UploadedFile::fake()->image('bumper-front.jpg'))
        ->set('photos', UploadedFile::fake()->image('bumper-side.jpg'))
        ->assertSet('photos', fn ($photos) => count($photos) === 2)
        ->call('sendResponse')
        ->assertSet('submitted', true)
        ->assertHasNoErrors()
        ->assertDispatched('toast', message: __('vendor.request_response.submitted_quote', [
            'price' => '45,000',
            'rank' => 'A',
            'lead_time' => __('enums.lead_time.'.LeadTime::Within1Week->value),
        ]), type: 'success');

    $response = VendorResponse::sole();

    expect($response->part_request_id)->toBe($request->id)
        ->and($response->vendor_id)->toBe($vendorProfile->id)
        ->and($response->cost_price)->toBe(45000)
        ->and($response->weight_kg)->toBe('3.50')
        ->and($response->length_cm)->toBe('40.00')
        ->and($response->width_cm)->toBe('25.00')
        ->and($response->height_cm)->toBe('15.00')
        ->and($response->photos)->toHaveCount(2);
});

it('rejects a batched multi-file upload outright under S3, guarding against ever reintroducing `multiple`', function () {
    // Regression guard: if the Blade view's file input ever regains the
    // `multiple` HTML attribute bound via wire:model (Livewire's native,
    // batched upload path) -- or the Alpine handler is ever changed to
    // call $wire.$uploadMultiple() instead of looping $wire.$upload() --
    // this is exactly the failure it would hit in production. Passing an
    // array to set() here reproduces that: Livewire's own testing harness
    // (Testable::set()) maps "value is an array of UploadedFile" to
    // $isMultiple = true, the same signal a real `multiple` input sends.
    config(['filesystems.default' => 's3']);
    Storage::fake('s3');

    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create();
    $request->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    $attempt = fn () => Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->set('photos', [
            UploadedFile::fake()->image('a.jpg'),
            UploadedFile::fake()->image('b.jpg'),
        ]);

    expect($attempt)->toThrow(S3DoesntSupportMultipleFileUploads::class);
});

it('caps photos at the configured max and lets the vendor remove one before submitting', function () {
    config(['filesystems.default' => 's3']);
    Storage::fake('s3');

    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create();
    $request->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    $max = config('vendor.max_response_photos');
    $component = Livewire::actingAs($vendorUser)->test(RequestResponse::class, ['partRequest' => $request]);

    foreach (range(1, $max + 1) as $i) {
        $component->set('photos', UploadedFile::fake()->image("photo-{$i}.jpg"));
    }

    $component
        ->assertSet('photos', fn ($photos) => count($photos) === $max)
        ->assertHasErrors('photos');

    $component->call('removePhoto', 0)
        ->assertSet('photos', fn ($photos) => count($photos) === $max - 1)
        ->assertHasNoErrors('photos');
});

it('respects a custom configured max-photos value', function () {
    config(['vendor.max_response_photos' => 3, 'filesystems.default' => 's3']);
    Storage::fake('s3');

    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create();
    $request->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    $component = Livewire::actingAs($vendorUser)->test(RequestResponse::class, ['partRequest' => $request]);

    foreach (range(1, 4) as $i) {
        $component->set('photos', UploadedFile::fake()->image("photo-{$i}.jpg"));
    }

    $component
        ->assertSet('photos', fn ($photos) => count($photos) === 3)
        ->assertHasErrors('photos')
        ->assertSee(__('vendor.request_response.max_photos_error', ['max' => 3]));
});

it('rejects a quote missing required fields', function () {
    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create();
    $request->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->call('sendResponse')
        ->assertHasErrors([
            'cost_price', 'quality_rank', 'lead_time',
            'weight_kg', 'length_cm', 'width_cm', 'height_cm', 'photos',
        ])
        ->assertHasNoErrors('comment');

    expect(VendorResponse::count())->toBe(0);
});

it('accepts a quote with no condition notes -- comment is optional, unlike weight/dimensions', function () {
    config(['filesystems.default' => 's3']);
    Storage::fake('s3');

    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create();
    $request->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->set('cost_price', '45000')
        ->set('quality_rank', QualityRank::A->value)
        ->set('lead_time', LeadTime::Within1Week->value)
        ->set('weight_kg', '3.5')
        ->set('length_cm', '40')
        ->set('width_cm', '25')
        ->set('height_cm', '15')
        ->set('photos', UploadedFile::fake()->image('bumper.jpg'))
        ->call('sendResponse')
        ->assertHasNoErrors()
        ->assertSet('submitted', true);

    expect(VendorResponse::sole()->comment)->toBeNull();
});

it('rejects non-numeric weight and dimensions on a real quote', function () {
    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create();
    $request->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->set('weight_kg', 'heavy')
        ->set('length_cm', 'long')
        ->set('width_cm', 'wide')
        ->set('height_cm', 'tall')
        ->call('sendResponse')
        ->assertHasErrors(['weight_kg', 'length_cm', 'width_cm', 'height_cm']);

    expect(VendorResponse::count())->toBe(0);
});

// --- one-tap no stock ----------------------------------------------------

it('submits a one-tap no-stock reply and shows a confirmation', function () {
    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create();
    $request->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->call('sendNoStock')
        ->assertSet('submitted', true)
        ->assertSee(__('vendor.request_response.submitted_no_stock'))
        ->assertDispatched('toast', message: __('vendor.request_response.submitted_no_stock'), type: 'success');

    $response = VendorResponse::sole();

    expect($response->is_no_stock)->toBeTrue()
        ->and($response->cost_price)->toBeNull()
        ->and($response->weight_kg)->toBeNull()
        ->and($response->length_cm)->toBeNull()
        ->and($response->width_cm)->toBeNull()
        ->and($response->height_cm)->toBeNull();
});

it('never requires weight or dimensions for a no-stock reply, even if left blank', function () {
    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create();
    $request->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSet('weight_kg', '')
        ->assertSet('length_cm', '')
        ->assertSet('width_cm', '')
        ->assertSet('height_cm', '')
        ->call('sendNoStock')
        ->assertHasNoErrors()
        ->assertSet('submitted', true);

    expect(VendorResponse::sole()->is_no_stock)->toBeTrue();
});

// --- already responded -----------------------------------------------------

it('shows the submitted summary instead of the form once already responded', function () {
    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create();
    $request->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);
    VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => $vendorProfile->id,
        'cost_price' => 30000,
        'quality_rank' => QualityRank::S,
        'lead_time' => LeadTime::Within2Days,
    ]);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertDontSee(__('vendor.request_response.submit_button'))
        ->assertSee('30,000');
});

// --- isolation -----------------------------------------------------------

it('never shows the buyer\'s identity or another vendor\'s response', function () {
    $buyerUser = User::factory()->buyer()->create();
    $buyerProfile = BuyerProfile::factory()->for($buyerUser)->create(['company_name' => 'Secret Buyer Co']);
    $request = PartRequest::factory()->for($buyerProfile, 'buyer')->create();

    $vendorAUser = User::factory()->vendor()->create();
    $vendorAProfile = VendorProfile::factory()->for($vendorAUser)->create();
    $vendorBUser = User::factory()->vendor()->create();
    $vendorBProfile = VendorProfile::factory()->for($vendorBUser)->create();

    $request->vendors()->attach([$vendorAProfile->id, $vendorBProfile->id], ['invited_at' => now()]);

    VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => $vendorAProfile->id,
        'cost_price' => 99999,
        'comment' => 'Vendor A secret comment',
    ]);

    Livewire::actingAs($vendorBUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertDontSee('Secret Buyer Co')
        ->assertDontSee('99,999')
        ->assertDontSee('Vendor A secret comment')
        ->assertSee(__('vendor.request_response.submit_button'));
});

// --- confirmed order: company receiving address (CLAUDE.md §14 Phase 4 slice 6)

it('shows the confirmed vendor where to deliver the part', function () {
    [$request, $confirmedUser] = confirmedOrderWithTwoVendors();

    Livewire::actingAs($confirmedUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSee(__('vendor.request_response.delivery_section'))
        ->assertSee('Chiba yard')
        ->assertSee('Receiving desk')
        ->assertSee('043-123-4567')
        ->assertSee('260-0001')
        ->assertSee('Chiba-shi')
        ->assertSee('1-2-3 Chuo');
});

it('never shows the delivery address to another invited vendor who was not confirmed', function () {
    [$request, , $otherUser] = confirmedOrderWithTwoVendors();

    Livewire::actingAs($otherUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertDontSee(__('vendor.request_response.delivery_section'))
        ->assertDontSee('Chiba yard')
        ->assertDontSee('1-2-3 Chuo');
});

it('never shows the confirmed vendor the buyer\'s identity or shipping address -- isolation (CLAUDE.md §4)', function () {
    [$request, $confirmedUser] = confirmedOrderWithTwoVendors();

    $component = Livewire::actingAs($confirmedUser)->test(RequestResponse::class, ['partRequest' => $request]);

    // Rendered HTML AND the Livewire snapshot -- not just what the view
    // happens to print today.
    expect($component->html())->not->toContain('Secret Buyer Co')
        ->and($component->html())->not->toContain('Buyer Recipient Person')
        ->and($component->html())->not->toContain('42 Buyer Street')
        ->and(json_encode($component->snapshot))->not->toContain('Secret Buyer Co')
        ->and(json_encode($component->snapshot))->not->toContain('42 Buyer Street')
        ->and(json_encode($component->snapshot))->not->toContain('Chiba yard');
});

it('does not show a delivery section before the order is confirmed', function () {
    $vendorUser = User::factory()->vendor()->create();
    $vendor = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create(['status' => RequestStatus::Paid]);
    $request->vendors()->attach($vendor->id, ['invited_at' => now()]);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertDontSee(__('vendor.request_response.delivery_section'))
        ->assertDontSee(__('vendor.request_response.confirmed_heading'));
});

// --- confirmed order: prominent status + next steps ------------------------------

it('shows the confirmed vendor a prominent confirmed status with the next steps', function () {
    [$request, $confirmedUser] = confirmedOrderWithTwoVendors();
    $myPrice = VendorResponse::query()->where('part_request_id', $request->id)
        ->where('vendor_id', $confirmedUser->vendorProfile->id)->value('cost_price');

    Livewire::actingAs($confirmedUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSeeInOrder([
            __('vendor.request_response.confirmed_badge'),
            __('vendor.request_response.confirmed_heading'),
            __('vendor.request_response.delivery_section'),
            'Chiba yard',
            __('vendor.request_response.next_steps_heading'),
        ])
        ->assertSee(__('vendor.request_response.next_step_invoice', ['price' => number_format($myPrice)]))
        ->assertSee(__('vendor.request_response.next_step_reference', ['request_code' => $request->request_code]));
});

it('tells the confirmed vendor how to get the part there, from their own delivery method', function (DeliveryMethod $method) {
    [$request, $confirmedUser] = confirmedOrderWithTwoVendors($method);

    Livewire::actingAs($confirmedUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSee(__('vendor.request_response.next_step_deliver.'.$method->value));
})->with([DeliveryMethod::Carry, DeliveryMethod::Deliver, DeliveryMethod::Both]);

it('never shows the confirmed status to another invited vendor', function () {
    [$request, , $otherUser] = confirmedOrderWithTwoVendors();

    Livewire::actingAs($otherUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertDontSee(__('vendor.request_response.confirmed_badge'))
        ->assertDontSee(__('vendor.request_response.confirmed_heading'))
        ->assertDontSee(__('vendor.request_response.next_steps_heading'));
});

// --- layout (VendorQuoteEN board) -----------------------------------------------

function invitedVendorAndRequest(array $requestAttributes = []): array
{
    $vendorUser = User::factory()->vendor()->create();
    $vendorProfile = VendorProfile::factory()->for($vendorUser)->create();
    $request = PartRequest::factory()->create($requestAttributes);
    $request->vendors()->attach($vendorProfile->id, ['invited_at' => now()]);

    return [$request, $vendorUser, $vendorProfile];
}

it('shows "Create quote" with grade cards bound to quality_rank, the photo helper and the note box before replying', function () {
    [$request, $vendorUser] = invitedVendorAndRequest(['memo' => 'Please check the mounting tabs.']);

    $component = Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSee(__('vendor.request_response.heading_create'))
        ->assertDontSee(__('vendor.request_response.heading_replied'))
        ->assertSee(__('vendor.request_response.note_box_label'))
        ->assertSee('Please check the mounting tabs.')
        ->assertSee(__('vendor.request_response.photos_help', ['max' => config('vendor.max_response_photos')]))
        ->assertSee(__('vendor.request_response.no_stock_button'));

    foreach (QualityRank::cases() as $rank) {
        $component->assertSeeHtml('type="radio" wire:model="quality_rank" value="'.$rank->value.'"')
            ->assertSee(__('ui.rank.'.$rank->value));
    }
});

it('switches to "Your quote" with the price, grade and lead time once replied -- and drops the form and no-stock card', function () {
    [$request, $vendorUser, $vendorProfile] = invitedVendorAndRequest();
    VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => $vendorProfile->id,
        'cost_price' => 23_500,
        'quality_rank' => QualityRank::B,
        'lead_time' => LeadTime::Within1Week,
    ]);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSee(__('vendor.request_response.heading_replied'))
        ->assertSee('¥23,500')
        ->assertSee(__('ui.rank.b'))
        ->assertSee(__('enums.lead_time.within_1_week'))
        ->assertDontSee(__('vendor.request_response.submit_button'))
        ->assertDontSee(__('vendor.request_response.no_stock_button'));
});

it('shows no note box when the request has no note', function () {
    [$request, $vendorUser] = invitedVendorAndRequest(['memo' => null]);

    Livewire::actingAs($vendorUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertDontSee(__('vendor.request_response.note_box_label'));
});

it('drops the "we will contact you if selected" line once the order is confirmed to this vendor', function () {
    [$request, $confirmedUser, $otherUser] = confirmedOrderWithTwoVendors();

    Livewire::actingAs($confirmedUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertDontSee(__('vendor.request_response.submitted_help'));

    Livewire::actingAs($otherUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSee(__('vendor.request_response.submitted_help'));
});

it('offers "Copy address" on the confirmed vendor\'s delivery address, and only there', function () {
    [$request, $confirmedUser, $otherUser] = confirmedOrderWithTwoVendors();

    Livewire::actingAs($confirmedUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertSeeInOrder([__('vendor.request_response.delivery_section'), __('vendor.request_response.copy_address'), 'Chiba yard']);

    Livewire::actingAs($otherUser)
        ->test(RequestResponse::class, ['partRequest' => $request])
        ->assertDontSee(__('vendor.request_response.copy_address'));
});
