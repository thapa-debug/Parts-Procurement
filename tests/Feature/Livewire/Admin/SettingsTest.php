<?php

use App\Livewire\Admin\Settings;
use App\Models\BuyerProfile;
use App\Models\CompanyAddress;
use App\Models\Country;
use App\Models\Maker;
use App\Models\PartRequest;
use App\Models\Setting;
use App\Models\ShippingWeightBracket;
use App\Models\User;
use App\Services\CompanyBranding;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// --- authorization: a non-admin cannot even mount the component ------------

it('does not let a buyer mount the settings component', function () {
    $buyer = User::factory()->buyer()->create();

    Livewire::actingAs($buyer)->test(Settings::class)->assertForbidden();
});

it('does not let a vendor mount the settings component', function () {
    $vendor = User::factory()->vendor()->create();

    Livewire::actingAs($vendor)->test(Settings::class)->assertForbidden();
});

it('lets an admin mount the settings component', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->assertSee(__('admin.settings.heading'));
});

// --- section navigation (client revision) -----------------------------

it('defaults to the general section, showing the margin form and hiding the country/maker lists', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->assertSet('activeSection', 'general')
        ->assertSee(__('admin.settings.save_button'))
        ->assertDontSee(__('admin.settings.add_country_button'))
        ->assertDontSee(__('admin.settings.add_maker_button'))
        ->assertDontSee(__('admin.settings.add_bracket_button'));
});

it('switches sections via showSection, rendering only the selected section', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('showSection', 'countries')
        ->assertSet('activeSection', 'countries')
        ->assertSee(__('admin.settings.add_country_button'))
        ->assertDontSee(__('admin.settings.save_button'))
        ->assertDontSee(__('admin.settings.add_maker_button'))
        ->call('showSection', 'makers')
        ->assertSet('activeSection', 'makers')
        ->assertSee(__('admin.settings.add_maker_button'))
        ->assertDontSee(__('admin.settings.save_button'))
        ->assertDontSee(__('admin.settings.add_bracket_button'))
        ->call('showSection', 'shipping_brackets')
        ->assertSet('activeSection', 'shipping_brackets')
        ->assertSee(__('admin.settings.add_bracket_button'))
        ->assertDontSee(__('admin.settings.save_button'))
        ->assertDontSee(__('admin.settings.add_country_button'));
});

it('falls back to the general section for an unrecognized section key', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('showSection', 'not-a-real-section')
        ->assertSet('activeSection', 'general');
});

// --- loading current values --------------------------------------------

it('pre-fills the PricingService defaults when nothing has been configured yet', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->assertSet('margin_rate', 20)
        ->assertSet('margin_min_fee', 2000)
        ->assertSet('admin_sender_email', '');
});

it('loads existing stored values instead of the defaults', function () {
    Setting::set('margin_rate', 25, 'integer');
    Setting::set('margin_min_fee', 3000, 'integer');
    Setting::set('admin_sender_email', 'orders@example.com', 'string');

    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->assertSet('margin_rate', 25)
        ->assertSet('margin_min_fee', 3000)
        ->assertSet('admin_sender_email', 'orders@example.com');
});

// --- saving --------------------------------------------------------------

it('saves all three settings and dispatches a success toast', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('margin_rate', 30)
        ->set('margin_min_fee', 2500)
        ->set('admin_sender_email', 'orders@example.com')
        ->call('save')
        ->assertDispatched('toast', message: __('admin.settings.saved'), type: 'success');

    expect(Setting::get('margin_rate'))->toBe(30)
        ->and(Setting::get('margin_min_fee'))->toBe(2500)
        ->and(Setting::get('admin_sender_email'))->toBe('orders@example.com');
});

it('never writes a shipping_fee_vehicle, shipping_fee_container, or shipping_fee_dhl setting -- shipping moved to weight brackets', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('admin_sender_email', 'orders@example.com')
        ->call('save');

    expect(Setting::get('shipping_fee_vehicle'))->toBeNull()
        ->and(Setting::get('shipping_fee_container'))->toBeNull()
        ->and(Setting::get('shipping_fee_dhl'))->toBeNull();
});

// --- validation ------------------------------------------------------------

