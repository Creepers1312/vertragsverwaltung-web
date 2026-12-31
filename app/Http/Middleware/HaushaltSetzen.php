<?php

namespace App\Http\Middleware;

use App\Models\Mitgliedschaft;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

            return redirect()->route('login')->withErrors(['allgemein' => 'Dein Zugang zu diesem Haushalt wurde entfernt.']);
        }

        // Grundlage der Zeilenregeln in PostgreSQL
        DB::select("SELECT set_config('app.mandant', ?, false), set_config('app.person', ?, false)", [$mitgliedschaft->mandant_id, $mitgliedschaft->user_id]);
        app()->instance(Mitgliedschaft::class, $mitgliedschaft);

        return $next($request);
    }
}
