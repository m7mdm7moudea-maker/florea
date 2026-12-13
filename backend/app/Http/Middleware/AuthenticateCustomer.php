<?php

namespace App\Http\Middleware;

use App\Services\CustomerTokens;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Store account routes: a valid bearer token or 401 {"error":"signed_out"}. The account is on $request->attributes. */
class AuthenticateCustomer
{
    public function __construct(private CustomerTokens $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->tokens->tokenFor($request);
        if ($token === null) {
            return response()->json(['error' => 'signed_out'], 401);
        }
        $request->attributes->set('customer', $token->customer);
        $request->attributes->set('customer_token', $token);

        return $next($request);
    }
}
