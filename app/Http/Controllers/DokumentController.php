<?php

namespace App\Http\Controllers;

use App\Enums\Dokumentrolle;
use App\Exceptions\PaperlessFehler;
use App\Models\Dokument;
use App\Models\Mitgliedschaft;
use App\Models\Vertrag;
use App\Support\Anzeige;
use App\Support\Paperless;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response as Antwort;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Dokumente aus Paperless-ngx finden, mit Verträgen verknüpfen und ansehen */
class DokumentController extends Controller
{
    private const ANZEIGEN = 100;

    /** Nur diese Arten zeigt der Browser direkt an, alles andere lädt er herunter */
    private const ANSEHBAR = ['application/pdf', 'image/png', 'image/jpeg', 'image/webp', 'image/gif'];

    public function finden(Request $request, Mitgliedschaft $ich, ?int $vertrag = null): Response
    {
        $ziel = $vertrag ? $ich->vertraege()->with('dokumente')->findOrFail($vertrag) : null;
        $suche = trim($request->validate(['suche' => 'nullable|string|max:200', 'ausgeblendete' => 'nullable|boolean'])['suche'] ?? '');
        $dokumente = [];
        $fehler = null;
        $zugang = Paperless::fuer($ich);
        try {
            if ($zugang) {
                $dokumente = $suche === '' ? $this->unzugeordnet($zugang, $ich, $request->boolean('ausgeblendete')) : $zugang->suchen($suche);
                if ($ziel) {
                    $vorhanden = $ziel->dokumente->pluck('paperless_id')->all();
                    $dokumente = array_values(array_filter($dokumente, fn ($d) => ! in_array($d['id'], $vorhanden, true)));
                }
                $gesamt = count($dokumente);
                $dokumente = $this->mitNamen($zugang, array_slice($dokumente, 0, self::ANZEIGEN));
            }
        } catch (PaperlessFehler $e) {
            $dokumente = [];
            $fehler = $e->getMessage();
        }

        return Inertia::render('Vertraege/Dokumente', [
            'eingerichtet' => (bool) $ich->mandant->paperless_url,
            'verbunden' => (bool) $zugang,
            'erkennung' => (bool) ($ich->mandant->paperless_typen || $ich->mandant->paperless_tags),
            'fehler' => $fehler,
            'suche' => $suche,
            'dokumente' => $dokumente,
            'weitere' => max(0, ($gesamt ?? 0) - self::ANZEIGEN),
            'ausgeblendete' => $request->boolean('ausgeblendete'),
            'anzahlAusgeblendet' => DB::table('paperless_ausgeblendet')->where('mandant_id', $ich->mandant_id)->count(),
            'ziel' => $ziel?->only('id', 'name', 'privat'),
            'vertraege' => $ziel ? [] : $ich->vertraege()->orderBy('name')->get()->map(fn (Vertrag $v) => $v->only('id', 'name', 'anbieter')),
        ]);
    }

    public function verknuepfen(Request $request, Mitgliedschaft $ich, int $vertrag): RedirectResponse
    {
        $v = $ich->vertraege()->findOrFail($vertrag);
        $nummer = (int) $request->validate(['dokument' => 'required|integer|min:1'])['dokument'];
        try {
            self::anhaengen($v, $ich, $nummer);
        } catch (PaperlessFehler $e) {
            throw ValidationException::withMessages(['allgemein' => $e->getMessage()]);
        }

        return redirect()->route('vertrag', $v->id)->with('meldung', __('Das Dokument ist verknüpft.'));
    }