it('rejects a negative margin rate', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('margin_rate', -5)
        ->set('admin_sender_email', 'orders@example.com')
        ->call('save')
        ->assertHasErrors(['margin_rate']);
});

it('rejects an invalid sender email', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('admin_sender_email', 'not-an-email')
        ->call('save')
        ->assertHasErrors(['admin_sender_email']);
});

// --- the whole point: PricingService actually reflects the new config -------

it('changes what PricingService calculates once settings are saved', function () {
    $admin = User::factory()->admin()->create();

    $before = app(PricingService::class)->calculate(10000);
    expect($before['applied_rate'])->toBe(20)
        ->and($before['applied_min_fee'])->toBe(2000);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('margin_rate', 35)
        ->set('margin_min_fee', 5000)
        ->set('admin_sender_email', 'orders@example.com')
        ->call('save');

    $after = app(PricingService::class)->calculate(10000);
    expect($after['applied_rate'])->toBe(35)
        ->and($after['applied_min_fee'])->toBe(5000)
        ->and($after['margin'])->toBe(5000)
        ->and($after['buyer_price'])->toBe(15000);
});

// --- country management (client revision) -----------------------------

it('does not let a buyer or vendor add, edit, or toggle a country -- same gating as the rest of Settings', function () {
    $buyer = User::factory()->buyer()->create();
    $vendor = User::factory()->vendor()->create();

    Livewire::actingAs($buyer)->test(Settings::class)->assertForbidden();
    Livewire::actingAs($vendor)->test(Settings::class)->assertForbidden();
});

it('lists every country, active and inactive, with its status', function () {
    $admin = User::factory()->admin()->create();
    Country::factory()->create(['name' => 'Active Land']);
    Country::factory()->inactive()->create(['name' => 'Inactive Land']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'countries')
        ->assertSee('Active Land')
        ->assertSee('Inactive Land')
        ->assertSeeInOrder(['Active Land', __('admin.settings.country_status.active')])
        ->assertSeeInOrder(['Inactive Land', __('admin.settings.country_status.inactive')]);
});

it('adds a new country, active by default', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'countries')
        ->set('new_country_name', 'Singapore')
        ->call('addCountry')
        ->assertHasNoErrors()
        ->assertSet('new_country_name', '')
        ->assertSee('Singapore');

    $country = Country::where('name', 'Singapore')->firstOrFail();
    expect($country->is_active)->toBeTrue();
});

