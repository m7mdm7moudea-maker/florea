<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerToken;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Bearer tokens for store accounts. The store is a static site on another origin, so there is no cookie: the browser keeps the
 * token in localStorage and sends `Authorization: Bearer <token>`. Only its SHA-256 is stored (a 64-character random token
 * needs no slow hash), it lapses after `florea.account.token_days` without use, and each account keeps its newest few devices.
 */
class CustomerTokens
{
    public function issue(Customer $customer): string
    {
        $plain = Str::random(64);
        $customer->tokens()->create(['token' => $this->hash($plain), 'last_used_at' => now()]);

        $keep = (int) config('florea.account.max_devices');
        $stale = $customer->tokens()->orderByDesc('id')->skip($keep)->take(100)->pluck('id');
        if ($stale->isNotEmpty()) {
            CustomerToken::whereIn('id', $stale)->delete();
        }

        return $plain;
    }

    /** The account behind the request's bearer token, or null (missing, unknown or expired token). */
    public function fromRequest(Request $request): ?Customer
    {
        return $this->tokenFor($request)?->customer;
    }

    public function tokenFor(Request $request): ?CustomerToken
    {
        $plain = $request->bearerToken();
        if (! is_string($plain) || strlen($plain) !== 64) {
            return null;
        }
        $token = CustomerToken::with('customer')->where('token', $this->hash($plain))->first();
        if ($token === null || $token->customer === null) {
            return null;
        }
        $lastUsed = $token->last_used_at ?? $token->created_at;
        if ($lastUsed->lt(now()->subDays((int) config('florea.account.token_days')))) {
            $token->delete();

            return null;
        }
        // one write an hour at most: syncing the bag must not write on every request
        if ($lastUsed->lt(now()->subHour())) {
            $token->forceFill(['last_used_at' => now()])->save();
        }

        return $token;
    }

    public function revokeAll(Customer $customer, ?CustomerToken $except = null): void
    {
        $customer->tokens()->when($except, fn ($q) => $q->whereKeyNot($except->id))->delete();
    }

    private function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}
