<?php

namespace App\Http\Controllers;

use App\Enums\Bereich;
use App\Models\Mitgliedschaft;
use App\Support\Mailversand;
use App\Support\Protokoll;
use App\Support\Satz;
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
        ], ['host.regex' => __('Bitte nur den Namen angeben, zum Beispiel smtp.example.com. Der Port hat ein eigenes Feld.')]);
        $host = $daten['host'] ?? null;

        if (in_array(strtolower((string) $host), ['localhost', '127.0.0.1'], true)) {
            throw ValidationException::withMessages(['host' => __('Die Anwendung läuft in Docker und erreicht den Mailserver so nicht. Nimm statt localhost die Adresse des Servers im Heimnetz.')]);
        }
        $benutzer = $daten['benutzer'] ?? null;
        if ($host && ($daten['passwort'] ?? '') === '' && Mailversand::passwortNoetig($host, $benutzer, $daten['verschluesselung'])) {
            throw ValidationException::withMessages(['passwort' => __('Bitte das Passwort für diesen Mailserver angeben.')]);
        }

        Mailversand::speichern([
            'host' => $host, 'port' => (int) ($daten['port'] ?? 587), 'verschluesselung' => $daten['verschluesselung'] ?? 'starttls', 'benutzer' => $benutzer,
            'absender' => $daten['absender'] ?? null, 'absendername' => $daten['absendername'] ?? config('mail.from.name'),
        ], $daten['passwort'] ?? null);
        Protokoll::schreiben(Bereich::EMail, $host ? ':name hat den Mailserver geändert.' : ':name hat den Versand von E-Mails ausgeschaltet.',
            stufe: $host ? 'info' : 'warnung', werte: ['name' => $request->user()->name]);

        return back()->with('meldung', $host ? __('Der Mailserver ist gespeichert. Schick dir jetzt eine Test-E-Mail.') : __('Der Versand von E-Mails ist ausgeschaltet.'));
    }

    public function verwerfen(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $this->nurBetreiber($ich);
        $this->passwort($request);
        Mailversand::verwerfen();
        Protokoll::schreiben(Bereich::EMail, ':name nutzt wieder den Mailserver aus der Einrichtung auf dem Server.', werte: ['name' => $request->user()->name]);

        return back()->with('meldung', __('Es gelten wieder die Angaben vom Server.'));
    }

    public function testen(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $this->nurBetreiber($ich);
        if (! Mailversand::aktiv()) {
            throw ValidationException::withMessages(['test' => __('Trage zuerst einen Mailserver ein.')]);
        }
        // Immer nur an die eigene Adresse
        if ($fehler = Mailversand::testen($request->user()->email)) {
            Protokoll::schreiben(Bereich::EMail, 'E-Mail nicht verschickt: :art.', stufe: 'fehler', werte: ['art' => Satz::satz('Test-E-Mail')]);
            throw ValidationException::withMessages(['test' => $fehler['ursache'], 'meldung' => $fehler['meldung']]);
        }
        Protokoll::schreiben(Bereich::EMail, 'E-Mail verschickt: :art.', werte: ['art' => Satz::satz('Test-E-Mail')]);

        return back()->with('meldung', __('Die Test-E-Mail ist unterwegs. Sieh auch im Spam-Ordner nach.'));
    }

    private function nurBetreiber(Mitgliedschaft $ich): void
    {
        abort_unless($ich->mandant->betreibt(), 403);
    }

    private function passwort(Request $request): void
    {
        $request->validate(['aktuell' => 'required|string|max:1000|current_password'], ['aktuell.current_password' => __('Das Passwort stimmt nicht.')]);
    }
}
