<?php

namespace App\Http\Controllers;

use App\Enums\Danach;
use App\Enums\Dokumentrolle;
use App\Enums\Stand;
use App\Enums\Stichtag;
use App\Enums\Vertragsart;
use App\Exceptions\PaperlessFehler;
use App\Http\Requests\VertragRequest;
use App\Models\Mitgliedschaft;
use App\Models\Vertrag;
use App\Support\Anzeige;
use App\Support\Frist;
use App\Support\Satz;
use App\Support\Sicherung;
use App\Support\Sprache;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Alle Zugriffe laufen über $ich->vertraege(): fremde und private Verträge anderer ergeben 404. */
class VertragController extends Controller
{
    public function uebersicht(Mitgliedschaft $ich): Response
    {
        $laufend = $this->liste($ich)->reject(fn ($v) => $v['archiv']);
        $monat = $laufend->sum('monatCent');
        $entscheiden = $laufend->filter(fn ($v) => $v['entscheiden']);
        $kuendigungen = $laufend->filter(fn ($v) => in_array($v['stand'], [Stand::Geplant->value, Stand::Verschickt->value], true));

        return Inertia::render('Uebersicht', [
            'anzahl' => $laufend->count(),
            'sicherungFehlt' => $ich->istVerwalter() && Sicherung::fehlt(),
            'kostenMonat' => Anzeige::euro((int) round($monat)),
            'kostenJahr' => Anzeige::euro((int) round($monat * 12)),
            'entscheiden' => $entscheiden->values(),
            'kuendigungen' => $kuendigungen->values(),
            'pruefen' => $laufend->filter(fn ($v) => $v['pruefen'] && ! $v['entscheiden'] && $v['stand'] === Stand::Laufend->value)->values(),
        ]);
    }

    /** Alles mit Datum in zeitlicher Reihenfolge, dazu verschickte Kündigungen ohne Bestätigung */
    public function termine(Mitgliedschaft $ich): Response
    {
        $laufend = $this->liste($ich)->reject(fn ($v) => $v['archiv']);

        return Inertia::render('Termine', [
            'monate' => $laufend->whereNotNull('tage')->groupBy(fn ($v) => substr($v['datum'], 0, 7))
                ->map(fn ($v, $monat) => ['titel' => Anzeige::monat(CarbonImmutable::parse("{$monat}-01")), 'vertraege' => $v->values()])->values(),
            'warten' => $laufend->where('stand', Stand::Verschickt->value)->values(),
        ]);
    }

    public function index(Mitgliedschaft $ich): Response
    {
        return Inertia::render('Vertraege/Liste', [
            'vertraege' => $this->liste($ich),
            'arten' => $this->arten(),
            'paperless' => (bool) $ich->mandant->paperless_url,
            'papierkorb' => $ich->vertraege()->onlyTrashed()->count(),
        ]);
    }

    public function neu(Request $request, Mitgliedschaft $ich): Response|RedirectResponse
    {
        $dokument = null;
        if ($nummer = (int) ($request->validate(['dokument' => 'nullable|integer|min:1'])['dokument'] ?? 0)) {
            try {
                $dokument = DokumentController::vorschlag($ich, $nummer);
            } catch (PaperlessFehler $e) {
                return redirect()->route('dokumente')->withErrors(['allgemein' => $e->getMessage()]);
            }
        }

        return Inertia::render('Vertraege/Formular', $this->auswahl($ich) + ['vertrag' => null, 'dokument' => $dokument]);
    }

    public function anlegen(VertragRequest $request, Mitgliedschaft $ich): RedirectResponse
    {
        $vertrag = new Vertrag($request->angaben());
        $vertrag->mandant_id = $ich->mandant_id;
        $vertrag->besitzer_id = $ich->user_id;
        $vertrag->save();
        $this->objektAngleichen($ich, $vertrag->objekt);
        $vertrag->festhalten('Angelegt');
        if ($nummer = $request->validated('dokument')) {
            try {
                DokumentController::anhaengen($vertrag, $ich, (int) $nummer);
            } catch (PaperlessFehler $e) {
                // Der Vertrag ist wichtiger als die Verknüpfung, sie lässt sich nachholen
                return redirect()->route('vertrag', $vertrag->id)->with('meldung', __('Der Vertrag ist gespeichert.'))
                    ->withErrors(['allgemein' => __('Das Dokument ließ sich nicht verknüpfen: :grund', ['grund' => $e->getMessage()])]);
            }
        }

        return redirect()->route('vertrag', $vertrag->id)->with('meldung', __('Der Vertrag ist gespeichert.'));
    }

