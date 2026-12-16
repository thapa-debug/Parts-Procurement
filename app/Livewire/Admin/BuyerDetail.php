<?php

namespace App\Livewire\Admin;

use App\Actions\ApproveBuyerAction;
use App\Models\BuyerProfile;
use App\Models\Country;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

class BuyerDetail extends Component
{
    public BuyerProfile $buyerProfile;

    public string $company_name = '';

    public string $phone = '';

    public string $country_id = '';

    public function mount(BuyerProfile $buyerProfile): void
    {
        // Gated on 'update', not 'view' -- see VendorDetail for why.
        $this->authorize('update', $buyerProfile);

        $this->buyerProfile = $buyerProfile;
        $this->company_name = $buyerProfile->company_name;
        $this->phone = $buyerProfile->phone;
        $this->country_id = (string) $buyerProfile->country_id;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],
            // Not restricted to active countries, unlike CreateBuyerRequest:
            // this buyer may already be assigned a country the admin has
            // since deactivated, and resubmitting the form unchanged (e.g.
            // to save a phone-number edit) must not fail just because that
            // selection is no longer offered for *new* picks.
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')],
        ];
    }

    public function save(): void
    {
        $this->authorize('update', $this->buyerProfile);

        $validated = $this->validate();
        $validated['country_id'] = (int) $validated['country_id'];

        $this->buyerProfile->update($validated);

        $this->dispatch('toast', message: __('admin.profile_edit.saved'), type: 'success');
    }

    /**
     * The detail-page entry point for approving a pending buyer -- the
     * admin's "new buyer registered" email links to this page. Same
     * ApproveBuyerAction and 'approve' policy as BuyerMaster::approveBuyer();
     * this only adds a second place to trigger it.
     *
     * Already approved (e.g. a double click, or approved from the list in
     * another tab): a no-op, so the original approver/date and the buyer's
     * single "you're approved" email are never repeated.
     */
    public function approve(ApproveBuyerAction $action): void
    {
        $this->authorize('approve', $this->buyerProfile);

        if ($this->buyerProfile->fresh()?->isApproved()) {
            $this->buyerProfile->refresh();

            return;
        }

        /** @var User $admin */
        $admin = auth()->user();

        $this->buyerProfile = $action->execute($this->buyerProfile, $admin);

        $this->dispatch('toast', message: __('admin.buyer_detail.approval.approved_toast'), type: 'success');
    }

    public function render(): View
    {
        /** @var User $user */
        $user = $this->buyerProfile->user;

        // Active countries, plus this buyer's own current country even if
        // it's since been deactivated -- otherwise the <select> would have
        // no matching <option> for their real, unchanged value and render
        // as if nothing were selected, misleading the admin into thinking
        // it needs to be re-picked.
        $countryOptions = Country::query()
            ->where('is_active', true)
            ->orWhere('id', $this->buyerProfile->country_id)
            ->orderBy('name')
            ->pluck('name', 'id');

        return view('livewire.admin.buyer-detail', [
            'fields' => [
                ['name' => 'company_name', 'label' => __('admin.buyer_master.create_form.company_name_label'), 'required' => true, 'placeholder' => __('admin.buyer_master.create_form.company_name_placeholder')],
                ['name' => 'phone', 'label' => __('admin.buyer_master.create_form.phone_label'), 'required' => true, 'placeholder' => __('admin.buyer_master.create_form.phone_placeholder')],
                ['name' => 'country_id', 'label' => __('admin.buyer_master.create_form.country_label'), 'required' => true, 'type' => 'select', 'options' => $countryOptions, 'placeholderOption' => __('admin.buyer_master.create_form.country_placeholder_option')],
            ],
            'accountFields' => [
                ['label' => __('admin.profile_edit.name_label'), 'value' => $user->name],
                ['label' => __('admin.profile_edit.email_label'), 'value' => $user->email],
                ['label' => __('admin.buyer_master.table.member_code'), 'value' => $this->buyerProfile->member_code],
            ],
        ])->title($this->buyerProfile->company_name);
    }
}
