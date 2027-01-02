<?php

namespace App\Http\Requests;

use App\Enums\Danach;
use App\Enums\Fristeinheit;
use App\Enums\Stichtag;
use App\Enums\Vertragsart;
use App\Models\Mitgliedschaft;
use App\Support\Sprache;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Pflicht sind nur Name und Vertragsart. Fehlt etwas für die Frist, gilt der Vertrag als unvollständig. */
class VertragRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Schreibweise der Sprache, auf Deutsch 1.234,56 oder 1.234
        $betrag = $this->input('betrag');
        if (is_string($betrag)) {
            $betrag = preg_replace('/[\s€]/u', '', $betrag);
            [$komma, $tausender] = [Sprache::angabe('komma'), Sprache::angabe('tausender')];
            if (str_contains((string) $betrag, $komma) || preg_match('/^\d{1,3}('.preg_quote($tausender, '/').'\d{3})+$/', (string) $betrag)) {
                $betrag = str_replace([$tausender, $komma], ['', '.'], $betrag);
            }
            $this->merge(['betrag' => $betrag === '' ? null : $betrag]);
        }
    }

    public function rules(): array
    {
        $datum = ['nullable', 'date_format:Y-m-d', 'after:1949-12-31', 'before:2100-01-01'];

        return [
            'name' => 'required|string|max:150',
            'art' => ['required', Rule::enum(Vertragsart::class)],
            'objekt' => 'nullable|string|max:60',
            'anbieter' => 'nullable|string|max:150',
            'vertragsnummer' => 'nullable|string|max:100',
            'kundennummer' => 'nullable|string|max:100',
            'notizen' => 'nullable|string|max:5000',
            'dokument' => 'nullable|integer|min:1',
            'privat' => 'required|boolean',
            'zustaendig_id' => ['nullable', 'integer', Rule::in(app(Mitgliedschaft::class)->mandant->mitgliedschaften()->pluck('id'))],
            'icon_id' => ['nullable', 'integer', Rule::in(app(Mitgliedschaft::class)->mandant->icons()->pluck('id'))],
            'beginn' => $datum,
            'laufzeit_monate' => 'nullable|integer|between:0,600',
            'laufzeit_ende' => $datum,
            'danach' => ['nullable', Rule::enum(Danach::class)],
            'verlaengerung_monate' => 'nullable|integer|between:1,120',
            'frist_wert' => 'nullable|integer|between:0,365',
            'frist_einheit' => ['required', Rule::enum(Fristeinheit::class)],
            'stichtag' => ['required', Rule::enum(Stichtag::class)],
            'betrag' => ['nullable', 'string', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
            'zahlung_monate' => 'required|integer|in:0,1,3,6,12',
        ];
    }

    /** Geprüfte Angaben in der Form, in der sie gespeichert werden */
    public function angaben(): array
    {
        $daten = $this->safe()->except(['betrag', 'dokument']);
        $betrag = $this->validated('betrag');
        $daten['betrag_cent'] = $betrag === null ? null : (int) round((float) $betrag * 100);
        $daten['objekt'] = Str::squish($daten['objekt'] ?? '') ?: null;
        if ($daten['privat']) {
            $daten['zustaendig_id'] = null;
        }
        // Angaben, die zur Auswahl nicht passen, sollen nicht unsichtbar mitrechnen
        if (($daten['danach'] ?? null) !== Danach::Verlaengert->value) {
            $daten['verlaengerung_monate'] = null;
        }
        if (($daten['danach'] ?? null) !== Danach::Unbefristet->value) {
            $daten['stichtag'] = Stichtag::Tag->value;
        }
        if (($daten['danach'] ?? null) === Danach::Endet->value) {
            $daten['frist_wert'] = null;
        }

        return $daten;
    }
}
