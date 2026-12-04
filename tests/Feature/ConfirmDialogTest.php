<?php

use Symfony\Component\Finder\Finder;

/*
 * Confirmations use the shared dialog (components/confirm-dialog, resources/js/confirm-dialog.js)
 * via data-confirm, never the browser's confirm(), which always appears at the top edge.
 */

it('uses no browser confirm() in views and scripts', function () {
    $files = Finder::create()->files()
        ->in([resource_path('views'), resource_path('js')])
        ->name(['*.blade.php', '*.js'])
        ->notPath('components/confirm-dialog.blade.php');

    $offenders = [];
    foreach ($files as $file) {
        $code = $file->getContents();
        // The dialog script may fall back to window.confirm for browsers without <dialog>.
        if ($file->getFilename() === 'confirm-dialog.js') {
            $code = str_replace('window.confirm(form.dataset.confirm)', '', $code);
        }
        if (preg_match('/(?<![\w.-])confirm\s*\(/', $code) || str_contains($code, 'window.confirm(')) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});

it('renders the confirmation dialog on every page', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('<dialog id="confirm-dialog"', false)
        ->assertSee('data-confirm-ok', false);
});
