<?php

namespace App\Http\Controllers;

use App\Enums\Danach;
use App\Enums\Vertragsart;
use App\Http\Requests\VertragRequest;
use App\Models\Mitgliedschaft;
use App\Models\Vertrag;
use App\Support\Anzeige;
use App\Support\Frist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Alle Zugriffe laufen über $ich->vertraege(): fremde und private Verträge anderer ergeben 404. */
class VertragController extends Controller
{
    private const BALD_TAGE = 90;

    private const ZAHLUNG = [0 => 'einmalig', 1 => 'im Monat', 3 => 'im Vierteljahr', 6 => 'im Halbjahr', 12 => 'im Jahr'];

    public function uebersicht(Mitgliedschaft $ich): Response
    {
        $vertraege = $this->liste($ich);
        $laufend = $vertraege->reject(fn ($v) => $v['fristart'] === Frist::ABGELAUFEN);
        $monat = $laufend->sum('monatCent');

        return Inertia::render('Uebersicht', [
            'anzahl' => $laufend->count(),
            'kostenMonat' => Anzeige::euro((int) round($monat)),
            'kostenJahr' => Anzeige::euro((int) round($monat * 12)),
            'bald' => $laufend->filter(fn ($v) => $v['tage'] !== null && $v['tage'] <= self::BALD_TAGE)->values(),
            'naechster' => $laufend->firstWhere('fristart', Frist::DATUM),
            'offen' => $laufend->filter(fn ($v) => ! $v['geprueft'])->values(),
        ]);
    }

    public function index(Mitgliedschaft $ich): Response
    {
        return Inertia::render('Vertraege/Liste', [
            'vertraege' => $this->liste($ich),
            'arten' => $this->arten(),
            'papierkorb' => $ich->vertraege()->onlyTrashed()->count(),
        ]);
    }

    public function neu(Mitgliedschaft $ich): Response
    {
        return Inertia::render('Vertraege/Formular', $this->auswahl($ich) + ['vertrag' => null]);
    }

    public function anlegen(VertragRequest $request, Mitgliedschaft $ich): RedirectResponse
    {
        $vertrag = new Vertrag($request->angaben());
        $vertrag->mandant_id = $ich->mandant_id;
        $vertrag->besitzer_id = $ich->user_id;
        $vertrag->save();

        return redirect()->route('vertrag', $vertrag->id)->with('meldung', 'Der Vertrag ist gespeichert.');
    }

    public function zeigen(Mitgliedschaft $ich, int $vertrag): Response
    {
        $v = $ich->vertraege()->with(['zustaendig.user', 'besitzer'])->findOrFail($vertrag);

        return Inertia::render('Vertraege/Zeigen', [
            'vertrag' => $this->zeile($v) + [
                'folge' => $v->frist()->folge($v),
                'berechnung' => $this->berechnung($v),
                'preis' => $v->betrag_cent === null ? null : Anzeige::euro($v->betrag_cent).' '.self::ZAHLUNG[$v->zahlung_monate],
                'vertragsnummer' => $v->vertragsnummer,
                'kundennummer' => $v->kundennummer,
                'notizen' => $v->notizen,
                'angelegt' => $v->besitzer->name.', '.$v->created_at->timezone(config('app.anzeige_zeitzone'))->format('d.m.Y'),
            ],
        ]);
    }

    public function bearbeiten(Mitgliedschaft $ich, int $vertrag): Response
    {
        $v = $ich->vertraege()->findOrFail($vertrag);

        return Inertia::render('Vertraege/Formular', $this->auswahl($ich) + [
            'vertrag' => [
                ...$v->only('id', 'name', 'art', 'anbieter', 'vertragsnummer', 'kundennummer', 'notizen', 'privat', 'zustaendig_id',
                    'laufzeit_monate', 'danach', 'verlaengerung_monate', 'frist_wert', 'frist_einheit', 'zahlung_monate'),
                'beginn' => $v->beginn?->toDateString(),
                'laufzeit_ende' => $v->laufzeit_ende?->toDateString(),
                'betrag' => $v->betrag_cent === null ? '' : number_format($v->betrag_cent / 100, 2, ',', ''),
                'meiner' => $v->besitzer_id === $ich->user_id,
            ],
        ]);
    }

    public function speichern(VertragRequest $request, Mitgliedschaft $ich, int $vertrag): RedirectResponse
    {
        $v = $ich->vertraege()->findOrFail($vertrag);
        $v->fill($request->angaben());
        if ($v->isDirty('privat') && $v->besitzer_id !== $ich->user_id) {
            throw ValidationException::withMessages(['privat' => 'Das kann nur die Person ändern, die den Vertrag angelegt hat.']);
        }
        if ($v->isDirty(Vertrag::FRISTANGABEN)) {
            $v->geprueft = false;
        }
        $v->save();

        return redirect()->route('vertrag', $v->id)->with('meldung', 'Die Änderungen sind gespeichert.');
    }

    public function geprueft(Mitgliedschaft $ich, int $vertrag): RedirectResponse
    {
        $v = $ich->vertraege()->findOrFail($vertrag);
        if ($v->frist()->art === Frist::FEHLT) {
            throw ValidationException::withMessages(['allgemein' => 'Es fehlen noch Angaben für die Frist.']);
        }
        $v->forceFill(['geprueft' => true])->save();

        return back()->with('meldung', 'Die Frist gilt jetzt als geprüft.');
    }

