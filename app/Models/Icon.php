<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/** Gehört dem ganzen Haushalt. Wo es benutzt wird, darf trotzdem nur zeigen, was über Mitgliedschaft::vertraege() sichtbar ist. */
#[Fillable(['name', 'bild'])]
#[Hidden(['bild'])]
class Icon extends Model
{
    /** Alles außer dem Bild, das nur beim Ausliefern gebraucht wird */
    public const KURZ = ['id', 'name', 'updated_at'];

    /** Ändert sich mit jeder Änderung, deshalb darf der Browser das Bild dauerhaft behalten */
    public function adresse(): string
    {
        return "/vertraege/icons/{$this->id}/bild?stand={$this->updated_at->getTimestamp()}";
    }
}
