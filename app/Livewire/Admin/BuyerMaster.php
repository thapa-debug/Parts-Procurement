<?php

namespace App\Livewire\Admin;

use App\Actions\ApproveBuyerAction;
use App\Actions\CreateBuyerAction;
use App\Actions\ResetTemporaryPasswordAction;
use App\Http\Requests\CreateBuyerRequest;
use App\Models\BuyerProfile;
use App\Models\Country;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Mirrors VendorMaster's shape exactly, minus suspend/resume -- buyer_profiles
 * has no status column (CLAUDE.md §7), so there's nothing to toggle.
 */
class BuyerMaster extends Component
{
    use WithPagination;

    public string $search = '';

    /**
     * Quick filter so the admin can spot who's waiting at a glance,
     * instead of hunting through every row's Approval badge. In the URL
     * (?pending=1), so the dashboard's approvals queue can link straight
     * to it.
     */
    #[Url(as: 'pending', except: false)]
    public bool $pendingOnly = false;

    public bool $showCreateForm = false;

    public string $name = '';

    public string $email = '';

    public string $company_name = '';

    public string $country_id = '';

    public string $phone = '';

    /**
     * Defaults to checked -- "activate now" is the common case for a buyer
     * the admin is deliberately creating (CLAUDE.md §14).
     */
    public bool $approve_immediately = true;

    public ?string $revealedPassword = null;

    public ?string $revealedForCompany = null;

    /**
     * @var 'created'|'reset'|null
     */
    public ?string $revealedContext = null;

    /**
     * Set only alongside a fresh creation, so the reveal modal can tell the
     * admin a verification email already went out. Null on a password
     * reset -- that doesn't touch verification state.
     */
    public ?string $revealedVerificationEmail = null;

    public function mount(): void
    {
        $this->authorize('viewAny', BuyerProfile::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return (new CreateBuyerRequest)->rules();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPendingOnly(): void
    {
        $this->resetPage();
    }

    public function openCreateForm(): void
    {
        $this->authorize('create', BuyerProfile::class);

        $this->reset(['name', 'email', 'company_name', 'country_id', 'phone']);
        $this->approve_immediately = true;
        $this->resetErrorBag();
        $this->showCreateForm = true;
    }

    public function cancelCreateForm(): void
    {
        $this->showCreateForm = false;
    }

    public function createBuyer(CreateBuyerAction $action): void
    {
        $this->authorize('create', BuyerProfile::class);

        $validated = $this->validate();

        /** @var User $admin */
        $admin = auth()->user();

        $result = $action->execute(
            $validated['name'],
            $validated['email'],
            $validated['company_name'],
            (int) $validated['country_id'],
            $validated['phone'],
            $admin,
            $validated['approve_immediately'],
        );

        $this->showCreateForm = false;
        $this->revealedPassword = $result['temporary_password'];
        $this->revealedForCompany = $result['buyer_profile']->company_name;
        $this->revealedContext = 'created';
        $this->revealedVerificationEmail = $result['user']->email;
    }

    public function resetPassword(BuyerProfile $buyerProfile, ResetTemporaryPasswordAction $action): void
    {
        $this->authorize('update', $buyerProfile);

        /** @var User $user */
        $user = $buyerProfile->user;

        $result = $action->execute($user);

        $this->revealedPassword = $result['temporary_password'];
        $this->revealedForCompany = $buyerProfile->company_name;
        $this->revealedContext = 'reset';
        $this->revealedVerificationEmail = null;
    }

    public function dismissReveal(): void
    {
        $this->revealedPassword = null;
        $this->revealedForCompany = null;
        $this->revealedContext = null;
        $this->revealedVerificationEmail = null;
    }

    /**
     * See VendorMaster::resendVerification() for why this doesn't reuse the
     * verification.send route.
     */
    public function resendVerification(BuyerProfile $buyerProfile): void
    {
        $this->authorize('update', $buyerProfile);

        /** @var User $user */
        $user = $buyerProfile->user;

        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }
    }

    /**
     * Approves a self-registered buyer still sitting in the pending queue
     * (CLAUDE.md §14). Admin-created buyers are usually already approved
     * at creation (CreateBuyerAction) unless the admin unchecked "Approve
     * immediately", so this covers both origins of a pending row.
     */
    public function approveBuyer(BuyerProfile $buyerProfile, ApproveBuyerAction $action): void
    {
        $this->authorize('approve', $buyerProfile);

        /** @var User $admin */
        $admin = auth()->user();

        $action->execute($buyerProfile, $admin);
    }

    /**
     * @return Collection<int, Country>
     */
    protected function activeCountries(): Collection
    {
        return Country::query()->active()->orderBy('name')->get();
    }

    /**
     * @return LengthAwarePaginator<int, BuyerProfile>
     */
    protected function buyers(): LengthAwarePaginator
    {
        return BuyerProfile::query()
            ->with('user')
            ->when($this->pendingOnly, fn ($query) => $query->pendingApproval())
            ->when($this->search, function ($query) {
                $query->where(function ($query) {
                    $query->where('company_name', 'like', "%{$this->search}%")
                        ->orWhere('member_code', 'like', "%{$this->search}%")
                        ->orWhereHas('user', function ($query) {
                            $query->where('name', 'like', "%{$this->search}%")
                                ->orWhere('email', 'like', "%{$this->search}%");
                        });
                });
            })
            ->latest()
            ->paginate(10);
    }

    public function render(): View
    {
        return view('livewire.admin.buyer-master', [
            'buyers' => $this->buyers(),
            'activeCountries' => $this->activeCountries(),
        ])->title(__('admin.buyer_master.title'))
            // Wide container for this data-dense table (layouts/app.blade.php).
            ->layoutData(['wide' => true]);
    }
}
