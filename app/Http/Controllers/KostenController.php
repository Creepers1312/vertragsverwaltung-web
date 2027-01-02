<?php

namespace App\Http\Controllers;

use App\Models\Mitgliedschaft;
use App\Models\Vertrag;
use App\Support\Anzeige;
use App\Support\Frist;
use App\Support\Kosten;
use App\Support\Sprache;
use Illuminate\Http\Response as Antwort;
use Inertia\Inertia;
use Inertia\Response;

class KostenController extends Controller
{
    public function zeigen(Mitgliedschaft $ich): Response
    {
        $laufend = $ich->vertraege()->orderBy('name')->get()->reject(fn (Vertrag $v) => $v->lage()->archiv)->values()->toBase();
        $monat = $laufend->sum(fn (Vertrag $v) => $v->monatspreis() ?? 0);

        return Inertia::render('Kosten', [
            'monat' => Anzeige::euro((int) round($monat)),
            'jahr' => Anzeige::euro((int) round($monat * 12)),
            'arten' => Kosten::nachArt($laufend),
            'vorschau' => Kosten::vorschau($laufend, Anzeige::heute()),
            'ohneMonat' => Kosten::ohneMonat($laufend),
            'ohneBetrag' => $laufend->filter(fn (Vertrag $v) => $v->betrag_cent === null)->map(fn (Vertrag $v) => $v->only('id', 'name'))->values(),
        ]);
    }

    /** Alle sichtbaren Verträge als Tabelle, so dass Excel und LibreOffice sie in der Sprache der Person direkt öffnen */
    public function tabelle(Mitgliedschaft $ich): Antwort
    {
        $ausgabe = fopen('php://temp', 'r+');
        $zeile = fn (array $felder) => fputcsv($ausgabe, array_map($this->zelle(...), $felder), Sprache::angabe('trenner'), '"', '', "\r\n");
        $zeile([__('Name'), __('Art'), __('Objekt'), __('Anbieter'), __('Vertragsnummer'), __('Kundennummer'), __('Betrag in Euro'), __('Zahlung alle … Monate'), __('Im Monatsschnitt in Euro'), __('Beginn'), __('Mindestlaufzeit in Monaten'),
            __('Eingetragenes Laufzeitende'), __('Danach'), __('Verlängerung in Monaten'), __('Kündigungsfrist'), __('Kündigen bis'), __('Status'), __('Zuständig'), __('Sichtbar für'), __('Notizen')]);
        $euro = fn (?float $cent) => $cent === null ? '' : Anzeige::zahl($cent / 100, 2, false);
        foreach ($ich->vertraege()->with('zustaendig.user')->orderBy('name')->get() as $v) {
            $zeile([
                $v->name, $v->art->titel(), $v->objekt, $v->anbieter, $v->vertragsnummer, $v->kundennummer, $euro($v->betrag_cent), $v->zahlung_monate ?: __('einmalig'), $euro($v->monatspreis()),
                Anzeige::datum($v->beginn), $v->laufzeit_monate, Anzeige::datum($v->laufzeit_ende), $v->danach?->titel(), $v->verlaengerung_monate,
                $v->frist_wert === null || ! $v->frist_einheit ? '' : Frist::dauer($v->frist_wert, $v->frist_einheit), Anzeige::datum($v->lage()->archiv ? null : ($v->kuendigung_frist ?? $v->frist()->kuendigenBis)),
                $v->lage()->status, $v->zustaendig?->user->name, $v->privat ? __('nur mich') : __('Haushalt'), $v->notizen,
            ]);
        }
        rewind($ausgabe);

        return response("\u{FEFF}".stream_get_contents($ausgabe), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.__('vertraege').'-'.Anzeige::heute()->toDateString().'.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Ein Text wie „=HYPERLINK(…)“ soll im Tabellenprogramm Text bleiben */
    private function zelle(mixed $wert): string
    {
        $wert = (string) $wert;

        return preg_match('/^[\s\x00-\x1f]*[=+\-@]/u', $wert) ? "'".$wert : $wert;
    }
}
