<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\SafeNext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function show(Request $request)
    {
        if (Auth::check()) {
            return redirect(SafeNext::clean($request->query('next')));
        }

        return view('admin.auth.login', ['next' => SafeNext::clean($request->query('next'))]);
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $key = Str::lower(trim($data['email'])).'|'.$request->ip();
        $ipKey = 'admin-login-ip|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5) || RateLimiter::tooManyAttempts($ipKey, 20)) {
            $wait = max(RateLimiter::availableIn($key), RateLimiter::availableIn($ipKey));
            $minutes = (int) ceil($wait / 60);
            throw ValidationException::withMessages([
                'email' => trans('auth.throttle', ['minutes' => max(1, $minutes)]),
            ]);
        }

        if (! Auth::attempt(['email' => $data['email'], 'password' => $data['password']], $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            RateLimiter::hit($ipKey, 60);
            throw ValidationException::withMessages(['email' => trans('auth.failed')]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect(SafeNext::clean($request->input('next', $request->query('next'))));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }
}
