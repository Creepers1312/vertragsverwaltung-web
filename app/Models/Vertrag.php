<?php

namespace App\Models;

use App\Enums\Danach;
use App\Enums\Fristeinheit;
use App\Enums\Stand;
use App\Enums\Stichtag;
use App\Enums\Vertragsart;
use App\Support\Frist;
use App\Support\Lage;
use App\Support\Satz;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Zugriff immer über Mitgliedschaft::vertraege(). Dieselbe Grenze zieht PostgreSQL mit Zeilenregeln.
 */
#[Fillable([
    'name', 'art', 'objekt', 'anbieter', 'vertragsnummer', 'kundennummer', 'notizen', 'zustaendig_id', 'privat', 'icon_id',
    'beginn', 'laufzeit_monate', 'laufzeit_ende', 'danach', 'verlaengerung_monate', 'frist_wert', 'frist_einheit', 'stichtag',
    'betrag_cent', 'zahlung_monate',
])]
class Vertrag extends Model
{
    use SoftDeletes;

    /** Ändert sich eine dieser Angaben, muss die Frist neu geprüft werden */
    public const FRISTANGABEN = ['beginn', 'laufzeit_monate', 'laufzeit_ende', 'danach', 'verlaengerung_monate', 'frist_wert', 'frist_einheit', 'stichtag'];

    protected $table = 'vertraege';

    protected $attributes = ['stand' => 'laufend', 'stichtag' => 'tag'];

    protected function casts(): array
    {
        return [
            'art' => Vertragsart::class, 'danach' => Danach::class, 'frist_einheit' => Fristeinheit::class,
            'beginn' => 'immutable_date', 'laufzeit_ende' => 'immutable_date', 'privat' => 'boolean', 'geprueft' => 'boolean',
            'stand' => Stand::class, 'stichtag' => Stichtag::class, 'behalten_frist' => 'immutable_date', 'spaeter_bis' => 'immutable_date',
            'kuendigung_frist' => 'immutable_date', 'kuendigung_zum' => 'immutable_date', 'verschickt_am' => 'immutable_date', 'endet_am' => 'immutable_date',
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

    public function icon(): BelongsTo
    {
        return $this->belongsTo(Icon::class)->select(Icon::KURZ);
    }

    public function frist(): Frist
    {
        return Frist::fuer($this);
    }

    public function lage(): Lage
    {
        return Lage::fuer($this);
    }

    public function verlauf(): HasMany
    {
        return $this->hasMany(Verlaufseintrag::class);
    }

    public function dokumente(): HasMany
    {
        return $this->hasMany(Dokument::class);
    }

    /** Der Text ist deutsch mit Platzhaltern wie bei Satz::satz(), jede Person liest ihn in ihrer Sprache */
    public function festhalten(string $text, array $werte = []): void
    {
        $satz = Satz::satz($text, $werte);
        $this->verlauf()->create(['user_id' => auth()->id(), 'text' => Satz::deutsch($satz), 'vorlage' => $satz]);
    }

    /** Kündigung vormerken, mit dem Kündigungstag nach den aktuellen Angaben */
    public function kuendigungPlanen(): void
    {
        $frist = $this->frist();
        $this->forceFill(['stand' => Stand::Geplant, 'spaeter_bis' => null, 'behalten_frist' => null, 'kuendigung_frist' => $frist->kuendigenBis,
            'kuendigung_zum' => $frist->kuendigenBis ? $frist->ende : null]);
    }

    /** Durchschnitt im Monat in Cent, null ohne Betrag oder bei einmaliger Zahlung */
    public function monatspreis(): ?float
    {
        return $this->betrag_cent !== null && $this->zahlung_monate ? $this->betrag_cent / $this->zahlung_monate : null;
    }
}
