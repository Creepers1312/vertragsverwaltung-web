<?php

namespace App\Http\Controllers;

use App\Enums\Bereich;
use App\Models\User;
use App\Notifications\EmailBestaetigen;
use App\Notifications\EmailGeaendert;
use App\Support\Mailversand;
use App\Support\Protokoll;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Die eigene E-Mail-Adresse ändern. Sie gilt erst, wenn der Link in der E-Mail an die neue Adresse bestätigt ist. */
class EmailController extends Controller
{
    public function aendern(Request $request): RedirectResponse
    {
        $daten = $request->validate(['email' => 'required|email|max:255', 'aktuell' => 'required|current_password']);
        $user = $request->user();
        $neu = Str::lower(trim($daten['email']));
        if ($neu === $user->email) {
            throw ValidationException::withMessages(['email' => __('Das ist schon deine Adresse.')]);
        }
        if (User::where('email', $neu)->exists()) {
            throw ValidationException::withMessages(['email' => __('Diese Adresse gehört schon zu einem anderen Konto.')]);
        }

        // Ohne Mailserver käme der Link nie an
        if (! Mailversand::aktiv()) {
            $this->uebernehmen($user, $neu);

            return back()->with('meldung', __('Deine neue Adresse ist gespeichert.'));
        }

        $token = Str::random(48);
        $user->forceFill(['email_neu' => $neu, 'email_neu_token' => hash('sha256', $token), 'email_neu_bis' => now()->addHours(EmailBestaetigen::STUNDEN)])->save();
        Notification::route('mail', $neu)->notify((new EmailBestaetigen($user->name, route('email.zeigen', $token)))->locale($user->sprache));

        return back()->with('meldung', __('Wir haben einen Link an :neu geschickt.', ['neu' => $neu]));
    }

    public function abbrechen(Request $request): RedirectResponse
    {
        $request->user()->emailWechselVerwerfen()->save();

        return back()->with('meldung', __('Deine bisherige Adresse bleibt.'));
    }

    /** Erst ein Klick auf der Seite bestätigt, denn manche Mailprogramme rufen Links schon vorab auf */
    public function zeigen(string $token): Response
    {
        return Inertia::render('Zugang/Email', ['token' => $token, 'email' => $this->offen($token)->value('email_neu')]);
    }

    /** Geht auch ohne Anmeldung, zum Beispiel am Handy. Das Passwort wurde beim Ändern geprüft. */
    public function bestaetigen(Request $request, string $token): RedirectResponse
    {
        DB::transaction(function () use ($token) {
            $user = $this->offen($token)->lockForUpdate()->first();
            if (! $user) {
                throw ValidationException::withMessages(['allgemein' => __('Der Link ist ungültig oder abgelaufen.')]);
            }
            $this->uebernehmen($user, $user->email_neu);
        });

        return redirect()->route($request->user() ? 'einstellungen' : 'login')->with('meldung', __('Die neue E-Mail-Adresse ist bestätigt. Damit meldest du dich ab jetzt an.'));
    }

    private function offen(string $token)
    {
        return User::where('email_neu_token', hash('sha256', $token))->where('email_neu_bis', '>', now());
    }

    private function uebernehmen(User $user, string $neu): void
    {
        $alt = $user->email;
        try {
            DB::transaction(function () use ($user, $alt, $neu) {
                $user->emailWechselVerwerfen()->forceFill(['email' => $neu])->save();
                // Ein noch offener Link für ein neues Passwort gehört zur alten Adresse
                DB::table('password_reset_tokens')->whereIn('email', [$alt, $neu])->delete();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('Diese Adresse gehört schon zu einem anderen Konto.'), 'allgemein' => __('Diese Adresse gehört schon zu einem anderen Konto.')]);
        }
        // Ohne die Adressen, Verwalter lesen mit
        Protokoll::konto($user, Bereich::Anmeldung, ':name hat die eigene E-Mail-Adresse geändert.', werte: ['name' => $user->name]);
        Notification::route('mail', $alt)->notify((new EmailGeaendert($user->name))->locale($user->sprache)->afterCommit());
    }
}
