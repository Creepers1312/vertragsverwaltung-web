<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AnmeldungController extends Controller
{
    public function zeigen(): Response
    {
        return Inertia::render('Zugang/Anmelden');
    }

    public function anmelden(Request $request): RedirectResponse
    {
        $daten = $request->validate(['email' => 'required|string|max:255', 'password' => 'required|string|max:1000']);
        $email = Str::lower(trim($daten['email']));

        // Bremse je Konto und Absenderadresse, gröber je Absenderadresse und erst spät je Konto (gegen verteiltes Raten,
        // ohne dass eine einzelne fremde Adresse das Konto sperren kann). Je Eintrag: Anzahl und Sekunden.
        $bremsen = [
            'anmeldung:'.hash('sha256', $email.'|'.$request->ip()) => [5, 300],
            'anmeldung-ip:'.$request->ip() => [30, 300],
            'anmeldung-konto:'.hash('sha256', $email) => [100, 3600],
        ];
        // Zuerst zählen, dann prüfen: gleichzeitige Anfragen kommen so nicht an der Grenze vorbei
        foreach ($bremsen as $schluessel => [$anzahl, $sekunden]) {
            if (RateLimiter::hit($schluessel, $sekunden) > $anzahl) {
                $minuten = (int) ceil(RateLimiter::availableIn($schluessel) / 60);
                throw ValidationException::withMessages(['email' => "Zu viele Versuche. Bitte in {$minuten} Min. erneut versuchen."]);
            }
        }

        if (! Auth::attempt(['email' => $email, 'password' => $daten['password']], $request->boolean('merken'))) {
            throw ValidationException::withMessages(['email' => 'E-Mail-Adresse oder Passwort stimmt nicht.']);
        }

        // Nur Fehlversuche zählen
        [$jeKontoUndAdresse, $jeAdresse, $jeKonto] = array_keys($bremsen);
        RateLimiter::clear($jeKontoUndAdresse);
        RateLimiter::decrement($jeAdresse, 300);
        RateLimiter::decrement($jeKonto, 3600);
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    public function abmelden(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
