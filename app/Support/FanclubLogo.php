<?php

namespace App\Support;

use App\Models\Fanclub;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Logo of a fanclub: uploaded as PNG/JPEG, decoded and re-encoded with GD (drops metadata and anything
 * hidden in the file), scaled to fit MAX_SIZE and stored as PNG on the private "local" disk under
 * logos/{fanclub_id}/{version}.png. Served by FanclubLogoController; the version in the URL busts caches.
 * Only the version is kept in fanclubs.branding.logo.
 */
final class FanclubLogo
{
    public const MAX_SIZE = 256;

    public const MAX_KILOBYTES = 1024;

    /** Larger sources are refused before decoding (memory). */
    public const MAX_SOURCE_PIXELS = 3000;

    /**
     * Validation rules for the upload form.
     *
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg', 'max:'.self::MAX_KILOBYTES,
                'dimensions:min_width=32,min_height=32,max_width='.self::MAX_SOURCE_PIXELS.',max_height='.self::MAX_SOURCE_PIXELS],
            'logo_rights' => ['accepted'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'logo.mimes' => 'Bitte lade ein PNG oder JPG hoch.',
            'logo.max' => 'Das Logo darf höchstens 1 MB groß sein.',
            'logo.dimensions' => 'Das Logo muss zwischen 32 und '.self::MAX_SOURCE_PIXELS.' Pixel breit und hoch sein.',
            'logo_rights.accepted' => 'Bitte bestätige, dass ihr das Logo verwenden dürft.',
        ];
    }

    public static function version(Fanclub $fanclub): ?string
    {
        $version = $fanclub->branding['logo'] ?? null;

        return is_string($version) && preg_match('/^[a-f0-9]{12}$/', $version) ? $version : null;
    }

    public static function url(Fanclub $fanclub): ?string
    {
        $version = self::version($fanclub);

        return $version === null ? null : route('fanclub.logo', ['fanclub' => $fanclub->slug, 'version' => $version]);
    }

    public static function path(Fanclub $fanclub, string $version): string
    {
        return "logos/{$fanclub->id}/{$version}.png";
    }

    /** Re-encodes and stores the upload, replaces an older logo and returns the new version. */
    public static function store(Fanclub $fanclub, UploadedFile $file): string
    {
        $png = self::reencode((string) file_get_contents($file->getRealPath()));
        $version = substr(hash('sha256', $png), 0, 12);

        $disk = Storage::disk('local');
        $disk->put(self::path($fanclub, $version), $png);
        foreach ($disk->files("logos/{$fanclub->id}") as $old) {
            if ($old !== self::path($fanclub, $version)) {
                $disk->delete($old);
            }
        }

        $fanclub->update(['branding' => [...($fanclub->branding ?? []), 'logo' => $version]]);

        return $version;
    }

    public static function remove(Fanclub $fanclub): void
    {
        self::deleteFiles($fanclub->id);

        $branding = $fanclub->branding ?? [];
        unset($branding['logo']);
        $fanclub->update(['branding' => $branding]);
    }

    /** Also used when a fanclub is deleted. */
    public static function deleteFiles(int $fanclubId): void
    {
        Storage::disk('local')->deleteDirectory("logos/{$fanclubId}");
    }

    private static function reencode(string $bytes): string
    {
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw ValidationException::withMessages(['logo' => 'Die Datei lässt sich nicht als Bild lesen.']);
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::MAX_SIZE / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));

        $target = imagecreatetruecolor($w, $h);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $w, $h, $width, $height);

        ob_start();
        imagepng($target, null, 9);
        $png = (string) ob_get_clean();

        imagedestroy($source);
        imagedestroy($target);

        return $png;
    }
}
