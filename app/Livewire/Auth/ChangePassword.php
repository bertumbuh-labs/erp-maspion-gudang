<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Ganti password')]
class ChangePassword extends Component
{
    public string $current_password = '';

    public string $new_password = '';

    public string $new_password_confirmation = '';

    public function save(): void
    {
        $this->validate([
            'current_password' => ['required', 'current_password'],
            'new_password' => [
                'required',
                'confirmed:new_password_confirmation',
                'different:current_password',
                Password::min((int) config('erp.password.min_length'))->letters()->numbers(),
            ],
        ]);

        $user = Auth::user();

        $user->forceFill([
            'password' => $this->new_password,
            'must_change_password' => false,
        ])->save();

        session()->regenerate();

        session()->flash('status', 'Password disimpan.');

        $this->redirectRoute('dashboard');
    }

    public function render()
    {
        return view('livewire.auth.change-password', [
            'forced' => (bool) Auth::user()->must_change_password,
        ]);
    }
}
