<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Was wann von wem an einem Vertrag geändert wurde. Einträge werden nie geändert. */
#[Fillable(['user_id', 'text', 'vorlage'])]
class Verlaufseintrag extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'verlauf';

    protected function casts(): array
    {
        return ['vorlage' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