    public function zeigen(Mitgliedschaft $ich, int $vertrag): Response
    {
        $v = $ich->vertraege()->with(['zustaendig.user', 'icon', 'dokumente' => fn ($q) => $q->orderByDesc('datum')->orderByDesc('id'), 'verlauf' => fn ($q) => $q->latest('id')->with('user')])->findOrFail($vertrag);

        return Inertia::render('Vertraege/Zeigen', [
            'vertrag' => $this->zeile($v) + [
                'berechnung' => $this->berechnung($v),
                'preis' => $v->betrag_cent === null ? null : Satz::zeigen($this->preis($v->betrag_cent, $v->zahlung_monate)),
                'monatlich' => $v->zahlung_monate === 1,
                'vertragsnummer' => $v->vertragsnummer,
                'kundennummer' => $v->kundennummer,
                'notizen' => $v->notizen,
                'dokumente' => $v->dokumente->map(fn ($d) => ['id' => $d->id, 'titel' => $d->titel, 'datum' => Anzeige::datum($d->datum), 'rolle' => $d->rolle->value, 'stand' => $d->stand(), 'fehler' => Satz::gespeichert($d->fehler)]),
                'verlauf' => $v->verlauf->map(fn ($e) => [
                    'id' => $e->id, 'text' => Satz::gespeichert($e->text, $e->vorlage),
                    'wann' => $e->created_at->timezone(config('app.anzeige_zeitzone'))->format(Sprache::angabe('datum')).($e->user ? ', '.$e->user->name : ''),
                ]),
            ],
            'rollen' => array_map(fn (Dokumentrolle $r) => ['wert' => $r->value, 'titel' => $r->titel()], Dokumentrolle::cases()),
            'paperless' => (bool) $ich->mandant->paperless_url,
        ]);
    }

    public function bearbeiten(Mitgliedschaft $ich, int $vertrag): Response
    {
        $v = $ich->vertraege()->findOrFail($vertrag);

        return Inertia::render('Vertraege/Formular', $this->auswahl($ich) + [
            'vertrag' => [
                ...$v->only('id', 'name', 'art', 'objekt', 'anbieter', 'vertragsnummer', 'kundennummer', 'notizen', 'privat', 'zustaendig_id', 'icon_id',
                    'laufzeit_monate', 'danach', 'verlaengerung_monate', 'frist_wert', 'frist_einheit', 'stichtag', 'zahlung_monate'),
                'beginn' => $v->beginn?->toDateString(),
                'laufzeit_ende' => $v->laufzeit_ende?->toDateString(),
                'betrag' => $v->betrag_cent === null ? '' : Anzeige::zahl($v->betrag_cent / 100, 2, false),
                'hatDokumente' => $v->dokumente()->exists(),
                'meiner' => $v->besitzer_id === $ich->user_id,
            ],
        ]);
    }

    public function speichern(VertragRequest $request, Mitgliedschaft $ich, int $vertrag): RedirectResponse
    {
        $v = $ich->vertraege()->findOrFail($vertrag);
        $v->fill($request->angaben());
        if ($v->isDirty('privat') && $v->besitzer_id !== $ich->user_id) {
            throw ValidationException::withMessages(['privat' => __('Das kann nur die Person ändern, die den Vertrag angelegt hat.')]);
        }
        if ($v->isDirty(Vertrag::FRISTANGABEN)) {
            $v->geprueft = false;
            $v->spaeter_bis = null;
            if ($v->stand === Stand::Geplant) {
                $v->kuendigungPlanen();
            }
        }
        $eintrag = $this->aenderungen($v);
        $v->save();
        $this->objektAngleichen($ich, $v->objekt);
        if ($eintrag) {
            $v->festhalten('Geändert: :angaben', ['angaben' => Satz::liste($eintrag)]);
        }

        return redirect()->route('vertrag', $v->id)->with('meldung', __('Die Änderungen sind gespeichert.'));
    }

    public function geprueft(Mitgliedschaft $ich, int $vertrag): RedirectResponse
    {
        $v = $ich->vertraege()->findOrFail($vertrag);
        if ($v->frist()->art === Frist::FEHLT) {
            throw ValidationException::withMessages(['allgemein' => __('Es fehlen noch Angaben für die Frist.')]);
        }
        $v->forceFill(['geprueft' => true])->save();
        $v->festhalten('Frist geprüft');

        return back()->with('meldung', __('Die Frist gilt jetzt als geprüft.'));
    }

    public function loeschen(Request $request, Mitgliedschaft $ich, int $vertrag): RedirectResponse
    {
        $v = $ich->vertraege()->findOrFail($vertrag);
        $v->delete();
        $v->festhalten('In den Papierkorb gelegt');

        // Gelöscht wird auch aus Listen. Nur die Seite des Vertrags selbst gibt es danach nicht mehr.
        $ziel = url()->previousPath() === "/vertraege/{$v->id}" || ! $request->headers->has('referer') ? redirect()->route('vertraege') : back();

        return $ziel->with('meldung', __('Der Vertrag liegt im Papierkorb.'));
    }

