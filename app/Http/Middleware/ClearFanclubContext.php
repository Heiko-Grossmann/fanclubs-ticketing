<?php

namespace App\Http\Middleware;

use App\Support\SupportAccess;
use App\Tenancy\CurrentFanclub;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every request starts without a fanclub context and without a support session
 * (safety net for long-running workers and tests).
 */
class ClearFanclubContext
{
    public function __construct(
        private readonly CurrentFanclub $current,
        private readonly SupportAccess $support,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->current->set(null);
        $this->support->setCurrent(null);
        View::share('fanclub', null);
        View::share('supportSession', null);
        View::share('supportPreview', false);

        return $next($request);
    }
}
