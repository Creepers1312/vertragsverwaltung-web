<?php

namespace App\Http\Controllers;

use App\Models\Icon;
use App\Models\Mitgliedschaft;
use App\Models\Vertrag;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Antwort;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Eigene Icons des Haushalts. Alle Zugriffe laufen über den eigenen Mandanten, fremde IDs ergeben 404. */
class IconController extends Controller
{
    private const VORSPANN = 'data:image/png;base64,';

    /** Der Browser verkleinert jedes Bild vorher auf diese Kantenlänge (Iconformular.vue) */
    private const KANTE = 128;

    public function index(Mitgliedschaft $ich): Response
    {
        $benutzt = $ich->vertraege()->whereNotNull('icon_id')->orderBy('name')->get(['id', 'name', 'icon_id'])->groupBy('icon_id');

        return Inertia::render('Vertraege/Icons', [
            'icons' => self::liste($ich)->map(fn (array $i) => $i + ['vertraege' => $benutzt->get($i['id'], collect())->map(fn (Vertrag $v) => $v->name)->values()]),
        ]);
    }

    public function anlegen(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $ich->mandant->icons()->create($this->angaben($request, true));

        return back()->with('meldung', __('Das Icon ist gespeichert.'));
    }

    public function speichern(Request $request, Mitgliedschaft $ich, int $icon): RedirectResponse
    {
        $ich->mandant->icons()->findOrFail($icon)->update($this->angaben($request, false));

        return back()->with('meldung', __('Das Icon ist gespeichert.'));
    }

    public function loeschen(Mitgliedschaft $ich, int $icon): RedirectResponse
    {
        $ich->mandant->icons()->findOrFail($icon)->delete();

        return back()->with('meldung', __('Das Icon ist gelöscht.'));
    }

    public function bild(Mitgliedschaft $ich, int $icon): Antwort
    {
        return response(base64_decode($ich->mandant->icons()->findOrFail($icon)->bild), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }

    /** Alle Icons des Haushalts zum Auswählen */
    public static function liste(Mitgliedschaft $ich): Collection
    {
        return $ich->mandant->icons()->get(Icon::KURZ)->toBase()
            ->map(fn (Icon $i) => ['id' => $i->id, 'name' => $i->name, 'bild' => $i->adresse()])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** Ohne neues Bild bleibt beim Ändern das bisherige */
    private function angaben(Request $request, bool $neu): array
    {
        $daten = $request->validate([
            'name' => 'required|string|max:60',
            'bild' => [$neu ? 'required' : 'nullable', 'bail', 'string', 'max:140000', function (string $feld, mixed $wert, Closure $fehler) {
                if (! $this->istBild($wert)) {
                    $fehler(__('Dieses Bild lässt sich nicht verwenden. Möglich sind PNG, JPG, WebP und SVG.'));
                }
            }],
        ], ['bild.max' => __('Das Bild ist zu groß.')], ['bild' => __('ein Bild')]);

        return ['name' => $daten['name']] + (isset($daten['bild']) ? ['bild' => Str::after($daten['bild'], self::VORSPANN)] : []);
    }

    private function istBild(string $wert): bool
    {
        $inhalt = str_starts_with($wert, self::VORSPANN) ? base64_decode(Str::after($wert, self::VORSPANN), true) : false;
        $masse = $inhalt ? @getimagesizefromstring($inhalt) : false;

        return $masse && $masse[2] === IMAGETYPE_PNG && min($masse[0], $masse[1]) > 0 && max($masse[0], $masse[1]) <= self::KANTE;
    }
}