    /** Holt Titel und Datum mit dem Zugang der Person. So lässt sich nur verknüpfen, was sie selbst sehen darf. */
    public static function anhaengen(Vertrag $v, Mitgliedschaft $ich, int $nummer): void
    {
        $zugang = Paperless::fuer($ich) ?? throw new PaperlessFehler(__('Verbinde zuerst deinen Paperless-Zugang.'));
        $d = $zugang->dokument($nummer);
        $dokument = $v->dokumente()->firstOrCreate(['paperless_id' => $d['id']],
            ['user_id' => $ich->user_id, 'titel' => $d['titel'], 'datum' => $d['datum'], 'rolle' => $zugang->rolle($d)]);
        if ($dokument->wasRecentlyCreated) {
            $v->festhalten('Dokument verknüpft: :titel', ['titel' => $d['titel']]);
        }
    }

    public function rolle(Request $request, Mitgliedschaft $ich, int $vertrag, int $dokument): RedirectResponse
    {
        $d = $this->dokument($ich, $vertrag, $dokument)[1];
        $d->update($request->validate(['rolle' => ['required', Rule::enum(Dokumentrolle::class)]]));

        return back();
    }

    public function loesen(Mitgliedschaft $ich, int $vertrag, int $dokument): RedirectResponse
    {
        [$v, $d] = $this->dokument($ich, $vertrag, $dokument);
        $d->delete();
        $v->festhalten('Dokument gelöst: :titel', ['titel' => $d->titel]);

        return back()->with('meldung', $d->stand() === 'fehler' ? __('Der Eintrag ist entfernt.') : __('Die Verknüpfung ist gelöst. In Paperless-ngx bleibt das Dokument erhalten.'));
    }

    /** Vorschau eines verknüpften Dokuments, zuerst mit dem eigenen Zugang, sonst mit dem der Person, die es verknüpft hat */
    public function ansehen(Mitgliedschaft $ich, int $vertrag, int $dokument): StreamedResponse|RedirectResponse
    {
        $d = $this->dokument($ich, $vertrag, $dokument)[1];
        abort_if($d->paperless_id === null, 404);
        $andere = $d->user_id && $d->user_id !== $ich->user_id ? $ich->mandant->mitgliedschaften()->with('mandant')->firstWhere('user_id', $d->user_id) : null;

        return $this->vorschau([$ich, $andere], $d->paperless_id, $d->titel);
    }

    /** Vorschau vor dem Verknüpfen, nur mit dem eigenen Zugang */
    public function ansehenVorab(Mitgliedschaft $ich, int $nummer): StreamedResponse|RedirectResponse
    {
        return $this->vorschau([$ich], $nummer, __('Dokument :nummer', ['nummer' => $nummer]));
    }

    public function ausblenden(Request $request, Mitgliedschaft $ich, int $nummer): RedirectResponse
    {
        $zeile = ['mandant_id' => $ich->mandant_id, 'paperless_id' => $nummer];
        if ($request->isMethod('delete')) {
            DB::table('paperless_ausgeblendet')->where($zeile)->delete();

            return back()->with('meldung', __('Das Dokument erscheint wieder in der Liste.'));
        }
        try {
            // Nur wer ein Dokument sieht, kann es für den Haushalt ausblenden
            (Paperless::fuer($ich) ?? throw new PaperlessFehler(__('Verbinde zuerst deinen Paperless-Zugang.')))->dokument($nummer);
        } catch (PaperlessFehler $e) {
            throw ValidationException::withMessages(['allgemein' => $e->getMessage()]);
        }
        DB::table('paperless_ausgeblendet')->insertOrIgnore($zeile);

        return back()->with('meldung', __('Das Dokument ist ausgeblendet. In Paperless-ngx ändert sich nichts.'));
    }

    /** Angaben für einen neuen Vertrag aus einem Dokument */
    public static function vorschlag(Mitgliedschaft $ich, int $nummer): array
    {
        $zugang = Paperless::fuer($ich) ?? throw new PaperlessFehler(__('Verbinde zuerst deinen Paperless-Zugang.'));
        $d = $zugang->dokument($nummer);
        $arten = array_values(array_intersect_key($ich->mandant->paperless_arten, array_flip($d['tags'])));

        return [
            'id' => $d['id'],
            'titel' => $d['titel'],
            'anbieter' => $d['korrespondent'] ? ($zugang->namen('correspondents')[$d['korrespondent']] ?? null) : null,
            'art' => $arten[0] ?? null,
        ];
    }

