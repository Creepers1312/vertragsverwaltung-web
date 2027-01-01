<?php

namespace App\Models;

use App\Enums\Rolle;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['mandant_id', 'user_id', 'rolle', 'paperless_token'])]
#[Hidden(['paperless_token'])]
class Mitgliedschaft extends Model
{
    protected $table = 'mitgliedschaften';

    protected function casts(): array
    {
        return ['rolle' => Rolle::class, 'paperless_token' => 'encrypted'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mandant(): BelongsTo
    {
        return $this->belongsTo(Mandant::class);
    }

    /** Die Verträge, die diese Person sehen darf: alle gemeinsamen und die eigenen privaten */
    public function vertraege(): HasMany
    {
        return $this->mandant->vertraege()->where(fn ($q) => $q->where('privat', false)->orWhere('besitzer_id', $this->user_id));
    }

    public function istVerwalter(): bool
    {
        return $this->rolle === Rolle::Verwalter;
    }
}
