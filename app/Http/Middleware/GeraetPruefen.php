<?php

namespace App\Http\Middleware;

use App\Support\Geraete;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Wer ein Gerät unter „Einstellungen“ abmeldet, beendet dessen Sitzung mit der nächsten Anfrage */
class GeraetPruefen
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Geraete::pruefen($request->user())) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['allgemein' => __('Dieses Gerät wurde abgemeldet. Bitte melde dich neu an.')]);
        }

        return $next($request);
    }
}