    /** @return array{Vertrag, Dokument} */
    private function dokument(Mitgliedschaft $ich, int $vertrag, int $dokument): array
    {
        $v = $ich->vertraege()->findOrFail($vertrag);

        return [$v, $v->dokumente()->findOrFail($dokument)];
    }

    /** Dokumente mit den gewählten Merkmalen, die an keinem sichtbaren Vertrag hängen */
    private function unzugeordnet(Paperless $zugang, Mitgliedschaft $ich, bool $ausgeblendete): array
    {
        $alle = [];
        foreach (['document_type__id__in' => $ich->mandant->paperless_typen, 'tags__id__in' => $ich->mandant->paperless_tags] as $filter => $nummern) {
            if ($nummern) {
                $alle += array_column($zugang->dokumente([$filter => implode(',', $nummern)]), null, 'id');
            }
        }
        $verknuepft = Dokument::whereIn('vertrag_id', $ich->vertraege()->select('id'))->pluck('paperless_id')->all();
        $versteckt = DB::table('paperless_ausgeblendet')->where('mandant_id', $ich->mandant_id)->pluck('paperless_id')->all();
        $alle = array_filter($alle, fn ($d) => ! in_array($d['id'], $verknuepft, true) && in_array($d['id'], $versteckt, true) === $ausgeblendete);
        usort($alle, fn ($a, $b) => [$b['datum'], $b['id']] <=> [$a['datum'], $a['id']]);

        return $alle;
    }

    private function mitNamen(Paperless $zugang, array $dokumente): array
    {
        if (! $dokumente) {
            return [];
        }
        [$typen, $korrespondenten] = [$zugang->namen('document_types'), $zugang->namen('correspondents')];

        return array_map(fn ($d) => [
            'id' => $d['id'], 'titel' => $d['titel'], 'datum' => $d['datum'] ? Anzeige::datum(CarbonImmutable::parse($d['datum'])) : null,
            'typ' => $typen[$d['typ']] ?? null, 'korrespondent' => $korrespondenten[$d['korrespondent']] ?? null,
        ], $dokumente);
    }

    /** @param list<?Mitgliedschaft> $personen in dieser Reihenfolge */
    private function vorschau(array $personen, int $nummer, string $titel): StreamedResponse|RedirectResponse
    {
        $fehler = new PaperlessFehler(__('Verbinde deinen Paperless-Zugang, um das Dokument zu sehen.'));
        foreach (array_filter($personen) as $person) {
            try {
                if ($zugang = Paperless::fuer($person)) {
                    return $this->durchreichen($zugang->vorschau($nummer), $titel);
                }
            } catch (PaperlessFehler $e) {
                $fehler = $e;
            }
        }

        return redirect()->route('paperless.fehler')->withErrors(['allgemein' => $fehler->getMessage()]);
    }

    private function durchreichen(Antwort $antwort, string $titel): StreamedResponse
    {
        $art = strtolower(trim(explode(';', $antwort->header('Content-Type'))[0]));
        $ansehbar = in_array($art, self::ANSEHBAR, true);
        $name = trim(preg_replace('#[/\\\\%\x00-\x1f"]+#', ' ', $titel)) ?: __('Dokument');
        $endung = $art === 'application/pdf' ? '.pdf' : '';
        $strom = $antwort->toPsrResponse()->getBody();

        return response()->stream(function () use ($strom) {
            while (! $strom->eof()) {
                echo $strom->read(65536);
                flush();
            }
        }, 200, [
            'Content-Type' => $ansehbar ? $art : 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition($ansehbar ? 'inline' : 'attachment', $name.$endung, (preg_replace('/[^\x20-\x7e]/', '_', $name) ?: 'Dokument').$endung),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
