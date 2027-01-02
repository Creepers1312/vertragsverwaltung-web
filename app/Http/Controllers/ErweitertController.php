<?php

namespace App\Http\Controllers;

use App\Enums\Bereich;
use App\Models\Mitgliedschaft;
use App\Support\Anzeige;
use App\Support\Protokoll;
use App\Support\Satz;
use App\Support\Sicherung;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sicherungen und Protokoll, nur für Verwalter. Sicherungen enthalten die Daten aller Haushalte,
 * deshalb verwaltet sie allein der Haushalt, der die Anwendung eingerichtet hat.
 */
class ErweitertController extends Controller
{
    private const JE_SEITE = 25;

    public function zeigen(Request $request, Mitgliedschaft $ich): Response
    {
        // Unbekannte Angaben in der Adresse zeigen einfach alles
        $filter = $request->query('bereich');
        $filter = in_array($filter, ['probleme', ...array_column(Bereich::cases(), 'value')], true) ? $filter : '';

        return Inertia::render('Einstellungen/Erweitert', [
            'sicherung' => fn () => $ich->mandant->betreibt() ? [
                'tage' => Sicherung::tage(),
                'stufen' => collect(Sicherung::STUFEN)->push(Sicherung::tage())->unique()->sort()->values(),
                'zuletzt' => Sicherung::text(),
                'fehlt' => Sicherung::fehlt(),
                'dateien' => Sicherung::liste(),
                'auftraege' => Sicherung::auftraege(),
                'ordner' => rtrim((string) config('app.sicherung_ordner'), '/'),
            ] : null,
            'protokoll' => fn () => $this->protokoll($ich, $filter),
            'filter' => $filter,
            'bereiche' => array_map(fn (Bereich $b) => ['wert' => $b->value, 'titel' => $b->titel()], Bereich::cases()),
            'protokollTage' => Protokoll::TAGE,
        ]);
    }

    public function sichern(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $this->nurBetreiber($ich);
        Sicherung::beauftragen('sichern');
        Protokoll::schreiben(Bereich::Sicherung, ':name hat eine Sicherung angefordert.', werte: ['name' => $request->user()->name]);

        return back()->with('meldung', __('Die Sicherung startet gleich und erscheint dann in der Liste.'));
    }

    public function loeschen(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $this->nurBetreiber($ich);
        $this->passwort($request);
        $datei = $request->validate(['datei' => 'required|string|max:200'])['datei'];
        $gefunden = collect(Sicherung::liste())->firstWhere('datei', $datei) ?? abort(404);
        if ($gefunden['neueste']) {
            throw ValidationException::withMessages(['aktuell' => __('Die neueste Sicherung bleibt immer erhalten.')]);
        }
        Sicherung::beauftragen('loeschen', $datei);
        Protokoll::schreiben(Bereich::Sicherung, ':name löscht eine Sicherung.', stufe: 'warnung', details: $datei, werte: ['name' => $request->user()->name]);

        return back()->with('meldung', __('Die Sicherung wird gleich gelöscht.'));
    }

    public function aufbewahrung(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $this->nurBetreiber($ich);
        // Weniger Sicherungen behalten löscht alte, darum gilt dasselbe wie beim Löschen
        $this->passwort($request);
        $tage = (int) $request->validate(['tage' => ['required', 'integer', Rule::in([...Sicherung::STUFEN, Sicherung::tage()])]])['tage'];
        Sicherung::behalten($tage);
        Protokoll::schreiben(Bereich::Sicherung, $tage ? ':name hat eingestellt: :tage tägliche Sicherungen behalten.' : ':name hat die tägliche Sicherung ausgeschaltet.',
            stufe: $tage ? 'info' : 'warnung', werte: ['name' => $request->user()->name, 'tage' => $tage]);

        return back()->with('meldung', $tage ? __('Die Einstellung ist gespeichert.') : __('Die tägliche Sicherung ist ausgeschaltet. Vorhandene Sicherungen bleiben.'));
    }

    private function protokoll(Mitgliedschaft $ich, string $filter): array
    {
        $seite = Protokoll::fuer($ich)
            ->when($filter === 'probleme', fn ($q) => $q->where('stufe', '!=', 'info'))
            ->when($filter && $filter !== 'probleme', fn ($q) => $q->where('bereich', $filter))
            ->orderByDesc('id')->simplePaginate(self::JE_SEITE, pageName: 'seite');

        return [
            'eintraege' => array_map(fn ($e) => [
                'id' => $e->id, 'stufe' => $e->stufe, 'text' => Satz::gespeichert($e->text, json_decode($e->vorlage ?? '', true)),
                'details' => Satz::gespeichert($e->details, json_decode($e->vorlage_details ?? '', true)),
                'bereich' => Bereich::tryFrom($e->bereich)?->titel() ?? $e->bereich,
                'zeit' => Anzeige::zeitpunkt(CarbonImmutable::parse($e->zeitpunkt, 'UTC')),
            ], $seite->items()),
            'seite' => $seite->currentPage(),
            'mehr' => $seite->hasMorePages(),
        ];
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
