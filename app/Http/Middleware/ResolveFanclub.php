<?php

namespace App\Http\Middleware;

use App\Models\Fanclub;
use App\Models\FanclubSlugRedirect;
use App\Tenancy\CurrentFanclub;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves {fanclub} from the path and sets the tenant context.
 *
 * Runs before SubstituteBindings (see bootstrap/app.php), so route model
 * bindings of tenant models are already restricted to this fanclub.
 */
class ResolveFanclub
{
    public function __construct(private readonly CurrentFanclub $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $value = $route->parameter('fanclub');

        $fanclub = $value instanceof Fanclub
            ? $value
            : Fanclub::where('slug', (string) $value)->first();

        if ($fanclub === null && $request->isMethodSafe()) {
            $redirect = $this->redirectFromOldSlug($request, (string) $value);
            if ($redirect !== null) {
                return $redirect;
            }
        }

        abort_if($fanclub === null || ! $fanclub->isActive(), 404);

        $this->current->set($fanclub);
        $route->setParameter('fanclub', $fanclub);
        URL::defaults(['fanclub' => $fanclub->slug]);
        View::share('fanclub', $fanclub);

        return $next($request);
    }

    /**
     * Old address of a renamed fanclub: permanent redirect to the same page under the new slug.
     */
    private function redirectFromOldSlug(Request $request, string $slug): ?Response
    {
        $fanclub = FanclubSlugRedirect::query()->where('slug', $slug)->first()?->fanclub;

        if ($fanclub === null || ! $fanclub->isActive()) {
            return null;
        }

        $path = preg_replace('#^'.preg_quote($slug, '#').'(?=/|$)#', $fanclub->slug, ltrim($request->path(), '/'));
        $query = $request->getQueryString();

        return redirect()->to('/'.$path.($query ? "?{$query}" : ''), 301);
    }
}
