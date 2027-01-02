<?php

namespace App\Http\Controllers;

use App\Enums\Bereich;
use App\Enums\Vertragsart;
use App\Exceptions\PaperlessFehler;
use App\Models\Dokument;
use App\Models\Mitgliedschaft;
use App\Support\Paperless;
use App\Support\Protokoll;
use App\Support\Zugriff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Einstellungen der Anbindung: der eigene Zugang für jede Person, Adresse und Erkennung für Verwalter */
class PaperlessController extends Controller
{
    public function zeigen(Mitgliedschaft $ich): Response
    {
        $fehler = null;
        try {
            Paperless::fuer($ich)?->pruefen();
        } catch (PaperlessFehler $e) {
            $fehler = $e->getMessage();
        }

        return Inertia::render('Einstellungen/Paperless', ['verbunden' => (bool) $ich->paperless_token, 'fehler' => $fehler]);
    }

    public function anbindung(Mitgliedschaft $ich): Response
    {
        $fehler = null;
        $typen = $tags = [];
        $zugang = Paperless::fuer($ich);
        if ($zugang) {
            try {
                $zugang->pruefen();
                $liste = fn (array $namen) => array_map(fn ($id, $name) => ['id' => $id, 'name' => $name], array_keys($namen), $namen);
                [$typen, $tags] = [$liste($zugang->namen('document_types')), $liste($zugang->namen('tags'))];
            } catch (PaperlessFehler $e) {
                $fehler = $e->getMessage();
            }
        }

        return Inertia::render('Einstellungen/PaperlessAnbindung', [
            'adresse' => $ich->mandant->paperless_url,
            // Dann fragt die Oberfläche beim Ändern, ob es dasselbe Paperless-ngx bleibt
            'bekannt' => $ich->mandant->paperless_url || $ich->mandant->paperless_typen || $ich->mandant->paperless_tags || Dokument::whereIn('vertrag_id', $ich->vertraege()->select('id'))->exists(),
            'verbunden' => (bool) $ich->paperless_token,
            'fehler' => $fehler,
            'typen' => $typen,
            'tags' => $tags,
            'auswahl' => [
                'typen' => $ich->mandant->paperless_typen,
                'tags' => $ich->mandant->paperless_tags,
                'arten' => (object) $ich->mandant->paperless_arten,
            ],
            'arten' => array_map(fn (Vertragsart $a) => ['wert' => $a->value, 'titel' => $a->titel()], Vertragsart::cases()),
        ]);
    }

    public function adresse(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $url = rtrim(trim($request->validate(['adresse' => 'nullable|string|max:200', 'gleiches' => 'boolean'])['adresse'] ?? ''), '/');
        // Wer die Adresse aus dem Browser kopiert, hat oft noch die Seite dahinter
        $url = preg_replace('#/(dashboard|documents|api|accounts)(/.*)?$#', '', $url);
        $teile = parse_url($url) ?: [];
        $gueltig = in_array($teile['scheme'] ?? '', ['http', 'https'], true) && filter_var($url, FILTER_VALIDATE_URL)
            && ! array_intersect_key($teile, array_flip(['user', 'pass', 'query', 'fragment']));
        if ($url !== '' && ! $gueltig) {
            throw ValidationException::withMessages(['adresse' => __('Bitte eine Adresse wie http://192.168.1.10:8000 angeben.')]);
        }
        if (in_array($teile['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)) {
            throw ValidationException::withMessages(['adresse' => __('Die Anwendung läuft in Docker und erreicht Paperless so nicht. Nimm statt localhost die Adresse des Servers im Heimnetz.')]);
        }

        $mandant = $ich->mandant;
        if ($url === (string) $mandant->paperless_url) {
            return back();
        }
        $anderes = $url !== '' && ! $request->boolean('gleiches');
        DB::transaction(function () use ($mandant, $ich, $url, $anderes) {
            // Schlüssel gehören zur alten Adresse. Ohne das Löschen ginge der Schlüssel jeder Person an die neue.
            $mandant->mitgliedschaften()->update(['paperless_token' => null]);
            $mandant->update(['paperless_url' => $url ?: null]);
            if (! $anderes) {
                return;
            }
            // In einem anderen Paperless-ngx gehören die Nummern zu fremden Dokumenten, die sonst im Haushalt sichtbar würden
            $mandant->update(['paperless_typen' => [], 'paperless_tags' => [], 'paperless_arten' => []]);
            DB::table('paperless_ausgeblendet')->where('mandant_id', $mandant->id)->delete();
            foreach ($mandant->mitgliedschaften()->with('mandant')->get() as $person) {
                Zugriff::als($person);
                Dokument::whereIn('vertrag_id', $person->vertraege()->withTrashed()->select('id'))->delete();
            }
            Zugriff::als($ich);
        });
        Protokoll::schreiben(Bereich::Einstellungen, $url ? ':name hat die Adresse von Paperless geändert.' : ':name hat die Anbindung an Paperless ausgeschaltet.',
            $ich->mandant_id, werte: ['name' => $request->user()->name]);

        return back()->with('meldung', $url ? __('Die Adresse ist gespeichert. Jetzt verbindet jede Person ihren eigenen Zugang.') : __('Die Anbindung ist ausgeschaltet. Paperless-ngx selbst bleibt unverändert.'));
    }

    public function verbinden(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $token = trim($request->validate(['schluessel' => 'required|string|max:200'])['schluessel']);
        if (! $ich->mandant->paperless_url || ! preg_match('/^[\x21-\x7e]+$/', $token)) {
            throw ValidationException::withMessages(['schluessel' => __('Der Schlüssel ist ungültig.')]);
        }
        try {
            (new Paperless($ich->mandant->paperless_url, $token))->pruefen();
        } catch (PaperlessFehler $e) {
            throw ValidationException::withMessages(['schluessel' => $e->getMessage()]);
        }
        $ich->update(['paperless_token' => $token]);

        return back()->with('meldung', __('Dein Paperless-Zugang ist verbunden.'));
    }

    public function trennen(Mitgliedschaft $ich): RedirectResponse
    {
        $ich->update(['paperless_token' => null]);

        return back()->with('meldung', __('Dein Paperless-Zugang ist getrennt.'));
    }

    public function erkennung(Request $request, Mitgliedschaft $ich): RedirectResponse
    {
        $nummern = ['present', 'array', 'max:500'];
        $daten = $request->validate([
            'typen' => $nummern, 'typen.*' => 'integer|min:1',
            'tags' => $nummern, 'tags.*' => 'integer|min:1',
            'arten' => $nummern, 'arten.*' => ['nullable', Rule::enum(Vertragsart::class)],
        ]);
        $arten = array_filter($daten['arten'], fn ($art, $tag) => $art && ctype_digit((string) $tag), ARRAY_FILTER_USE_BOTH);
        $ich->mandant->update([
            'paperless_typen' => array_values(array_unique(array_map(intval(...), $daten['typen']))),
            'paperless_tags' => array_values(array_unique(array_map(intval(...), $daten['tags']))),
            'paperless_arten' => $arten,
        ]);

        return back()->with('meldung', __('Die Zuordnung ist gespeichert.'));
    }
}
