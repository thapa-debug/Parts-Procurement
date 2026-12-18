<?php

use App\Actions\PresentQuoteAction;
use App\Enums\RequestStatus;
use App\Livewire\Admin\RequestDetail;
use App\Livewire\Buyer\RequestDetail as BuyerRequestDetail;
use App\Models\BuyerProfile;
use App\Models\PartRequest;
use App\Models\ResponsePhoto;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\VendorResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// The admin quote comparison shows each quote's photos as one small
// thumbnail + count (<x-photo-gallery compact>), so 3-4 quote columns fit
// side by side; clicking it opens that quote's full set in the lightbox.

/**
 * A vendor reply with $photoCount photos, each path carrying a unique
 * token so the test can tell whose photo is whose in the HTML.
 *
 * @return array{0: VendorResponse, 1: list<string>}
 */
function quoteWithPhotos(PartRequest $request, int $photoCount): array
{
    $response = VendorResponse::factory()->create([
        'part_request_id' => $request->id,
        'vendor_id' => VendorProfile::factory()->create()->id,
    ]);

    $tokens = [];
    for ($i = 1; $i <= $photoCount; $i++) { // not range(1, 0), which is [1, 0]
        $tokens[] = $token = 'photo'.Str::random(12);
        ResponsePhoto::factory()->create([
            'vendor_response_id' => $response->id,
            'disk' => 'public',
            'path' => "response-photos/{$token}.jpg",
        ]);
    }

    return [$response, $tokens];
}

/** @return list<string> each rendered gallery's own markup, in column order */
function galleries(string $html): array
{
    $parts = preg_split('/(?=<div\s+data-photo-gallery=)/', $html);
    array_shift($parts); // what came before the first gallery

    return $parts;
}

it('shows each quote column a compact thumbnail with a photo count, not the tall gallery', function () {
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $photoCounts = [3, 1, 0, 2];
    foreach ($photoCounts as $count) {
        quoteWithPhotos($request, $count);
    }

    $html = Livewire::actingAs(User::factory()->admin()->create())
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->html();

    expect(substr_count($html, 'data-photo-gallery="compact"'))->toBe(4)
        ->and(substr_count($html, 'data-photo-gallery="full"'))->toBe(0)
        // One clickable thumbnail per quote that has photos.
        ->and(substr_count($html, 'data-photo-thumbnail'))->toBe(3)
        ->and($html)->toContain('3 photos')
        ->and($html)->toMatch('/\b1 photo\s*</')
        ->and($html)->toContain('2 photos')
        ->and($html)->toContain(__('app.photo_gallery.no_photos'))
        // The tall carousel (h-48 / sm:h-64 frame + thumbnail strip) is gone.
        ->and($html)->not->toContain('sm:h-64')
        // Narrow enough for 3-4 columns side by side (layout measured in the browser).
        ->and(substr_count($html, 'w-[13.5rem] min-w-[13.5rem]'))->toBe(4);
});

it('opens a quote\'s full photo set from its thumbnail -- every photo, and only that quote\'s', function () {
    $request = PartRequest::factory()->create(['status' => RequestStatus::VendorInquiry]);
    $sets = [];
    foreach ([4, 2, 3] as $count) {
        [, $tokens] = quoteWithPhotos($request, $count);
        $sets[] = $tokens;
    }

    $html = Livewire::actingAs(User::factory()->admin()->create())
        ->test(RequestDetail::class, ['partRequest' => $request])
        ->html();

    $galleries = galleries($html);
    expect($galleries)->toHaveCount(3);

    foreach ($galleries as $gallery) {
        // The thumbnail opens the lightbox at the first photo...
        expect($gallery)->toContain('x-on:click="open(0)"');

        // ...whose photo list is exactly one quote's whole set.
        $owners = array_keys(array_filter($sets, fn (array $tokens) => str_contains($gallery, $tokens[0])));
        expect($owners)->toHaveCount(1);
        $own = $sets[$owners[0]];

        foreach ($own as $token) {
            expect(str_contains($gallery, $token))->toBeTrue("missing {$token} from its own gallery");
        }
        foreach ($sets as $i => $others) {
            if ($i !== $owners[0]) {
                foreach ($others as $token) {
                    expect(str_contains($gallery, $token))->toBeFalse("another quote's {$token} leaked into this gallery");
                }
            }
        }
        expect($gallery)->toContain(trans_choice('app.photo_gallery.count', count($own), ['count' => count($own)]));
    }
});

it('leaves the buyer\'s quote options on the full gallery', function () {
    $owner = User::factory()->buyer()->create();
    $profile = BuyerProfile::factory()->for($owner)->create();
    $request = PartRequest::factory()->for($profile, 'buyer')->create(['status' => RequestStatus::VendorInquiry]);
    [$response] = quoteWithPhotos($request, 2);
    app(PresentQuoteAction::class)->execute($request, $response);

    $html = Livewire::actingAs($owner)
        ->test(BuyerRequestDetail::class, ['partRequest' => $request->fresh()])
        ->html();

    expect($html)->toContain('data-photo-gallery="full"')
        ->and($html)->not->toContain('data-photo-gallery="compact"');
});
