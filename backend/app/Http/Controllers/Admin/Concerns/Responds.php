<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Http\Request;

trait Responds
{
    /** JSON for admin.js forms, a flash redirect for plain form posts. */
    protected function done(Request $request, string $message, string $redirect, array $extra = [])
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'redirect' => $redirect] + $extra);
        }

        return redirect($redirect)->with('status', $message);
    }

    /** Stay on the same page: a toast for admin.js, a flash redirect for plain posts. */
    protected function saved(Request $request, string $message, string $back)
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect($back)->with('status', $message);
    }
}
