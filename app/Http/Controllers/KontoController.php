<?php

namespace App\Http\Controllers;

use App\Enums\Bereich;
use App\Support\Erinnerung;
use App\Support\Geraete;
use App\Support\Protokoll;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class KontoController extends Controller
{
    public function zeigen(Request $request): Response
    {
        return Inertia::render('Einstellungen/Konto', [
            'erinnerungTage' => $request->user()->erinnerung_tage,
            'stufen' => Erinnerung::STUFEN,
            'faktor' => $request->user()->faktorAktiv() ? [
                'seit' => $request->user()->faktor_seit->timezone(config('app.anzeige_zeitzone'))->format('d.m.Y'),
                'ersatzcodes' => count($request->user()->faktor_ersatz),
            ] : null,
            'emailNeu' => $request->user()->email_neu_bis?->isFuture() ? [
                'email' => $request->user()->email_neu,
                'bis' => $request->user()->email_neu_bis->timezone(config('app.anzeige_zeitzone'))->format('d.m.Y, H:i'),
            ] : null,
            'geraete' => Geraete::liste($request->user()),
            'mailAktiv' => config('mail.default') !== 'log',
        ]);
    }

    public function profil(Request $request): RedirectResponse
    {
        $request->user()->update($request->validate(['name' => 'required|string|max:100']));

        return back()->with('meldung', 'Dein Name ist gespeichert.');
    }

    public function passwort(Request $request): RedirectResponse
    {
        $daten = $request->validate([
            'aktuell' => 'required|current_password',
            'password' => ['required', 'confirmed', 'max:1000', Password::defaults()],
        ]);
        $request->user()->emailWechselVerwerfen()->forceFill(['password' => $daten['password']])->save();
        Geraete::erneuern($request->user());
        Protokoll::konto($request->user(), Bereich::Anmeldung, "{$request->user()->name} hat das eigene Passwort geändert.");

        return back()->with('meldung', 'Dein neues Passwort ist gespeichert. Andere Geräte sind abgemeldet.');
    }

    public function erinnerungen(Request $request): RedirectResponse
    {
        $daten = $request->validate(['tage' => 'present|array', 'tage.*' => ['integer', 'distinct', Rule::in(Erinnerung::STUFEN)]]);
        $tage = array_map(intval(...), array_values($daten['tage']));
        rsort($tage);
        $request->user()->update(['erinnerung_tage' => $tage]);

        return back()->with('meldung', $tage ? 'Deine Erinnerungen sind gespeichert.' : 'Du bekommst keine Erinnerungen mehr per E-Mail.');
    }

    public function darstellung(Request $request): RedirectResponse
    {
        $request->user()->update($request->validate(['darstellung' => 'required|in:dunkel,hell,system']));

        return back();
    }
}
