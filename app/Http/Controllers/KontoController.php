<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class KontoController extends Controller
{
    public function zeigen(): Response
    {
        return Inertia::render('Einstellungen/Konto');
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
