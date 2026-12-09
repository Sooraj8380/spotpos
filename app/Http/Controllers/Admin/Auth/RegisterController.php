<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminRegisterRequest;
use App\Models\User;
use App\Support\AdminPasswordPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function __construct()
    {
        // Prevent unauthenticated self-registration if routes are ever re-enabled.
        $this->middleware(['auth', 'admin']);
    }

    public function showRegistrationForm(): View
    {
        return view('admin.auth.register', [
            'passwordPolicy' => AdminPasswordPolicy::clientConfig(),
        ]);
    }

    public function register(AdminRegisterRequest $request): RedirectResponse
    {
        $throttleKey = 'admin-register|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'email' => "Too many registration attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        RateLimiter::hit($throttleKey, 60);
        $validated = $request->validated();

        $user = DB::transaction(function () use ($validated): User {
            return User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'password' => Hash::make($validated['password']),
                'password_changed_at' => now(),
                'role' => 'admin',
                'is_admin' => true,
                'is_active' => true,
                'last_login_at' => now(),
                'failed_login_attempts' => 0,
            ]);
        });

        RateLimiter::clear($throttleKey);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('admin.dashboard')
            ->with('success', 'Admin account created successfully. Welcome, ' . $user->name . '!');
    }
}