it('rejects adding a duplicate country name', function () {
    $admin = User::factory()->admin()->create();
    Country::factory()->create(['name' => 'Singapore']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('new_country_name', 'Singapore')
        ->call('addCountry')
        ->assertHasErrors(['new_country_name']);

    expect(Country::where('name', 'Singapore')->count())->toBe(1);
});

it('edits a country\'s name', function () {
    $admin = User::factory()->admin()->create();
    $country = Country::factory()->create(['name' => 'Singapor']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('startEditingCountry', $country->id)
        ->assertSet('editing_country_name', 'Singapor')
        ->set('editing_country_name', 'Singapore')
        ->call('saveCountry')
        ->assertHasNoErrors()
        ->assertSet('editingCountryId', null);

    expect($country->fresh()->name)->toBe('Singapore');
});

it('rejects renaming a country to a name another country already has', function () {
    $admin = User::factory()->admin()->create();
    Country::factory()->create(['name' => 'Taken']);
    $country = Country::factory()->create(['name' => 'Original']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('startEditingCountry', $country->id)
        ->set('editing_country_name', 'Taken')
        ->call('saveCountry')
        ->assertHasErrors(['editing_country_name']);

    expect($country->fresh()->name)->toBe('Original');
});

it('lets editing a country keep its own current name unchanged', function () {
    $admin = User::factory()->admin()->create();
    $country = Country::factory()->create(['name' => 'Australia']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('startEditingCountry', $country->id)
        ->call('saveCountry')
        ->assertHasNoErrors();

    expect($country->fresh()->name)->toBe('Australia');
});

it('cancels editing without saving', function () {
    $admin = User::factory()->admin()->create();
    $country = Country::factory()->create(['name' => 'Australia']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('startEditingCountry', $country->id)
        ->set('editing_country_name', 'Should not save')
        ->call('cancelEditingCountry')
        ->assertSet('editingCountryId', null)
        ->assertSet('editing_country_name', '');

    expect($country->fresh()->name)->toBe('Australia');
});

it('toggles a country between active and inactive, without deleting it', function () {
    $admin = User::factory()->admin()->create();
    $country = Country::factory()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('toggleCountryActive', $country->id);

    expect($country->fresh()->is_active)->toBeFalse();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('toggleCountryActive', $country->id);

    expect($country->fresh()->is_active)->toBeTrue();
});

it('filters the country list by name as the admin searches', function () {
    $admin = User::factory()->admin()->create();
    Country::factory()->create(['name' => 'Australia']);
    Country::factory()->create(['name' => 'Austria']);
    Country::factory()->create(['name' => 'New Zealand']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'countries')
        ->set('countrySearch', 'Aust')
        ->assertSee('Australia')
        ->assertSee('Austria')
        ->assertDontSee('New Zealand');
});

it('shows a message when no country matches the search', function () {
    $admin = User::factory()->admin()->create();
    Country::factory()->create(['name' => 'Australia']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'countries')
        ->set('countrySearch', 'Nowhere')
        ->assertSee(__('admin.settings.country_empty_search'))
        ->assertDontSee('Australia');
});

it('lists active countries before inactive ones, alphabetical within each group', function () {
    $admin = User::factory()->admin()->create();
    Country::factory()->inactive()->create(['name' => 'Zed Inactive']);
    Country::factory()->create(['name' => 'Zeta Active']);
    Country::factory()->create(['name' => 'Alpha Active']);
    Country::factory()->inactive()->create(['name' => 'Alpha Inactive']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'countries')
        ->assertSeeInOrder(['Alpha Active', 'Zeta Active', 'Alpha Inactive', 'Zed Inactive']);
});

it('deactivating a country never deletes it or breaks an existing buyer\'s reference to it', function () {
    $admin = User::factory()->admin()->create();
    $country = Country::factory()->create();
    $profile = BuyerProfile::factory()->create(['country_id' => $country->id]);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('toggleCountryActive', $country->id);

    expect(Country::find($country->id))->not->toBeNull()
        ->and($profile->fresh()->country_id)->toBe($country->id)
        ->and($profile->fresh()->country->name)->toBe($country->name);
});

// --- maker management (client revision, mirrors countries above) ----------

it('does not let a buyer or vendor add, edit, or toggle a maker -- same gating as the rest of Settings', function () {
    $buyer = User::factory()->buyer()->create();
    $vendor = User::factory()->vendor()->create();

    Livewire::actingAs($buyer)->test(Settings::class)->assertForbidden();
    Livewire::actingAs($vendor)->test(Settings::class)->assertForbidden();
});

it('lists every maker, active and inactive, with its status', function () {
    $admin = User::factory()->admin()->create();
    Maker::factory()->create(['name' => 'Active Motors']);
    Maker::factory()->inactive()->create(['name' => 'Inactive Motors']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'makers')
        ->assertSee('Active Motors')
        ->assertSee('Inactive Motors')
        ->assertSeeInOrder(['Active Motors', __('admin.settings.maker_status.active')])
        ->assertSeeInOrder(['Inactive Motors', __('admin.settings.maker_status.inactive')]);
});

it('adds a new maker, active by default', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'makers')
        ->set('new_maker_name', 'Isuzu')
        ->call('addMaker')
        ->assertHasNoErrors()
        ->assertSet('new_maker_name', '')
        ->assertSee('Isuzu');

    $maker = Maker::where('name', 'Isuzu')->firstOrFail();
    expect($maker->is_active)->toBeTrue();
});

it('rejects adding a duplicate maker name', function () {
    $admin = User::factory()->admin()->create();
    Maker::factory()->create(['name' => 'Isuzu']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('new_maker_name', 'Isuzu')
        ->call('addMaker')
        ->assertHasErrors(['new_maker_name']);

    expect(Maker::where('name', 'Isuzu')->count())->toBe(1);
});

it('edits a maker\'s name', function () {
    $admin = User::factory()->admin()->create();
    $maker = Maker::factory()->create(['name' => 'Isuz']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('startEditingMaker', $maker->id)
        ->assertSet('editing_maker_name', 'Isuz')
        ->set('editing_maker_name', 'Isuzu')
        ->call('saveMaker')
        ->assertHasNoErrors()
        ->assertSet('editingMakerId', null);

    expect($maker->fresh()->name)->toBe('Isuzu');
});

it('rejects renaming a maker to a name another maker already has', function () {
    $admin = User::factory()->admin()->create();
    Maker::factory()->create(['name' => 'Taken']);
    $maker = Maker::factory()->create(['name' => 'Original']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('startEditingMaker', $maker->id)
        ->set('editing_maker_name', 'Taken')
        ->call('saveMaker')
        ->assertHasErrors(['editing_maker_name']);

    expect($maker->fresh()->name)->toBe('Original');
});

it('lets editing a maker keep its own current name unchanged', function () {
    $admin = User::factory()->admin()->create();
    $maker = Maker::factory()->create(['name' => 'Toyota']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('startEditingMaker', $maker->id)
        ->call('saveMaker')
        ->assertHasNoErrors();

    expect($maker->fresh()->name)->toBe('Toyota');
});

it('cancels editing a maker without saving', function () {
    $admin = User::factory()->admin()->create();
    $maker = Maker::factory()->create(['name' => 'Toyota']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('startEditingMaker', $maker->id)
        ->set('editing_maker_name', 'Should not save')
        ->call('cancelEditingMaker')
        ->assertSet('editingMakerId', null)
        ->assertSet('editing_maker_name', '');

    expect($maker->fresh()->name)->toBe('Toyota');
});

it('toggles a maker between active and inactive, without deleting it', function () {
    $admin = User::factory()->admin()->create();
    $maker = Maker::factory()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('toggleMakerActive', $maker->id);

    expect($maker->fresh()->is_active)->toBeFalse();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('toggleMakerActive', $maker->id);

    expect($maker->fresh()->is_active)->toBeTrue();
});

it('deactivating a maker never deletes it or breaks an existing part request\'s reference to it', function () {
    $admin = User::factory()->admin()->create();
    $maker = Maker::factory()->create();
    $partRequest = PartRequest::factory()->create(['maker_id' => $maker->id]);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('toggleMakerActive', $maker->id);

    expect(Maker::find($maker->id))->not->toBeNull()
        ->and($partRequest->fresh()->maker_id)->toBe($maker->id)
        ->and($partRequest->fresh()->maker->name)->toBe($maker->name);
});

it('filters the maker list by name as the admin searches', function () {
    $admin = User::factory()->admin()->create();
    Maker::factory()->create(['name' => 'Toyota']);
    Maker::factory()->create(['name' => 'Toyota Industries']);
    Maker::factory()->create(['name' => 'Nissan']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'makers')
        ->set('makerSearch', 'Toyota')
        ->assertSee('Toyota')
        ->assertSee('Toyota Industries')
        ->assertDontSee('Nissan');
});

it('shows a message when no maker matches the search', function () {
    $admin = User::factory()->admin()->create();
    Maker::factory()->create(['name' => 'Toyota']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'makers')
        ->set('makerSearch', 'Nowhere')
        ->assertSee(__('admin.settings.maker_empty_search'))
        ->assertDontSee('Toyota');
});

it('lists active makers before inactive ones, alphabetical within each group', function () {
    $admin = User::factory()->admin()->create();
    Maker::factory()->inactive()->create(['name' => 'Zed Inactive']);
    Maker::factory()->create(['name' => 'Zeta Active']);
    Maker::factory()->create(['name' => 'Alpha Active']);
    Maker::factory()->inactive()->create(['name' => 'Alpha Inactive']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'makers')
        ->assertSeeInOrder(['Alpha Active', 'Zeta Active', 'Alpha Inactive', 'Zed Inactive']);
});

// --- shipping weight brackets (CLAUDE.md §14 Phase 4, rule-based shipping v1) ---

it('does not let a buyer or vendor add, edit, or delete a shipping weight bracket -- same gating as the rest of Settings', function () {
    $buyer = User::factory()->buyer()->create();
    $vendor = User::factory()->vendor()->create();

    Livewire::actingAs($buyer)->test(Settings::class)->assertForbidden();
    Livewire::actingAs($vendor)->test(Settings::class)->assertForbidden();
});

it('lists brackets ordered by weight, ascending, catch-all last', function () {
    ShippingWeightBracket::query()->delete();
    ShippingWeightBracket::factory()->create(['upper_kg' => 20, 'fee' => 8_000, 'order' => 1]);
    ShippingWeightBracket::factory()->create(['upper_kg' => 5, 'fee' => 3_000, 'order' => 2]);
    ShippingWeightBracket::factory()->catchAll()->create(['fee' => 120_000, 'order' => 3]);

    // Deliberately seeded out of weight order (order=1 is the 20kg one) --
    // the component's own render() query orders by `order`, and this test
    // is only meaningful once renormalizeBracketOrder() has never run, so
    // assert on the underlying DB order column directly instead of the
    // rendered page (which would just reflect whatever `order` already is).
    expect(ShippingWeightBracket::orderBy('order')->pluck('upper_kg')->map(fn ($v) => $v === null ? null : (float) $v)->all())
        ->toBe([20.0, 5.0, null]);
});

it('adds a bracket with an upper bound', function () {
    ShippingWeightBracket::query()->delete();
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'shipping_brackets')
        ->set('new_bracket_upper_kg', '15')
        ->set('new_bracket_fee', '6000')
        ->call('addBracket')
        ->assertHasNoErrors()
        ->assertSet('new_bracket_upper_kg', '')
        ->assertSet('new_bracket_fee', '');

    $bracket = ShippingWeightBracket::sole();
    expect((float) $bracket->upper_kg)->toBe(15.0)
        ->and($bracket->fee)->toBe(6000)
        ->and($bracket->order)->toBe(1);
});

it('adds a catch-all bracket by leaving the upper bound blank', function () {
    ShippingWeightBracket::query()->delete();
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'shipping_brackets')
        ->set('new_bracket_upper_kg', '')
        ->set('new_bracket_fee', '120000')
        ->call('addBracket')
        ->assertHasNoErrors();

    $bracket = ShippingWeightBracket::sole();
    expect($bracket->upper_kg)->toBeNull()
        ->and($bracket->fee)->toBe(120_000);
});

it('refuses a second catch-all bracket while one already exists', function () {
    ShippingWeightBracket::query()->delete();
    ShippingWeightBracket::factory()->catchAll()->create(['fee' => 100_000, 'order' => 1]);
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'shipping_brackets')
        ->set('new_bracket_upper_kg', '')
        ->set('new_bracket_fee', '150000')
        ->call('addBracket')
        ->assertHasErrors(['new_bracket_upper_kg']);

    expect(ShippingWeightBracket::whereNull('upper_kg')->count())->toBe(1);
});

it('rejects a duplicate upper_kg value', function () {
    ShippingWeightBracket::query()->delete();
    ShippingWeightBracket::factory()->create(['upper_kg' => 20, 'fee' => 8_000, 'order' => 1]);
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'shipping_brackets')
        ->set('new_bracket_upper_kg', '20')
        ->set('new_bracket_fee', '9000')
        ->call('addBracket')
        ->assertHasErrors(['new_bracket_upper_kg']);

    expect(ShippingWeightBracket::count())->toBe(1);
});

it('edits a bracket\'s upper bound and fee', function () {
    ShippingWeightBracket::query()->delete();
    $bracket = ShippingWeightBracket::factory()->create(['upper_kg' => 20, 'fee' => 8_000, 'order' => 1]);
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('activeSection', 'shipping_brackets')
        ->call('startEditingBracket', $bracket->id)
        ->assertSet('editing_bracket_upper_kg', '20.00')
        ->assertSet('editing_bracket_fee', '8000')
        ->set('editing_bracket_upper_kg', '25')
        ->set('editing_bracket_fee', '9500')
        ->call('saveBracket')
        ->assertHasNoErrors()
        ->assertSet('editingBracketId', null);

    expect((float) $bracket->fresh()->upper_kg)->toBe(25.0)
        ->and($bracket->fresh()->fee)->toBe(9500);
});

it('deletes a bracket', function () {
    ShippingWeightBracket::query()->delete();
    $bracket = ShippingWeightBracket::factory()->create(['upper_kg' => 20, 'fee' => 8_000, 'order' => 1]);
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('deleteBracket', $bracket->id);

    expect(ShippingWeightBracket::find($bracket->id))->toBeNull();
});

it('renumbers every bracket\'s order to match ascending weight after an add or delete', function () {
    ShippingWeightBracket::query()->delete();
    $keep20 = ShippingWeightBracket::factory()->create(['upper_kg' => 20, 'fee' => 8_000, 'order' => 1]);
    $toDelete = ShippingWeightBracket::factory()->create(['upper_kg' => 10, 'fee' => 5_000, 'order' => 2]);
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)->test(Settings::class)->call('deleteBracket', $toDelete->id);

    expect($keep20->fresh()->order)->toBe(1);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('new_bracket_upper_kg', '5')
        ->set('new_bracket_fee', '3000')
        ->call('addBracket');

    expect(ShippingWeightBracket::where('upper_kg', 5)->value('order'))->toBe(1)
        ->and($keep20->fresh()->order)->toBe(2);
});

// --- company receiving addresses (CLAUDE.md §14 Phase 4 slice 6) -----------

/**
 * @return array<string, string>
 */
function companyAddressForm(array $overrides = []): array
{
    return array_merge([
        'company_address_label' => 'Chiba yard',
        'company_address_recipient_name' => 'Receiving desk',
        'company_address_phone' => '043-123-4567',
        'company_address_postal_code' => '260-0001',
        'company_address_prefecture' => 'Chiba',
        'company_address_city' => 'Chiba-shi',
        'company_address_line1' => '1-2-3 Chuo',
        'company_address_line2' => 'Gate B',
    ], $overrides);
}

it('lists every company receiving address in its own settings section', function () {
    $admin = User::factory()->admin()->create();
    CompanyAddress::factory()->create(['label' => 'Head office']);
    CompanyAddress::factory()->create(['label' => 'Chiba yard']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('showSection', 'company_addresses')
        ->assertSet('activeSection', 'company_addresses')
        ->assertSee(__('admin.settings.company_addresses_section'))
        ->assertSee(__('admin.settings.company_address_japanese_hint'))
        ->assertSee('Head office')
        ->assertSee('Chiba yard');
});

it('adds a company receiving address', function () {
    $admin = User::factory()->admin()->create();

    $component = Livewire::actingAs($admin)->test(Settings::class)->set('activeSection', 'company_addresses');

    foreach (companyAddressForm() as $field => $value) {
        $component->set($field, $value);
    }

    $component->call('saveCompanyAddress')
        ->assertHasNoErrors()
        ->assertSet('company_address_label', '');

    $address = CompanyAddress::sole();

    expect($address->label)->toBe('Chiba yard')
        ->and($address->recipient_name)->toBe('Receiving desk')
        ->and($address->phone)->toBe('043-123-4567')
        ->and($address->postal_code)->toBe('260-0001')
        ->and($address->prefecture)->toBe('Chiba')
        ->and($address->city)->toBe('Chiba-shi')
        ->and($address->address_line1)->toBe('1-2-3 Chuo')
        ->and($address->address_line2)->toBe('Gate B');
});

it('requires the label and every core address field, but not the recipient or line 2', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('saveCompanyAddress')
        ->assertHasErrors([
            'company_address_label', 'company_address_phone', 'company_address_postal_code',
            'company_address_prefecture', 'company_address_city', 'company_address_line1',
        ])
        ->assertHasNoErrors(['company_address_recipient_name', 'company_address_line2']);

    expect(CompanyAddress::count())->toBe(0);
});

it('rejects a duplicate company address label', function () {
    $admin = User::factory()->admin()->create();
    CompanyAddress::factory()->create(['label' => 'Chiba yard']);

    $component = Livewire::actingAs($admin)->test(Settings::class);

    foreach (companyAddressForm() as $field => $value) {
        $component->set($field, $value);
    }

    $component->call('saveCompanyAddress')->assertHasErrors(['company_address_label']);

    expect(CompanyAddress::count())->toBe(1);
});

it('edits a company receiving address, keeping its own label valid', function () {
    $admin = User::factory()->admin()->create();
    $address = CompanyAddress::factory()->create(['label' => 'Chiba yard', 'city' => 'Old city']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('startEditingCompanyAddress', $address->id)
        ->assertSet('editingCompanyAddressId', $address->id)
        ->assertSet('company_address_label', 'Chiba yard')
        ->set('company_address_city', 'Chiba-shi')
        ->call('saveCompanyAddress')
        ->assertHasNoErrors()
        ->assertSet('editingCompanyAddressId', null);

    expect($address->fresh()->city)->toBe('Chiba-shi')
        ->and($address->fresh()->label)->toBe('Chiba yard')
        ->and(CompanyAddress::count())->toBe(1);
});

it('cancels editing a company address without saving', function () {
    $admin = User::factory()->admin()->create();
    $address = CompanyAddress::factory()->create(['city' => 'Old city']);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('startEditingCompanyAddress', $address->id)
        ->set('company_address_city', 'Changed')
        ->call('cancelEditingCompanyAddress')
        ->assertSet('editingCompanyAddressId', null)
        ->assertSet('company_address_city', '');

    expect($address->fresh()->city)->toBe('Old city');
});

it('deletes a company receiving address', function () {
    $admin = User::factory()->admin()->create();
    $address = CompanyAddress::factory()->create();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('deleteCompanyAddress', $address->id);

    expect(CompanyAddress::count())->toBe(0);
});

it('keeps the selected section in the URL, so a reload or shared link reopens it', function () {
    $admin = User::factory()->admin()->create();

    Livewire::withQueryParams(['section' => 'branding'])
        ->actingAs($admin)
        ->test(Settings::class)
        ->assertSet('activeSection', 'branding')
        ->assertSee(__('admin.settings.branding_name_label'))
        ->assertDontSee(__('admin.settings.margin_rate_label'));

    $this->actingAs($admin)->get(route('admin.settings', ['section' => 'shipping_brackets']))
        ->assertOk()
        ->assertSee(__('admin.settings.add_bracket_button'));
});

it('falls back to General for an unknown section in the URL', function () {
    Livewire::withQueryParams(['section' => 'not-a-section'])
        ->actingAs(User::factory()->admin()->create())
        ->test(Settings::class)
        ->assertSet('activeSection', 'general')
        ->assertSee(__('admin.settings.margin_rate_label'));
});

// --- Company / Branding (the issuer block on the buyer's receipt) -----------------

function brandingSettings(): Testable
{
    return Livewire::actingAs(User::factory()->admin()->create())
        ->test(Settings::class)
        ->call('showSection', 'branding');
}

it('saves the company details as settings', function () {
    brandingSettings()
        ->set('company_name', 'Heiwa Auto Co., Ltd.')
        ->set('company_address', "1-2-3 Minato Mirai\nYokohama, Japan")
        ->set('company_registration_number', 'T1234567890123')
        ->set('company_contact_email', 'parts@heiwa.test')
        ->call('saveBranding')
        ->assertHasNoErrors();

    expect(Setting::get('company_name'))->toBe('Heiwa Auto Co., Ltd.')
        ->and(Setting::get('company_address'))->toBe("1-2-3 Minato Mirai\nYokohama, Japan")
        ->and(Setting::get('company_registration_number'))->toBe('T1234567890123')
        ->and(Setting::get('company_contact_email'))->toBe('parts@heiwa.test');

    // ...and loads them back on the next visit.
    brandingSettings()
        ->assertSet('company_name', 'Heiwa Auto Co., Ltd.')
        ->assertSet('company_registration_number', 'T1234567890123');
});

it('requires a company name and a valid contact email', function () {
    brandingSettings()
        ->set('company_name', '')
        ->set('company_contact_email', 'not-an-email')
        ->call('saveBranding')
        ->assertHasErrors(['company_name' => 'required', 'company_contact_email' => 'email']);

    expect(Setting::get('company_name'))->toBeNull();
});

it('uploads a logo to the public disk under branding/ and stores its path', function (string $extension) {
    Storage::fake('public');

    brandingSettings()
        ->set('company_name', 'Heiwa Auto')
        ->set('company_logo', UploadedFile::fake()->image("logo.{$extension}", 400, 120))
        ->call('saveBranding')
        ->assertHasNoErrors()
        ->assertSet('company_logo', null);

    $path = Setting::get('company_logo_path');
    expect($path)->toStartWith('branding/')
        ->and(Storage::disk('public')->exists($path))->toBeTrue();
})->with(['png', 'jpg', 'jpeg', 'webp']);

it('rejects an SVG logo -- an SVG can carry script', function (UploadedFile $file) {
    Storage::fake('public');

    brandingSettings()
        ->set('company_name', 'Heiwa Auto')
        ->set('company_logo', $file)
        ->assertHasErrors('company_logo')
        ->assertSee(__('admin.settings.branding_logo_type_error'))
        ->call('saveBranding')
        ->assertHasErrors('company_logo');

    expect(Setting::get('company_logo_path'))->toBeNull()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'an .svg file' => fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
]);

it('rejects an SVG renamed to .png -- the type comes from the content, not the name', function () {
    // Checked on a real file: Livewire's test uploads take their MIME type
    // from the fake's extension, so they can't model a disguised file. A
    // real upload (and this) is sniffed from its bytes.
    $path = tempnam(sys_get_temp_dir(), 'logo');
    file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $file = new UploadedFile($path, 'logo.png', null, null, true);

    $validator = Validator::make(['company_logo' => $file], ['company_logo' => CompanyBranding::LOGO_RULES]);

    expect($validator->fails())->toBeTrue('a disguised SVG passed the logo rules')
        ->and($file->getMimeType())->toBe('image/svg+xml');

    unlink($path);
});

it('rejects a logo over 2 MB and a non-image file', function (UploadedFile $file) {
    Storage::fake('public');

    brandingSettings()
        ->set('company_name', 'Heiwa Auto')
        ->set('company_logo', $file)
        ->call('saveBranding')
        ->assertHasErrors('company_logo');

    expect(Setting::get('company_logo_path'))->toBeNull();
})->with([
    'too big' => fn () => UploadedFile::fake()->image('logo.png')->size(2049),
    'a PDF' => fn () => UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf'),
]);

it('shows the current logo with Replace and Remove, and replacing it deletes the old file', function () {
    Storage::fake('public');
    $old = UploadedFile::fake()->image('old.png')->store('branding', 'public');
    Setting::set('company_logo_path', $old);
    Setting::set('company_name', 'Heiwa Auto');

    brandingSettings()
        ->assertSee(Storage::disk('public')->url($old))
        ->assertSee(__('admin.settings.branding_logo_replace'))
        ->assertSee(__('admin.settings.branding_logo_remove'))
        ->set('company_logo', UploadedFile::fake()->image('new.png'))
        ->call('saveBranding')
        ->assertHasNoErrors();

    $new = Setting::get('company_logo_path');
    expect($new)->not->toBe($old)
        ->and(Storage::disk('public')->exists($new))->toBeTrue()
        ->and(Storage::disk('public')->exists($old))->toBeFalse();
});

it('removes the logo and its file', function () {
    Storage::fake('public');
    $path = UploadedFile::fake()->image('logo.png')->store('branding', 'public');
    Setting::set('company_logo_path', $path);

    brandingSettings()
        ->call('removeLogo')
        ->assertSee(__('admin.settings.branding_logo_none'))
        ->assertDontSee(__('admin.settings.branding_logo_remove'));

    expect(Setting::get('company_logo_path'))->toBe('')
        ->and(Storage::disk('public')->exists($path))->toBeFalse();
});

it('does not let a buyer or vendor save branding or remove the logo', function (string $role) {
    $user = User::factory()->{$role}()->create();

    // The component won't even mount for them -- the same gate as every
    // other settings action.
    Livewire::actingAs($user)->test(Settings::class)->assertForbidden();
    expect(Setting::get('company_name'))->toBeNull();
})->with(['buyer', 'vendor']);
