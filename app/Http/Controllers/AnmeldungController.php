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

        // Bremse je Konto und Absenderadresse sowie gröber je Absenderadresse
        $bremsen = ['anmeldung:'.hash('sha256', $email.'|'.$request->ip()) => 5, 'anmeldung-ip:'.$request->ip() => 30];
        foreach ($bremsen as $schluessel => $anzahl) {
            if (RateLimiter::tooManyAttempts($schluessel, $anzahl)) {
                $minuten = (int) ceil(RateLimiter::availableIn($schluessel) / 60);
                throw ValidationException::withMessages(['email' => "Zu viele Versuche. Bitte in {$minuten} Min. erneut versuchen."]);
            }
        }

        if (! Auth::attempt(['email' => $email, 'password' => $daten['password']], $request->boolean('merken'))) {
            foreach (array_keys($bremsen) as $schluessel) {
                RateLimiter::hit($schluessel, 300);
            }
            throw ValidationException::withMessages(['email' => 'E-Mail-Adresse oder Passwort stimmt nicht.']);
        }

        RateLimiter::clear(array_key_first($bremsen));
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
