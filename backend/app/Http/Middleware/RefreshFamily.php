<?php

namespace App\Http\Middleware;

use App\Services\Family\FamilyRefresher;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The host has no scheduler, so the family copy is pulled behind a visitor's response: nobody waits for the hub. */
class RefreshFamily
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        rescue(fn () => app(FamilyRefresher::class)->run());
    }
}
