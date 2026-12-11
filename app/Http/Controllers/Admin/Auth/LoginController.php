<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminLoginRequest;
use App\Models\User;
use App\Support\AdminPasswordPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function showLoginForm(): View
    {
        return view('admin.auth.login', [
            'passwordPolicy' => AdminPasswordPolicy::clientConfig(),
        ]);
    }

    public function login(AdminLoginRequest $request): RedirectResponse
    {
        $credentials = $request->validated();
        $throttleKey = Str::transliterate($credentials['email'] . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        $existingUser = User::where('email', $credentials['email'])->first();

        if ($existingUser && $existingUser->isLockedOut()) {
            $minutes = (int) ceil($existingUser->lockoutRemainingSeconds() / 60);
            throw ValidationException::withMessages([
                'email' => "Account is temporarily locked due to multiple failed login attempts. Try again in {$minutes} minute(s).",
            ]);
        }

        $remember = $request->boolean('remember');

        if (! Auth::attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
            'is_active' => true,
        ], $remember)) {
            RateLimiter::hit($throttleKey, 60);

            if ($existingUser) {
                $existingUser->recordFailedLogin();
            }

            throw ValidationException::withMessages([
                'email' => 'Invalid email address or password.',
            ]);
        }

        $user = Auth::user();
        if (! $user || ! $user->canAccessAdminPanel()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'This account is not authorized to access the admin panel.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $user->clearFailedLogins();

        if ($user->isStallHandler()) {
            $request->session()->forget(['active_stall_event_id', 'stall_select_redirect']);

            $intended = (string) $request->session()->get('url.intended', '');
            $intendedPath = $intended !== '' ? (string) parse_url($intended, PHP_URL_PATH) : '';
            if ($intendedPath === '' || preg_match('#/admin/dashboard/?$#', $intendedPath) || preg_match('#/admin/?$#', $intendedPath)) {
                $request->session()->forget('url.intended');
            }

            $activeIds = $user->accessibleEventIds(true);
            $assignedIds = $user->accessibleEventIds(false);
            $defaultEventId = $activeIds[0] ?? ($assignedIds[0] ?? null);

            if ($defaultEventId !== null) {
                $request->session()->put('active_stall_event_id', $defaultEventId);
            }

            return redirect()->intended(route('admin.stall.counter'))
                ->with('success', 'Welcome back, ' . $user->name . '!');
        }

        return redirect()->intended(route('admin.dashboard'))
            ->with('success', 'Welcome back, ' . $user->name . '!');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')
            ->with('success', 'You have been securely logged out.');
    }
}
