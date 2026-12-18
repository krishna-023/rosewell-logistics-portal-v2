<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\DriverLocation;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DriverAuthController extends Controller
{
    public function showLogin(): View
    {
        return view('driver.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }

        $user = $request->user();
        if (! $user?->isDriver() || ! $user->driverProfile?->active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw ValidationException::withMessages(['email' => 'This account is not an active Rosewell driver account.']);
        }

        $request->session()->regenerate();
        return redirect()->intended(route('driver.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        DriverLocation::query()->where('user_id', $request->user()?->id)->update([
            'sharing_enabled' => false,
            'latitude' => null,
            'longitude' => null,
            'accuracy' => null,
            'heading' => null,
            'speed' => null,
            'recorded_at' => null,
            'updated_at' => now(),
        ]);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('driver.login')->with('status', 'You have been signed out.');
    }
}
