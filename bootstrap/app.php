<?php

use App\Http\Middleware\ClearFanclubContext;
use App\Http\Middleware\EnsureFanclubAdmin;
use App\Http\Middleware\EnsureFanclubMember;
use App\Http\Middleware\EnsureFanclubTreasurer;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsurePlatformSupport;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\ResolveFanclub;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->web(prepend: [ClearFanclubContext::class]);

        $middleware->alias([
            'fanclub' => ResolveFanclub::class,
            'fanclub.admin' => EnsureFanclubAdmin::class,
            'fanclub.member' => EnsureFanclubMember::class,
            'fanclub.treasurer' => EnsureFanclubTreasurer::class,
            'platform.admin' => EnsurePlatformAdmin::class,
            'platform.support' => EnsurePlatformSupport::class,
            'two-factor' => RequireTwoFactor::class,
        ]);

        // Tenant context must exist before route model binding of tenant models.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveFanclub::class);

        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->routeIs('fanclub.*')) {
                $fanclub = $request->route('fanclub');

                return route('fanclub.login', ['fanclub' => is_object($fanclub) ? $fanclub->slug : $fanclub]);
            }

            return route('platform.login');
        });

        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
