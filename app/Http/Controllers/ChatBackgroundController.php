<?php

namespace App\Http\Controllers;

use App\Services\Branding;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The chat wallpaper chosen in the superuser portal, for the web chat (as a CSS background) and for the Android app,
 * which downloads the tall one. 404 when the plain pattern is chosen.
 */
class ChatBackgroundController extends Controller
{
    public function show(Branding $brand, string $variant = 'mobile'): BinaryFileResponse
    {
        $path = $brand->chatBackgroundPath($variant);
        abort_unless($path && is_file($path), 404);

        return response()->file($path, ['Cache-Control' => 'public, max-age=86400']);
    }

    /** The picture beside the sign-in form, open to everyone because guests see it. */
    public function login(Branding $brand): BinaryFileResponse
    {
        $path = $brand->loginBackgroundPath();
        abort_unless($path && is_file($path), 404);

        return response()->file($path, ['Cache-Control' => 'public, max-age=86400']);
    }
}
