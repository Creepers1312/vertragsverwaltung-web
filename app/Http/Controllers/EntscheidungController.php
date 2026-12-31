<?php

namespace App\Http\Controllers;

use App\Enums\Stand;
use App\Models\Mitgliedschaft;
use App\Models\Vertrag;
use App\Support\Anzeige;
use App\Support\Lage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Behalten, kündigen oder später entscheiden. Welche Schritte möglich sind, legt Lage fest. */
class EntscheidungController extends Controller
{
    public function __invoke(Request $request, Mitgliedschaft $ich, int $vertrag): RedirectResponse
    {
        $aktion = $request->validate([
            'aktion' => ['required', Rule::in(['behalten', 'spaeter', 'kuendigen', 'verschickt', 'bestaetigt', 'zuruecknehmen'])],
        ])['aktion'];

        $meldung = DB::transaction(function () use ($request, $ich, $vertrag, $aktion) {
            $v = $ich->vertraege()->lockForUpdate()->findOrFail($vertrag);
            $lage = Lage::fuer($v);
            // „frist“ ist der angezeigte Tag. So gilt eine Entscheidung nie für eine Frist, die niemand gesehen hat.
            $gesehen = ! in_array($aktion, ['behalten', 'spaeter'], true) || $request->input('frist') === $lage->datum?->toDateString();
            if (! in_array($aktion, $lage->aktionen, true) || ! $gesehen) {
                throw ValidationException::withMessages(['allgemein' => 'Der Vertrag hat sich inzwischen geändert. Bitte sieh ihn dir noch einmal an.']);
            }

            [$meldung, $eintrag] = $this->{$aktion}($v, $request);
            $v->save();
            $v->festhalten($eintrag);

            return $meldung;
        });

        return back()->with('meldung', $meldung);
    }

    /** @return array{string, string} Meldung und Eintrag für den Verlauf */
    private function behalten(Vertrag $v): array
    {
        $frist = $v->frist();
        $v->forceFill(['behalten_frist' => $frist->kuendigenBis, 'spaeter_bis' => null]);

        return ["{$v->name} bleibt. Vor dem nächsten Kündigungstag wirst du wieder gefragt.", 'Behalten, Kündigungstag '.Anzeige::datum($frist->kuendigenBis)];
    }

    private function spaeter(Vertrag $v): array
    {
        $bis = Lage::spaeterBis($v->frist(), Anzeige::heute());
        $v->forceFill(['spaeter_bis' => $bis]);

        return ["{$v->name} steht am ".Anzeige::datum($bis).' wieder in der Übersicht.', 'Entscheidung verschoben auf '.Anzeige::datum($bis)];
    }

    private function kuendigen(Vertrag $v): array
    {
        $v->kuendigungPlanen();

        return ['Kündigung geplant. Verschicke sie und trage dann das Datum ein.', 'Kündigung geplant'];
    }

    private function verschickt(Vertrag $v, Request $request): array
    {
        $daten = $request->validate([
            'verschickt_am' => ['required', 'date_format:Y-m-d', 'after:1949-12-31', 'before_or_equal:'.Anzeige::heute()->toDateString()],
            'kuendigung_zum' => ['nullable', 'date_format:Y-m-d', 'after:1949-12-31', 'before:2100-01-01'],
        ]);
        $v->forceFill($daten + ['kuendigung_zum' => null, 'stand' => Stand::Verschickt]);

        return ['Verschickt. Trage die Bestätigung ein, sobald sie da ist.', 'Kündigung verschickt am '.Anzeige::datum($v->verschickt_am)];
    }

    private function bestaetigt(Vertrag $v, Request $request): array
    {
        $v->forceFill($request->validate(['endet_am' => ['required', 'date_format:Y-m-d', 'after:1949-12-31', 'before:2100-01-01']]) + ['stand' => Stand::Bestaetigt]);
        $ende = Anzeige::datum($v->endet_am);

        return ["Bestätigt. {$v->name} endet am {$ende} und liegt danach im Archiv.", "Kündigung bestätigt zum {$ende}"];
    }

    private function zuruecknehmen(Vertrag $v): array
    {
        $v->forceFill(['stand' => Stand::Laufend, 'kuendigung_frist' => null, 'kuendigung_zum' => null, 'verschickt_am' => null, 'endet_am' => null]);

        return ["{$v->name} läuft weiter.", 'Kündigung zurückgenommen'];
    }
}
