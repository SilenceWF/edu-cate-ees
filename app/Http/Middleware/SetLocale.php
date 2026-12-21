<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        $allowed = ui_locales();
        // On an unlocked kiosk each worker picks a language for their own session; it never changes
        // the supervisor's saved preference.
        $kiosk = $request->session()->get('kiosk.active') ? $request->session()->get('kiosk.locale') : null;
        $locale = $kiosk ?? $request->session()->get('locale') ?? $request->user()?->locale ?? setting('default_locale', config('app.locale'));

        app()->setLocale(in_array($locale, $allowed, true) ? $locale : ($allowed[0] ?? 'en'));

        return $next($request);
    }
}
