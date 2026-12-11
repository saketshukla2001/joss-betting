<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function show()
    {
        if (Auth::check()) {
            return redirect()->route($this->homeRoute(Auth::user()));
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string'],
        ]);

        $login = trim($credentials['username']);
        $user = filter_var($login, FILTER_VALIDATE_EMAIL)
            ? User::where('email', $login)->first()
            : User::whereRaw('LOWER(username) = ?', [strtolower($login)])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'username' => 'These credentials do not match our records.',
            ]);
        }

        Auth::login($user, $request->boolean('remember'));

        $request->session()->regenerate();
        $user = Auth::user();

        if (! $user->isActive()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'username' => 'Your account has been blocked. Please contact support.',
            ]);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        LoginLog::create([
            'user_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ]);

        return redirect()->to($this->intendedFor($user, $request) ?? route($this->homeRoute($user)));
    }

    /**
     * A guest who opened the storefront first leaves "/" as the intended URL.
     * An admin must not be dropped on the public website because of that, so an
     * intended URL is only honoured when it points inside the caller's own panel.
     */
    private function intendedFor(User $user, Request $request): ?string
    {
        $intended = $request->session()->pull('url.intended');

        if (! is_string($intended) || trim($intended) === '') {
            return null;
        }

        $path = parse_url($intended, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';

        // "/" is only the storefront entry point; it is not a destination.
        if ($path === '/') {
            return null;
        }

        if ($user->isAdmin()) {
            return str_starts_with($path, '/admin') ? $intended : null;
        }

        if ($user->isMasterPanelUser()) {
            return str_starts_with($path, '/agent') ? $intended : null;
        }

        // A client may browse the storefront, but never the staff panels.
        return str_starts_with($path, '/admin') || str_starts_with($path, '/agent') ? null : $intended;
    }

    private function homeRoute(\App\Models\User $user): string
    {
        return match ($user->role) {
            'admin' => 'admin.dashboard',
            'mini_master', 'master_master', 'super_master', 'agent' => 'agent.dashboard',
            default => 'dashboard',
        };
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'You have been signed out.');
    }
}
