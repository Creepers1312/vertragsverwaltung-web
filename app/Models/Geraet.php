<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ein angemeldeter Browser einer Person. Angelegt und entfernt wird er nur über App\Support\Geraete. */
#[Fillable(['name', 'merker', 'angemeldet_am', 'zuletzt_am'])]
#[Hidden(['merker'])]
class Geraet extends Model
{
    public $timestamps = false;

    protected $table = 'geraete';

    protected function casts(): array
    {
        return ['angemeldet_am' => 'immutable_datetime', 'zuletzt_am' => 'immutable_datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
