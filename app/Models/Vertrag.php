<?php

namespace App\Models;

use App\Enums\Danach;
use App\Enums\Fristeinheit;
use App\Enums\Vertragsart;
use App\Support\Frist;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Zugriff immer über Mitgliedschaft::vertraege(). Dieselbe Grenze zieht PostgreSQL mit Zeilenregeln.
 */
#[Fillable([
    'name', 'art', 'anbieter', 'vertragsnummer', 'kundennummer', 'notizen', 'zustaendig_id', 'privat',
    'beginn', 'laufzeit_monate', 'laufzeit_ende', 'danach', 'verlaengerung_monate', 'frist_wert', 'frist_einheit',
    'betrag_cent', 'zahlung_monate',
])]
class Vertrag extends Model
{
    use SoftDeletes;

    /** Ändert sich eine dieser Angaben, muss die Frist neu geprüft werden */
    public const FRISTANGABEN = ['beginn', 'laufzeit_monate', 'laufzeit_ende', 'danach', 'verlaengerung_monate', 'frist_wert', 'frist_einheit'];

    protected $table = 'vertraege';

    protected function casts(): array
    {
        return [
            'art' => Vertragsart::class, 'danach' => Danach::class, 'frist_einheit' => Fristeinheit::class,
            'beginn' => 'immutable_date', 'laufzeit_ende' => 'immutable_date', 'privat' => 'boolean', 'geprueft' => 'boolean',
        ];
    }

    public function besitzer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'besitzer_id');
    }

    public function zustaendig(): BelongsTo
    {
        return $this->belongsTo(Mitgliedschaft::class, 'zustaendig_id');
    }

    public function frist(): Frist
    {
        return Frist::fuer($this);
    }

    /** Durchschnitt im Monat in Cent, null ohne Betrag oder bei einmaliger Zahlung */
    public function monatspreis(): ?float
    {
        return $this->betrag_cent !== null && $this->zahlung_monate ? $this->betrag_cent / $this->zahlung_monate : null;
    }
}
