<?php

namespace App\Http\Controllers;

use App\Models\Fanclub;
use App\Support\Audit;
use App\Support\FanclubLogo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Upload and removal of the fanclub logo, by the fanclub admin (settings) or the platform admin (fanclub page).
 * The uploader confirms the right to use the logo; every change is logged.
 */
class LogoUploadController extends Controller
{
    public function storeForFanclub(Request $request, Fanclub $fanclub): RedirectResponse
    {
        Audit::log('settings.logo_updated', $fanclub, $this->store($request, $fanclub), $fanclub);

        return back()->with('status', 'Logo gespeichert.');
    }

    public function destroyForFanclub(Fanclub $fanclub): RedirectResponse
    {
        if ($this->destroy($fanclub)) {
            Audit::log('settings.logo_removed', $fanclub, [], $fanclub);
        }

        return back()->with('status', 'Logo entfernt.');
    }

    public function storeForPlatform(Request $request, Fanclub $fanclub): RedirectResponse
    {
        Audit::log('fanclub.logo_updated', $fanclub, $this->store($request, $fanclub), $fanclub);

        return back()->with('status', 'Logo gespeichert.');
    }

    public function destroyForPlatform(Fanclub $fanclub): RedirectResponse
    {
        if ($this->destroy($fanclub)) {
            Audit::log('fanclub.logo_removed', $fanclub, [], $fanclub);
        }

        return back()->with('status', 'Logo entfernt.');
    }

    /** @return array{version: string, rights_confirmed: true} audit data */
    private function store(Request $request, Fanclub $fanclub): array
    {
        $request->validate(FanclubLogo::rules(), FanclubLogo::messages());

        return ['version' => FanclubLogo::store($fanclub, $request->file('logo')), 'rights_confirmed' => true];
    }

    private function destroy(Fanclub $fanclub): bool
    {
        if (FanclubLogo::version($fanclub) === null) {
            return false;
        }
        FanclubLogo::remove($fanclub);

        return true;
    }
}
