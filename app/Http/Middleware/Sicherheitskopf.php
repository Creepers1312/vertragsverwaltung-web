<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class Sicherheitskopf
{
    public function handle(Request $request, Closure $next): Response
    {
        $antwort = $next($request);
        $kopf = $antwort->headers;
        $kopf->set('X-Frame-Options', 'DENY');
        // Adressen mit Einladungs- oder Passwort-Link nie an fremde Seiten geben. Im eigenen Bereich braucht
        // back() den Referrer, weil Inertia-Aufrufe die vorherige Adresse nicht in der Sitzung ablegen
        $kopf->set('Referrer-Policy', 'same-origin');
        $kopf->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if (! Vite::isRunningHot()) {
            $kopf->set('Content-Security-Policy', "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
                ."object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
        }

        return $antwort;
    }
}
