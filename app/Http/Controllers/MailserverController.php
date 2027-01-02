<?php

namespace App\Http\Controllers;

use App\Enums\Bereich;
use App\Models\Mitgliedschaft;
use App\Support\Mailversand;
use App\Support\Protokoll;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Der Mailserver. Ihn nutzen alle Haushalte, deshalb stellen ihn nur Verwalter des Haushalts ein, der die Anwendung betreibt. */
class MailserverController extends Controller
{
    public function zeigen(Mitgliedschaft $ich): Response
    {
        $this->nurBetreiber($ich);

        return Inertia::render('Einstellungen/Mailserver', [
            'mailAktiv' => Mailversand::aktiv(),
            'mailserver' => [...Mailversand::angaben(), 'inEnv' => Mailversand::inEnv()],
        ]);
    }

    public function speichern(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $this->nurBetreiber($ich);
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
        $this->nurBetreiber($ich);
        $this->passwort($request);
        Mailversand::verwerfen();
        Protokoll::schreiben(Bereich::EMail, "{$request->user()->name} nutzt wieder den Mailserver aus der Einrichtung auf dem Server.");

        return back()->with('meldung', 'Es gelten wieder die Angaben vom Server.');
    }

    public function testen(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $this->nurBetreiber($ich);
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

    private function nurBetreiber(Mitgliedschaft $ich): void
    {
        abort_unless($ich->mandant->betreibt(), 403);
    }

    private function passwort(Request $request): void
    {
        $request->validate(['aktuell' => 'required|string|max:1000|current_password'], ['aktuell.current_password' => 'Das Passwort stimmt nicht.']);
    }
}