    public function papierkorb(Mitgliedschaft $ich): Response
    {
        return Inertia::render('Vertraege/Papierkorb', [
            'vertraege' => $ich->vertraege()->onlyTrashed()->latest('deleted_at')->get()->map(fn (Vertrag $v) => [
                'id' => $v->id, 'name' => $v->name, 'anbieter' => $v->anbieter, 'art' => $v->art->titel(),
                'geloescht' => $v->deleted_at->timezone(config('app.anzeige_zeitzone'))->format(Sprache::angabe('datum')),
            ]),
        ]);
    }

    public function wiederherstellen(Mitgliedschaft $ich, int $vertrag): RedirectResponse
    {
        $v = $ich->vertraege()->onlyTrashed()->findOrFail($vertrag);
        $v->restore();
        $v->festhalten('Wiederhergestellt');

        return redirect()->route('vertrag', $vertrag)->with('meldung', __('Der Vertrag ist wieder da.'));
    }

    public function endgueltig(Mitgliedschaft $ich, int $vertrag): RedirectResponse
    {
        $ich->vertraege()->onlyTrashed()->findOrFail($vertrag)->forceDelete();

        return back()->with('meldung', __('Der Vertrag ist endgültig gelöscht.'));
    }

    /** Alle sichtbaren Verträge, dringendste zuerst, ohne Datum am Ende */
    private function liste(Mitgliedschaft $ich): Collection
    {
        return $ich->vertraege()->with(['zustaendig.user', 'icon'])->withExists('dokumente')->orderBy('name')->get()
            ->map(fn (Vertrag $v) => $this->zeile($v) + ['ohneDokument' => ! $v->dokumente_exists, 'ohneBetrag' => $v->betrag_cent === null])
            ->sortBy(fn ($v) => $v['tage'] ?? PHP_INT_MAX)->values()->toBase();
    }

    private function zeile(Vertrag $v): array
    {
        $lage = $v->lage();
        $monat = $v->monatspreis();

        return [
            'id' => $v->id, 'name' => $v->name, 'anbieter' => $v->anbieter, 'art' => $v->art->value, 'artTitel' => $v->art->titel(), 'objekt' => $v->objekt,
            'icon' => $v->icon?->adresse(), 'privat' => $v->privat, 'zustaendig' => $v->zustaendig?->user->name,
            'monat' => $monat === null ? null : Anzeige::euro((int) round($monat)), 'monatCent' => $monat ?? 0,
            'stand' => $v->stand->value, 'unvollstaendig' => $v->frist()->art === Frist::FEHLT,
            'titel' => $lage->titel, 'folge' => $lage->folge, 'status' => $lage->status, 'farbe' => $lage->farbe,
            'datum' => $lage->datum?->toDateString(), 'datumText' => Anzeige::datum($lage->datum), 'tage' => $lage->tage,
            'aktionen' => $lage->aktionen, 'entscheiden' => $lage->entscheiden, 'pruefen' => $lage->pruefen, 'archiv' => $lage->archiv,
            'heute' => Anzeige::heute()->toDateString(), 'kuendigungZum' => $v->kuendigung_zum?->toDateString(),
        ];
    }

    /** Geänderte Angaben für den Verlauf, beim Preis mit altem und neuem Wert */
    private function aenderungen(Vertrag $v): array
    {
        $namen = [
            'name' => Satz::satz('Name'), 'art' => Satz::satz('Vertragsart'), 'objekt' => Satz::satz('Objekt'), 'anbieter' => Satz::satz('Anbieter'),
            'vertragsnummer' => Satz::satz('Vertragsnummer'), 'kundennummer' => Satz::satz('Kundennummer'),
            'notizen' => Satz::satz('Notizen'), 'privat' => Satz::satz('Sichtbarkeit'), 'zustaendig_id' => Satz::satz('Zuständigkeit'),
            'icon_id' => Satz::satz('Icon'), 'beginn' => Satz::satz('Vertragsbeginn'),
            'laufzeit_monate' => Satz::satz('Mindestlaufzeit'), 'laufzeit_ende' => Satz::satz('Laufzeitende'), 'danach' => Satz::satz('Verhalten nach der Laufzeit'),
            'verlaengerung_monate' => Satz::satz('Verlängerung'), 'frist_wert' => Satz::satz('Kündigungsfrist'),
            'frist_einheit' => Satz::satz('Kündigungsfrist'), 'stichtag' => Satz::satz('Kündigungstermin'),
        ];
        $teile = array_values(array_unique(array_intersect_key($namen, $v->getDirty()), SORT_REGULAR));
        if ($v->isDirty(['betrag_cent', 'zahlung_monate'])) {
            $teile[] = Satz::satz('Preis von :alt auf :neu', [
                'alt' => $this->preis($v->getOriginal('betrag_cent'), $v->getOriginal('zahlung_monate')),
                'neu' => $this->preis($v->betrag_cent, $v->zahlung_monate),
            ]);
        }

        return $teile;
    }

