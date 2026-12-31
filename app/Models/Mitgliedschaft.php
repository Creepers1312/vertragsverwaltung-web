<?php

namespace App\Models;

use App\Enums\Rolle;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['mandant_id', 'user_id', 'rolle'])]
class Mitgliedschaft extends Model
{
    protected $table = 'mitgliedschaften';

    protected function casts(): array
    {
        return ['rolle' => Rolle::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mandant(): BelongsTo
    {
        return $this->belongsTo(Mandant::class);
    }

    public function istVerwalter(): bool
    {
        return $this->rolle === Rolle::Verwalter;
    }
}
