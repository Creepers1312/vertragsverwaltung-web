<?php

namespace App\Support;

use App\Enums\Bereich;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Einziger Weg von einem richtigen Passwort zur Anmeldung. Ist der zweite Faktor an, fehlt danach noch der Code. */
final class Anmeldung
{
    private const SCHLUESSEL = 'anmeldung_offen';

    private const MINUTEN = 10;

    public static function nachPasswort(Request $request, User $user, bool $merken = false, ?string $meldung = null): RedirectResponse
    {
        $request->session()->regenerate();
        if ($user->faktorAktiv()) {
            // Noch nicht angemeldet: die Sitzung merkt sich nur, wessen Passwort gestimmt hat
            $request->session()->put(self::SCHLUESSEL, [
                'id' => $user->id, 'passwort' => self::stand($user), 'merken' => $merken, 'meldung' => $meldung, 'bis' => now()->addMinutes(self::MINUTEN)->getTimestamp(),
            ]);

            return redirect()->route('anmelden.code');
        }

        return self::abschliessen($request, $user, $merken, $meldung);
    }

    /** Wer das Passwort schon richtig eingegeben hat. Ein inzwischen geändertes Passwort macht den Schritt ungültig. */
    public static function offen(Request $request): ?User
    {
        $offen = $request->session()->get(self::SCHLUESSEL);
        if (! $offen || $offen['bis'] < now()->getTimestamp()) {
            return null;
        }
        $user = User::find($offen['id']);

        return $user && hash_equals($offen['passwort'], self::stand($user)) ? $user : null;
    }

    public static function nachCode(Request $request, User $user): RedirectResponse
    {
        $offen = $request->session()->pull(self::SCHLUESSEL);
        $request->session()->regenerate();

        return self::abschliessen($request, $user, $offen['merken'], $offen['meldung']);
    }

    /** Ändert sich mit dem Passwort, verrät es aber nicht */
    public static function stand(User $user): string
    {
        return hash_hmac('sha256', $user->id.'|'.$user->password, config('app.key'));
    }

    private static function abschliessen(Request $request, User $user, bool $merken, ?string $meldung): RedirectResponse
    {
        Auth::login($user, $merken);
        Protokoll::konto($user, Bereich::Anmeldung, "{$user->name} hat sich angemeldet.");
        $ziel = redirect()->intended('/');

        return $meldung ? $ziel->with('meldung', $meldung) : $ziel;
    }
}
