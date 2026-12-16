<?php

namespace App\Livewire\Auth;

use App\Actions\RegisterBuyerAction;
use App\Models\Country;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Uses the split-screen auth layout (layouts/auth), the pair of the login
 * page, with the brand panel's numbered "how it works" steps.
 */
#[Layout('components.layouts.auth')]
class Register extends Component
{
    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $company_name = '';

    public string $country_id = '';

    public string $phone = '';

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'company_name' => ['required', 'string', 'max:255'],
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')->where('is_active', true)],
            'phone' => ['required', 'string', 'max:255'],
        ];
    }

    public function register(RegisterBuyerAction $action): void
    {
        $validated = $this->validate();

        $result = $action->execute(
            $validated['name'],
            $validated['email'],
            $validated['password'],
            $validated['company_name'],
            (int) $validated['country_id'],
            $validated['phone'],
        );

        Auth::login($result['user']);

        $this->redirect('/');
    }

    public function render(): View
    {
        return view('livewire.auth.register', [
            'activeCountries' => Country::query()->active()->orderBy('name')->get(),
        ])->title(__('auth.register.title'))
            ->layoutData(['brandList' => 'steps']);
    }
}