    private function preis(?int $cent, int $abstand): array
    {
        if ($cent === null) {
            return Satz::satz('ohne Betrag');
        }
        $werte = ['betrag' => Satz::euro($cent)];

        return match ($abstand) {
            0 => Satz::satz(':betrag einmalig', $werte),
            1 => Satz::satz(':betrag im Monat', $werte),
            3 => Satz::satz(':betrag im Vierteljahr', $werte),
            6 => Satz::satz(':betrag im Halbjahr', $werte),
            12 => Satz::satz(':betrag im Jahr', $werte),
        };
    }

    /** Rechenweg der Frist als Zeilen aus Bezeichnung und Wert */
    private function berechnung(Vertrag $v): array
    {
        $frist = $v->frist();
        $offen = __('fehlt noch');
        // Nach einer Kündigung zählt nicht mehr der nächste Kündigungstag, sondern der festgehaltene
        $naechste = $v->stand === Stand::Laufend && $frist->art === Frist::DATUM;

        return array_values(array_filter([
            $v->beginn || ! $v->laufzeit_ende ? [__('Vertragsbeginn'), Anzeige::datum($v->beginn) ?? $offen] : null,
            $v->laufzeit_ende
                ? [__('Eingetragenes Laufzeitende'), Anzeige::datum($v->laufzeit_ende)]
                : [__('Mindestlaufzeit'), match ($v->laufzeit_monate) {
                    null => $offen, 0 => __('keine'), default => Anzeige::anzahl($v->laufzeit_monate, 'Monat', 'Monate')
                }],
            [__('Danach'), match ($v->danach) {
                null => $offen,
                Danach::Unbefristet => __('läuft unbefristet weiter'),
                Danach::Verlaengert => $v->verlaengerung_monate
                    ? __('verlängert sich um :dauer', ['dauer' => Anzeige::anzahl($v->verlaengerung_monate, 'Monat', 'Monate')]) : __('verlängert sich um … fehlt noch'),
                Danach::Endet => __('endet von selbst'),
            }],
            $v->danach === Danach::Endet ? null
                : [__('Kündigungsfrist'), $v->frist_wert === null ? $offen : ($v->frist_wert ? Frist::dauer($v->frist_wert, $v->frist_einheit) : __('keine'))],
            $v->danach === Danach::Unbefristet && $v->stichtag !== Stichtag::Tag ? [__('Kündigung möglich'), $v->stichtag->titel()] : null,
            $naechste ? [__('Laufzeit endet am'), Anzeige::datum($frist->ende)] : null,
            $naechste ? [__('Kündigung muss da sein bis'), Anzeige::datum($frist->kuendigenBis)] : null,
        ]));
    }

    private function auswahl(Mitgliedschaft $ich): array
    {
        return [
            'arten' => $this->arten(),
            'icons' => IconController::liste($ich),
            'objekte' => $this->objekte($ich)->sort(SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'personen' => $ich->mandant->mitgliedschaften()->with('user')->get()
                ->map(fn ($m) => ['id' => $m->id, 'name' => $m->user->name])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
        ];
    }

    /** Bereits benutzte Objekte aus den Verträgen, die diese Person sehen darf */
    private function objekte(Mitgliedschaft $ich): Collection
    {
        return $ich->vertraege()->whereNotNull('objekt')->distinct()->pluck('objekt')->toBase();
    }

    /** „auto“ und „Auto“ sind dasselbe Objekt, die zuletzt eingegebene Schreibweise gilt für alle sichtbaren Verträge */
    private function objektAngleichen(Mitgliedschaft $ich, ?string $objekt): void
    {
        $andere = $this->objekte($ich)->filter(fn (string $o) => $o !== $objekt && Str::lower($o) === Str::lower((string) $objekt));
        if ($andere->isNotEmpty()) {
            $ich->vertraege()->whereIn('objekt', $andere)->update(['objekt' => $objekt]);
        }
    }

    private function arten(): array
    {
        return array_map(fn (Vertragsart $a) => ['wert' => $a->value, 'titel' => $a->titel(), 'vorgaben' => (object) $a->vorgaben()], Vertragsart::cases());
    }
}
