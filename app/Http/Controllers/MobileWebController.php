<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Web pages inside the Android app. The app asks for a link with its token; the link works once, for one minute,
 * signs that account in to a web session of the app's own browser view, and opens the page without the web's header
 * and sidebar, because the app draws its own.
 */
class MobileWebController extends Controller
{
    public const LIFETIME = 60;

    /** POST /api/mobile/web-link: a one-time link to a page of this site. */
    public function link(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:500', 'regex:#^/(?![/\\\\])#', 'not_regex:#^/(api|mobile)/#'],
            'theme' => ['nullable', 'in:light,dark'],
        ]);
        $token = Str::random(64);
        Cache::put(self::key($token), ['user' => $request->user()->id, 'path' => $data['path'], 'theme' => $data['theme'] ?? 'light'], self::LIFETIME);

        return response()->json(['url' => route('mobile.open', $token, false)]);
    }

    /** GET /mobile/open/{token}: sign in and go to the page. */
    public function open(Request $request, string $token): RedirectResponse
    {
        $link = Cache::pull(self::key($token));
        $user = $link ? User::find($link['user']) : null;
        if (! $user || $user->isDeactivated()) {
            return redirect()->route('login')->with('status', 'Tautan dari aplikasi sudah kedaluwarsa. Buka lagi dari aplikasi.');
        }

        if (Auth::guard('web')->id() !== $user->id) {
            Auth::guard('web')->login($user);
        }
        $request->session()->regenerate();
        $request->session()->put(['embedded' => true, 'embedded_theme' => $link['theme']]);

        return redirect($link['path']);
    }

    private static function key(string $token): string
    {
        return 'mobile-web:'.hash('sha256', $token);
    }
}
