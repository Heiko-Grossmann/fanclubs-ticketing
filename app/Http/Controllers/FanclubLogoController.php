<?php

namespace App\Http\Controllers;

use App\Models\Fanclub;
use App\Support\FanclubLogo;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves the fanclub logo from the private disk. Public (login page), cached for a year: the version is in the URL.
 */
class FanclubLogoController extends Controller
{
    public function show(Fanclub $fanclub, string $version): Response
    {
        abort_unless($version === FanclubLogo::version($fanclub), 404);

        $path = FanclubLogo::path($fanclub, $version);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'Content-Disposition' => 'inline; filename="logo.png"',
        ]);
    }
}
