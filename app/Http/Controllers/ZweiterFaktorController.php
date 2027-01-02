<?php

namespace App\Http\Controllers;

use App\Enums\Bereich;
use App\Support\Protokoll;
use App\Support\ZweiterFaktor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Zweiter Faktor im eigenen Konto. Jede Änderung verlangt das Passwort, eine offene Sitzung allein genügt nicht. */
class ZweiterFaktorController extends Controller
{
    private const SCHLUESSEL = 'faktor_neu';

    private const MINUTEN = 15;

    public function zeigen(Request $request): Response|RedirectResponse
    {
        // Ersatzcodes gibt es nur direkt nach dem Erzeugen zu sehen
        if ($codes = session('ersatzcodes')) {
            return Inertia::render('Einstellungen/ZweiterFaktor', ['ersatzcodes' => $codes]);
        }
        if (! $geheimnis = $this->neues($request)) {
            return redirect()->route('einstellungen');
        }

        return Inertia::render('Einstellungen/ZweiterFaktor', [
            'bild' => ZweiterFaktor::bild($request->user(), $geheimnis),
            'schluessel' => trim(chunk_split($geheimnis, 4, ' ')),
        ]);
    }

    public function beginnen(Request $request): RedirectResponse
    {
        $this->passwort($request);
        if ($request->user()->faktorAktiv()) {
            return redirect()->route('einstellungen');
        }
        $request->session()->put(self::SCHLUESSEL, ['geheimnis' => ZweiterFaktor::neuesGeheimnis(), 'bis' => now()->addMinutes(self::MINUTEN)->getTimestamp()]);

        return redirect()->route('faktor');
    }

    public function bestaetigen(Request $request): RedirectResponse
    {
        $code = $request->validate(['code' => 'required|string|max:20'])['code'];
        $geheimnis = $this->neues($request);
        if (! $geheimnis || $request->user()->faktorAktiv()) {
            return redirect()->route('einstellungen')->withErrors(['allgemein' => __('Das Einrichten hat zu lange gedauert. Bitte beginne noch einmal.')]);
        }
        if (! $fenster = ZweiterFaktor::fenster($geheimnis, $code)) {
            throw ValidationException::withMessages(['code' => __('Der Code stimmt nicht. Prüfe auch, ob die Uhrzeit auf deinem Gerät und auf dem Server richtig ist.')]);
        }
        $codes = ZweiterFaktor::einschalten($request->user(), $geheimnis, $fenster);
        $request->session()->forget(self::SCHLUESSEL);

        return redirect()->route('faktor')->with('ersatzcodes', $codes)->with('meldung', __('Der zweite Faktor ist eingeschaltet. Andere Geräte sind abgemeldet.'));
    }

    public function ersatzcodes(Request $request): RedirectResponse
    {
        $this->passwort($request);
        if (! $request->user()->faktorAktiv()) {
            return redirect()->route('einstellungen');
        }

        $codes = ZweiterFaktor::neueErsatzcodes($request->user());
        Protokoll::konto($request->user(), Bereich::Anmeldung, ':name hat neue Ersatzcodes erzeugt.', werte: ['name' => $request->user()->name]);

        return redirect()->route('faktor')->with('ersatzcodes', $codes)
            ->with('meldung', __('Hier sind deine neuen Ersatzcodes. Die alten gelten nicht mehr.'));
    }

    public function ausschalten(Request $request): RedirectResponse
    {
        $this->passwort($request);
        ZweiterFaktor::ausschalten($request->user());

        return redirect()->route('einstellungen')->with('meldung', __('Der zweite Faktor ist ausgeschaltet.'));
    }

    private function passwort(Request $request): void
    {
        $request->validate(['aktuell' => 'required|string|max:1000|current_password'], ['aktuell.current_password' => __('Das Passwort stimmt nicht.')]);
    }

    /** Das Geheimnis liegt bis zur Bestätigung nur in der verschlüsselten Sitzung */
    private function neues(Request $request): ?string
    {
        $neu = $request->session()->get(self::SCHLUESSEL);

        return $neu && $neu['bis'] >= now()->getTimestamp() ? $neu['geheimnis'] : null;
    }
}
