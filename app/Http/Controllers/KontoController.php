<?php

namespace App\Http\Controllers;

use App\Models\Mitgliedschaft;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class KontoController extends Controller
{
    public function zeigen(Mitgliedschaft $ich): Response
    {
        $mandant = $ich->mandant;

        return Inertia::render('Einstellungen', [
            'personen' => $mandant->mitgliedschaften()->with('user')->get()
                ->sortBy(fn ($m) => Str::lower($m->user->name))->values()
                ->map(fn ($m) => [
                    'id' => $m->id, 'name' => $m->user->name, 'rolle' => $m->rolle->value, 'ich' => $m->id === $ich->id,
                    'email' => $ich->istVerwalter() ? $m->user->email : null,
                ]),
            'einladungen' => ! $ich->istVerwalter() ? [] : $mandant->einladungen()->orderBy('email')->get()
                ->map(fn ($e) => [
                    'id' => $e->id, 'email' => $e->email, 'rolle' => $e->rolle->value,
                    'gueltigBis' => $e->gueltig_bis->timezone(config('app.anzeige_zeitzone'))->format('d.m.Y'),
                    'abgelaufen' => $e->gueltig_bis->isPast(),
                ]),
            // Nur direkt nach dem Einladen, danach ist der Link nirgends mehr abrufbar
            'einladungslink' => fn () => session('einladungslink'),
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
        $request->user()->forceFill(['password' => $daten['password'], 'remember_token' => Str::random(60)])->save();
        // Andere Geräte werden durch die Middleware auth.session abgemeldet, dieses bleibt angemeldet
        Auth::login($request->user());

        return back()->with('meldung', 'Dein neues Passwort ist gespeichert. Andere Geräte sind abgemeldet.');
    }

    public function darstellung(Request $request): RedirectResponse
    {
        $request->user()->update($request->validate(['darstellung' => 'required|in:dunkel,hell,system']));

        return back();
    }
}
