<?php

namespace App\Http\Controllers;

use App\Support\Erinnerung;
use App\Support\Mailversand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Welche Erinnerungen jede Person per E-Mail bekommt */
class BenachrichtigungenController extends Controller
{
    public function zeigen(Request $request): Response
    {
        $person = $request->user();

        return Inertia::render('Einstellungen/Benachrichtigungen', [
            'erinnerung' => ['tage' => $person->erinnerung_tage, 'kuendigung' => $person->erinnerung_kuendigung, 'stunde' => $person->erinnerung_stunde],
            'stufen' => Erinnerung::STUFEN,
            'stunden' => Erinnerung::STUNDEN,
            'mailAktiv' => Mailversand::aktiv(),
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

        return back()->with('meldung', $person->erinnerung_tage || $person->erinnerung_kuendigung ? __('Deine Benachrichtigungen sind gespeichert.') : __('Du bekommst keine Erinnerungen mehr per E-Mail.'));
    }
}
