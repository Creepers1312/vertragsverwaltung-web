<?php

namespace App\Http\Controllers;

use App\Enums\Bereich;
use App\Models\Mitgliedschaft;
use App\Support\Erinnerung;
use App\Support\Mailversand;
use App\Support\Protokoll;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Welche E-Mails jede Person bekommt, und der Mailserver. Den nutzen alle Haushalte, deshalb stellt ihn nur der Betreiber ein. */
class BenachrichtigungenController extends Controller
{
    public function zeigen(Request $request, Mitgliedschaft $ich): Response
    {
        $person = $request->user();

        return Inertia::render('Einstellungen/Benachrichtigungen', [
            'erinnerung' => ['tage' => $person->erinnerung_tage, 'kuendigung' => $person->erinnerung_kuendigung, 'stunde' => $person->erinnerung_stunde],
            'stufen' => Erinnerung::STUFEN,
            'stunden' => Erinnerung::STUNDEN,
            'mailAktiv' => Mailversand::aktiv(),
            'mailserver' => $this->darfMailserver($ich) ? [...Mailversand::angaben(), 'inEnv' => Mailversand::inEnv()] : null,
        ]);
    }

    /** Jede Zeile der Oberfläche schickt nur ihre eigene Angabe */
    public function erinnerungen(Request $request): RedirectResponse
    {
        $daten = $request->validate([
            'tage' => 'sometimes|present|array', 'tage.*' => ['integer', 'distinct', Rule::in(Erinnerung::STUFEN)],
            'kuendigung' => 'sometimes|required|boolean',
            'stunde' => ['sometimes', 'required', 'integer', Rule::in(Erinnerung::STUNDEN)],
        ]);
        $person = $request->user();
        if (isset($daten['tage'])) {
            $tage = array_map(intval(...), array_values($daten['tage']));
            rsort($tage);
            $person->erinnerung_tage = $tage;
        }
        if (isset($daten['kuendigung'])) {
            $person->erinnerung_kuendigung = (bool) $daten['kuendigung'];
        }
        if (isset($daten['stunde'])) {
            $person->erinnerung_stunde = (int) $daten['stunde'];
        }
        $person->save();

        return back()->with('meldung', $person->erinnerung_tage || $person->erinnerung_kuendigung ? 'Deine Benachrichtigungen sind gespeichert.' : 'Du bekommst keine Erinnerungen mehr per E-Mail.');
    }

    public function mailserver(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        abort_unless($this->darfMailserver($ich), 403);
        // Über den Mailserver laufen auch Links für neue Passwörter
        $this->passwort($request);
        $daten = $request->validate([
            'host' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9]([A-Za-z0-9._-]*[A-Za-z0-9])?$/D'],
            'port' => 'required_with:host|nullable|integer|between:1,65535',
            'verschluesselung' => ['required_with:host', Rule::in(Mailversand::VERSCHLUESSELUNG)],
            'benutzer' => 'nullable|string|max:200',
            'passwort' => 'nullable|string|max:1000',
            'absender' => 'required_with:host|nullable|email|max:255',
            'absendername' => 'nullable|string|max:100',
        ], ['host.regex' => 'Bitte nur den Namen angeben, zum Beispiel smtp.example.com. Der Port hat ein eigenes Feld.']);
        $host = $daten['host'] ?? null;

        if (in_array(strtolower((string) $host), ['localhost', '127.0.0.1'], true)) {
            throw ValidationException::withMessages(['host' => 'Die Anwendung läuft in Docker und erreicht den Mailserver so nicht. Nimm statt localhost die Adresse des Servers im Heimnetz.']);
        }
        $benutzer = $daten['benutzer'] ?? null;
        if ($host && ($daten['passwort'] ?? '') === '' && Mailversand::passwortNoetig($host, $benutzer, $daten['verschluesselung'])) {
            throw ValidationException::withMessages(['passwort' => 'Bitte das Passwort für diesen Mailserver angeben.']);
        }

        Mailversand::speichern([
            'host' => $host, 'port' => (int) ($daten['port'] ?? 587), 'verschluesselung' => $daten['verschluesselung'] ?? 'starttls', 'benutzer' => $benutzer,
            'absender' => $daten['absender'] ?? null, 'absendername' => $daten['absendername'] ?? config('mail.from.name'),
        ], $daten['passwort'] ?? null);
        Protokoll::schreiben(Bereich::EMail, $request->user()->name.($host ? ' hat den Mailserver geändert.' : ' hat den Versand von E-Mails ausgeschaltet.'), stufe: $host ? 'info' : 'warnung');

        return back()->with('meldung', $host ? 'Der Mailserver ist gespeichert. Schick dir jetzt eine Test-E-Mail.' : 'Der Versand von E-Mails ist ausgeschaltet.');
    }

    public function verwerfen(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        abort_unless($this->darfMailserver($ich), 403);
        $this->passwort($request);
        Mailversand::verwerfen();
        Protokoll::schreiben(Bereich::EMail, "{$request->user()->name} nutzt wieder den Mailserver aus der Einrichtung auf dem Server.");

        return back()->with('meldung', 'Es gelten wieder die Angaben vom Server.');
    }

    public function testen(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        abort_unless($this->darfMailserver($ich), 403);
        if (! Mailversand::aktiv()) {
            throw ValidationException::withMessages(['test' => 'Trage zuerst einen Mailserver ein.']);
        }
        // Immer nur an die eigene Adresse
        if ($fehler = Mailversand::testen($request->user()->email)) {
            Protokoll::schreiben(Bereich::EMail, 'E-Mail nicht verschickt: Test-E-Mail.', stufe: 'fehler');
            throw ValidationException::withMessages(['test' => $fehler['ursache'], 'meldung' => $fehler['meldung']]);
        }
        Protokoll::schreiben(Bereich::EMail, 'E-Mail verschickt: Test-E-Mail.');

        return back()->with('meldung', 'Die Test-E-Mail ist unterwegs. Sieh auch im Spam-Ordner nach.');
    }

    private function darfMailserver(Mitgliedschaft $ich): bool
    {
        return $ich->istVerwalter() && $ich->mandant->betreibt();
    }

    private function passwort(Request $request): void
    {
        $request->validate(['aktuell' => 'required|string|max:1000|current_password'], ['aktuell.current_password' => 'Das Passwort stimmt nicht.']);
    }
}
