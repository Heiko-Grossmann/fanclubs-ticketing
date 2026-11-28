<?php

namespace App\Http\Middleware;

use App\Tenancy\CurrentFanclub;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every request starts without a fanclub context (safety net for long-running workers and tests).
 */
class ClearFanclubContext
{
    public function __construct(private readonly CurrentFanclub $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->current->set(null);
        View::share('fanclub', null);

        return $next($request);
    }
}
