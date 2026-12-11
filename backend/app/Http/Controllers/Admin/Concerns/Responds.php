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
}
