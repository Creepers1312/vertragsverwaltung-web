<?php

namespace App\Http\Controllers;

use App\Enums\Bereich;
use App\Support\Anzeige;
use App\Support\Geraete;
use App\Support\Mailversand;
use App\Support\Protokoll;
use App\Support\Sprache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as Antwort;

class KontoController extends Controller
{
    public function zeigen(Request $request): Response
    {
        return Inertia::render('Einstellungen/Konto', [
            'faktor' => $request->user()->faktorAktiv() ? [
                'seit' => $request->user()->faktor_seit->timezone(config('app.anzeige_zeitzone'))->format(Sprache::angabe('datum')),
                'ersatzcodes' => count($request->user()->faktor_ersatz),
            ] : null,
            'emailNeu' => $request->user()->email_neu_bis?->isFuture() ? [
                'email' => $request->user()->email_neu,
                'bis' => Anzeige::zeitpunkt($request->user()->email_neu_bis),
            ] : null,
            'geraete' => Geraete::liste($request->user()),
            'sprachen' => Sprache::namen(),
            'mailAktiv' => Mailversand::aktiv(),
        ]);
    }

    public function profil(Request $request): RedirectResponse
    {
        $request->user()->update($request->validate(['name' => 'required|string|max:100']));

        return back()->with('meldung', __('Dein Name ist gespeichert.'));
    }

    public function passwort(Request $request): RedirectResponse
    {
        $daten = $request->validate([
            'aktuell' => 'required|current_password',
            'password' => ['required', 'confirmed', 'max:1000', Password::defaults()],
        ]);
        $request->user()->emailWechselVerwerfen()->forceFill(['password' => $daten['password']])->save();
        Geraete::erneuern($request->user());
        Protokoll::konto($request->user(), Bereich::Anmeldung, ':name hat das eigene Passwort geändert.', werte: ['name' => $request->user()->name]);

        return back()->with('meldung', __('Dein neues Passwort ist gespeichert. Andere Geräte sind abgemeldet.'));
    }

    public function sprache(Request $request): Antwort
    {
        $request->user()->update($request->validate(['sprache' => ['required', Rule::in(array_keys(Sprache::ALLE))]]));

        // Seite ganz neu laden, damit auch das Menü die Sprache wechselt
        return Inertia::location(route('einstellungen'));
    }

    public function darstellung(Request $request): RedirectResponse
    {
        $request->user()->update($request->validate(['darstellung' => 'required|in:dunkel,hell,system']));

        return back();
    }
}
