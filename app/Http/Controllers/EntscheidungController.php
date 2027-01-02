<?php

namespace App\Http\Controllers;

use App\Enums\Stand;
use App\Models\Mitgliedschaft;
use App\Models\Vertrag;
use App\Support\Anzeige;
use App\Support\Lage;
use App\Support\Satz;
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
                throw ValidationException::withMessages(['allgemein' => __('Der Vertrag hat sich inzwischen geändert. Bitte sieh ihn dir noch einmal an.')]);
            }

            [$meldung, $eintrag, $werte] = $this->{$aktion}($v, $request);
            $v->save();
            $v->festhalten($eintrag, $werte);

            return $meldung;
        });

        return back()->with('meldung', $meldung);
    }

    /** @return array{string, string, array} Meldung, dann Text und Werte für den Verlauf */
    private function behalten(Vertrag $v): array
    {
        $frist = $v->frist();
        $v->forceFill(['behalten_frist' => $frist->kuendigenBis, 'spaeter_bis' => null]);

        return [__(':name bleibt. Vor dem nächsten Kündigungstag wirst du wieder gefragt.', ['name' => $v->name]),
            Satz::text('Behalten, Kündigungstag :tag'), ['tag' => Satz::datum($frist->kuendigenBis)]];
    }

    private function spaeter(Vertrag $v): array
    {
        $bis = Lage::spaeterBis($v->frist(), Anzeige::heute());
        $v->forceFill(['spaeter_bis' => $bis]);

        return [__(':name steht am :tag wieder in der Übersicht.', ['name' => $v->name, 'tag' => Anzeige::datum($bis)]),
            Satz::text('Entscheidung verschoben auf :tag'), ['tag' => Satz::datum($bis)]];
    }

    private function kuendigen(Vertrag $v): array
    {
        $v->kuendigungPlanen();

        return [__('Kündigung geplant. Verschicke sie und trage dann das Datum ein.'), Satz::text('Kündigung geplant'), []];
    }

    private function verschickt(Vertrag $v, Request $request): array
    {
        $daten = $request->validate([
            'verschickt_am' => ['required', 'date_format:Y-m-d', 'after:1949-12-31', 'before_or_equal:'.Anzeige::heute()->toDateString()],
            'kuendigung_zum' => ['nullable', 'date_format:Y-m-d', 'after:1949-12-31', 'before:2100-01-01'],
        ]);
        $v->forceFill($daten + ['kuendigung_zum' => null, 'stand' => Stand::Verschickt]);

        return [__('Verschickt. Trage die Bestätigung ein, sobald sie da ist.'), Satz::text('Kündigung verschickt am :tag'), ['tag' => Satz::datum($v->verschickt_am)]];
    }

    private function bestaetigt(Vertrag $v, Request $request): array
    {
        $v->forceFill($request->validate(['endet_am' => ['required', 'date_format:Y-m-d', 'after:1949-12-31', 'before:2100-01-01']]) + ['stand' => Stand::Bestaetigt]);

        return [__('Bestätigt. :name endet am :tag und liegt danach im Archiv.', ['name' => $v->name, 'tag' => Anzeige::datum($v->endet_am)]),
            Satz::text('Kündigung bestätigt zum :tag'), ['tag' => Satz::datum($v->endet_am)]];
    }

    private function zuruecknehmen(Vertrag $v): array
    {
        $v->forceFill(['stand' => Stand::Laufend, 'kuendigung_frist' => null, 'kuendigung_zum' => null, 'verschickt_am' => null, 'endet_am' => null]);

        return [__(':name läuft weiter.', ['name' => $v->name]), Satz::text('Kündigung zurückgenommen'), []];
    }
}