    public function loeschen(Mitgliedschaft $ich, int $vertrag): RedirectResponse
    {
        $ich->vertraege()->findOrFail($vertrag)->delete();

        return redirect()->route('vertraege')->with('meldung', 'Der Vertrag liegt im Papierkorb.');
    }

    public function papierkorb(Mitgliedschaft $ich): Response
    {
        return Inertia::render('Vertraege/Papierkorb', [
            'vertraege' => $ich->vertraege()->onlyTrashed()->latest('deleted_at')->get()->map(fn (Vertrag $v) => [
                'id' => $v->id, 'name' => $v->name, 'anbieter' => $v->anbieter, 'art' => $v->art->titel(),
                'geloescht' => $v->deleted_at->timezone(config('app.anzeige_zeitzone'))->format('d.m.Y'),
            ]),
        ]);
    }

    public function wiederherstellen(Mitgliedschaft $ich, int $vertrag): RedirectResponse
    {
        $ich->vertraege()->onlyTrashed()->findOrFail($vertrag)->restore();

        return redirect()->route('vertrag', $vertrag)->with('meldung', 'Der Vertrag ist wieder da.');
    }

    public function endgueltig(Mitgliedschaft $ich, int $vertrag): RedirectResponse
    {
        $ich->vertraege()->onlyTrashed()->findOrFail($vertrag)->forceDelete();

        return back()->with('meldung', 'Der Vertrag ist endgültig gelöscht.');
    }

    /** Alle sichtbaren Verträge, dringendste zuerst, ohne Datum am Ende */
    private function liste(Mitgliedschaft $ich): Collection
    {
        return $ich->vertraege()->with('zustaendig.user')->orderBy('name')->get()
            ->map(fn (Vertrag $v) => $this->zeile($v))
            ->sortBy(fn ($v) => $v['tage'] ?? PHP_INT_MAX)->values()->toBase();
    }

    private function zeile(Vertrag $v): array
    {
        $frist = $v->frist();
        $monat = $v->monatspreis();

        return [
            'id' => $v->id, 'name' => $v->name, 'anbieter' => $v->anbieter, 'art' => $v->art->value, 'artTitel' => $v->art->titel(),
            'privat' => $v->privat, 'zustaendig' => $v->zustaendig?->user->name,
            'monat' => $monat === null ? null : Anzeige::euro((int) round($monat)), 'monatCent' => $monat ?? 0,
            'fristart' => $frist->art, 'fristtitel' => $frist->titel(), 'folge' => $frist->folge($v),
            // Vergangene Enden sind keine anstehenden Termine
            'tage' => $frist->art === Frist::ABGELAUFEN ? null : $frist->tage,
            'geprueft' => $v->geprueft || $frist->art === Frist::ABGELAUFEN,
        ];
    }

    /** Rechenweg der Frist als Zeilen aus Bezeichnung und Wert */
    private function berechnung(Vertrag $v): array
    {
        $frist = $v->frist();
        $offen = 'fehlt noch';

        return array_values(array_filter([
            $v->beginn || ! $v->laufzeit_ende ? ['Vertragsbeginn', Anzeige::datum($v->beginn) ?? $offen] : null,
            $v->laufzeit_ende
                ? ['Eingetragenes Laufzeitende', Anzeige::datum($v->laufzeit_ende)]
                : ['Mindestlaufzeit', match ($v->laufzeit_monate) {
                    null => $offen, 0 => 'keine', default => Anzeige::anzahl($v->laufzeit_monate, 'Monat', 'Monate')
                }],
            ['Danach', match ($v->danach) {
                null => $offen,
                Danach::Unbefristet => 'läuft unbefristet weiter',
                Danach::Verlaengert => 'verlängert sich um '.($v->verlaengerung_monate ? Anzeige::anzahl($v->verlaengerung_monate, 'Monat', 'Monate') : '… '.$offen),
                Danach::Endet => 'endet von selbst',
            }],
            $v->danach === Danach::Endet ? null
                : ['Kündigungsfrist', $v->frist_wert === null ? $offen : ($v->frist_wert ? Frist::dauer($v->frist_wert, $v->frist_einheit) : 'keine')],
            $frist->art === Frist::DATUM ? ['Laufzeit endet am', Anzeige::datum($frist->ende)] : null,
            $frist->art === Frist::DATUM ? ['Kündigung muss da sein bis', Anzeige::datum($frist->kuendigenBis)] : null,
        ]));
    }

    private function auswahl(Mitgliedschaft $ich): array
    {
        return [
            'arten' => $this->arten(),
            'personen' => $ich->mandant->mitgliedschaften()->with('user')->get()
                ->map(fn ($m) => ['id' => $m->id, 'name' => $m->user->name])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
        ];
    }

    private function arten(): array
    {
        return array_map(fn (Vertragsart $a) => ['wert' => $a->value, 'titel' => $a->titel(), 'vorgaben' => (object) $a->vorgaben()], Vertragsart::cases());
    }
}
