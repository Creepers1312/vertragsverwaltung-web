<?php

namespace App\Http\Controllers;

use App\Enums\Dokumentrolle;
use App\Exceptions\PaperlessFehler;
use App\Jobs\DokumentAbholen;
use App\Models\Mitgliedschaft;
use App\Support\Paperless;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Gibt eine Datei direkt an Paperless-ngx weiter. Hier bleibt keine Kopie. */
class HochladenController extends Controller
{
    private const HOECHSTENS_MB = 32;

    /** Erkannt am Inhalt der Datei, nicht an ihrem Namen */
    private const ENDUNGEN = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/tiff' => 'tif'];

    public function zeigen(Mitgliedschaft $ich, int $vertrag): Response
    {
        $v = $ich->vertraege()->findOrFail($vertrag);
        $typen = [];
        $fehler = null;
        $zugang = Paperless::fuer($ich);
        try {
            $typen = $zugang?->namen('document_types') ?? [];
        } catch (PaperlessFehler $e) {
            $fehler = $e->getMessage();
        }

        return Inertia::render('Vertraege/Hochladen', [
            'vertrag' => $v->only('id', 'name', 'privat'),
            'verbunden' => (bool) $zugang,
            'fehler' => $fehler,
            'typen' => array_map(fn ($id, $name) => ['id' => $id, 'name' => $name], array_keys($typen), $typen),
            'endungen' => array_keys(self::ENDUNGEN),
            'hoechstensMb' => self::HOECHSTENS_MB,
        ]);
    }

    public function hochladen(Request $request, Mitgliedschaft $ich, int $vertrag): RedirectResponse
    {
        $v = $ich->vertraege()->findOrFail($vertrag);
        $request->validate([
            'datei' => ['required', 'file', 'mimetypes:'.implode(',', array_keys(self::ENDUNGEN)), 'max:'.self::HOECHSTENS_MB * 1024],
            'titel' => 'required|string|max:120',
            'typ' => 'nullable|integer|min:1',
        ]);
        $titel = trim($request->input('titel'));
        $datei = $request->file('datei');
        try {
            $zugang = Paperless::fuer($ich) ?? throw new PaperlessFehler(__('Verbinde zuerst deinen Paperless-Zugang.'));
            $aufgabe = $zugang->hochladen($datei->getRealPath(), $titel, self::ENDUNGEN[$datei->getMimeType()], $request->integer('typ') ?: null, $v->anbieter);
        } catch (PaperlessFehler $e) {
            throw ValidationException::withMessages(['datei' => $e->getMessage()]);
        }

        $dokument = $v->dokumente()->create(['user_id' => $ich->user_id, 'titel' => $titel, 'rolle' => Dokumentrolle::Sonstiges]);
        $v->festhalten('Dokument hochgeladen: :titel', ['titel' => $titel]);
        DokumentAbholen::dispatch($dokument->id, $ich->id, $aufgabe)->delay(3);

        return redirect()->route('vertrag', $v->id)->with('meldung', __('Die Datei ist bei Paperless angekommen.'));
    }
}
