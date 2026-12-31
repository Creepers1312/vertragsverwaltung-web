<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class Mandant extends Model
{
    protected $table = 'mandanten';

    public function mitgliedschaften(): HasMany
    {
        return $this->hasMany(Mitgliedschaft::class);
    }

    public function einladungen(): HasMany
    {
        return $this->hasMany(Einladung::class);
    }
}
