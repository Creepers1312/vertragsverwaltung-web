<?php

namespace App\Http\Middleware;

use App\Models\Mitgliedschaft;
use App\Support\Zugriff;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bestimmt bei jeder Anfrage neu, zu welchem Mandanten die angemeldete Person gehört und mit welcher Rolle.
 * Entzogene Zugänge wirken dadurch sofort.
 */
class HaushaltSetzen
{
    public function handle(Request $request, Closure $next): Response
    {
        $mitgliedschaft = $request->user()->mitgliedschaften()->with('mandant')->oldest('id')->first();

        if (! $mitgliedschaft) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['allgemein' => __('Dein Zugang zu diesem Haushalt wurde entfernt.')]);
        }

        Zugriff::als($mitgliedschaft);
        app()->instance(Mitgliedschaft::class, $mitgliedschaft);

        return $next($request);
    }
}
