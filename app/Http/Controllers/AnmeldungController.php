<?php

namespace App\Http\Controllers;

use App\Enums\Bereich;
use App\Support\Anmeldung;
use App\Support\Protokoll;
use App\Support\Satz;
use App\Support\ZweiterFaktor;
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
        $this->bremsen($bremsen, 'email');

        // Nur prüfen, noch nicht anmelden
        $angaben = ['email' => $email, 'password' => $daten['password']];
        if (! Auth::validate($angaben)) {
            // Die eingegebene Adresse nicht festhalten, dort landet aus Versehen auch einmal ein Passwort
            $konto = Auth::getLastAttempted();
            Protokoll::konto($konto, Bereich::Anmeldung, $konto ? 'Anmeldung mit falschem Passwort bei :name.' : 'Anmeldung mit unbekannter E-Mail-Adresse.',
                'warnung', Satz::satz('Von :adresse', ['adresse' => $request->ip()]), ['name' => $konto?->name]);
            throw ValidationException::withMessages(['email' => __('E-Mail-Adresse oder Passwort stimmt nicht.')]);
        }

        // Nur Fehlversuche zählen
        [$jeKontoUndAdresse, $jeAdresse, $jeKonto] = array_keys($bremsen);
        RateLimiter::clear($jeKontoUndAdresse);
        RateLimiter::decrement($jeAdresse, 300);
        RateLimiter::decrement($jeKonto, 3600);

        return Anmeldung::nachPasswort($request, Auth::getLastAttempted(), $request->boolean('merken'));
    }

    public function code(Request $request): Response|RedirectResponse
    {
        return Anmeldung::offen($request) ? Inertia::render('Zugang/Code') : redirect()->route('login');
    }

    public function codePruefen(Request $request): RedirectResponse
    {
        $code = $request->validate(['code' => 'required|string|max:20'])['code'];
        if (! $user = Anmeldung::offen($request)) {
            return redirect()->route('login')->withErrors(['allgemein' => __('Das hat zu lange gedauert. Bitte melde dich noch einmal an.')]);
        }

        // Je Konto, egal von welcher Adresse: ein sechsstelliger Code ist sonst zu erraten. Wer das Passwort nicht kennt,
        // kommt nicht bis hierher und kann niemanden aussperren. Ein neues Passwort hebt die Bremse auf.
        $konto = Anmeldung::stand($user);
        $bremsen = ["code:{$konto}" => [5, 300], "code-tag:{$konto}" => [30, 86400]];
        $this->bremsen($bremsen, 'code');

        if (! ZweiterFaktor::einloesen($user, $code)) {
            Protokoll::konto($user, Bereich::Anmeldung, 'Richtiges Passwort, aber falscher Code bei :name.', 'warnung',
                Satz::satz('Von :adresse', ['adresse' => $request->ip()]), ['name' => $user->name]);
            throw ValidationException::withMessages(['code' => __('Der Code stimmt nicht oder wurde schon benutzt.')]);
        }
        array_map(RateLimiter::clear(...), array_keys($bremsen));

        return Anmeldung::nachCode($request, $user);
    }

    /**
     * Zuerst zählen, dann prüfen: gleichzeitige Anfragen kommen so nicht an der Grenze vorbei
     *
     * @param  array<string, array{int, int}>  $bremsen  Anzahl und Sekunden
     */
    private function bremsen(array $bremsen, string $feld): void
    {
        foreach ($bremsen as $schluessel => [$anzahl, $sekunden]) {
            if (RateLimiter::hit($schluessel, $sekunden) > $anzahl) {
                $minuten = (int) ceil(RateLimiter::availableIn($schluessel) / 60);
                throw ValidationException::withMessages([$feld => __('Zu viele Versuche. Bitte in :minuten Min. erneut versuchen.', ['minuten' => $minuten])]);
            }
        }
    }

    public function abmelden(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
