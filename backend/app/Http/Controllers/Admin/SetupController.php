<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rules\Password;

class SetupController extends Controller
{
    /** 404 (never 403) for a wrong/missing token or once an admin exists: nothing reveals the page. */
    private function guard(Request $request): string
    {
        $expected = (string) config('florea.setup_token');
        $given = $request->input('token');
        $given = is_string($given) ? $given : '';

        if ($expected === '' || ! hash_equals($expected, $given) || User::query()->exists()) {
            abort(404);
        }

        return $given;
    }

    public function show(Request $request)
    {
        $token = $this->guard($request);

        return view('admin.auth.setup', ['token' => $token]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->guard($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'confirmed', Password::min(10)],
        ]);

        // Cache lock (not InnoDB gap locks) serialises creation; re-check inside.
        $user = Cache::lock('florea-admin-setup', 10)->block(5, function () use ($data) {
            if (User::query()->exists()) {
                abort(404);
            }

            return User::create($data);
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/admin');
    }
}
