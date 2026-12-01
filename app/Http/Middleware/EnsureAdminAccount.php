<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->type === 'admin' && $request->user()?->status === 'ACTIVE', 403);

        return $next($request);
    }
}
