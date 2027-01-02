<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'paperless_url', 'paperless_typen', 'paperless_tags', 'paperless_arten'])]
class Mandant extends Model
{
    protected $table = 'mandanten';

    protected $attributes = ['paperless_typen' => '[]', 'paperless_tags' => '[]', 'paperless_arten' => '{}'];

    protected function casts(): array
    {
        return ['paperless_typen' => 'array', 'paperless_tags' => 'array', 'paperless_arten' => 'array'];
    }

    /** Der zuerst eingerichtete Haushalt betreibt die Anwendung und kümmert sich um alles, was die ganze Installation betrifft */
    public function betreibt(): bool
    {
        return $this->id === self::min('id');
    }

    public function mitgliedschaften(): HasMany
    {
        return $this->hasMany(Mitgliedschaft::class);
    }

    /** Enthält auch private Verträge, für Anzeigen deshalb Mitgliedschaft::vertraege() verwenden */
    public function vertraege(): HasMany
    {
        return $this->hasMany(Vertrag::class);
    }

    public function icons(): HasMany
    {
        return $this->hasMany(Icon::class);
    }

    public function einladungen(): HasMany
    {
        return $this->hasMany(Einladung::class);
    }
}
