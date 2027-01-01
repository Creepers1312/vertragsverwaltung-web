<?php

namespace App\Models;

use App\Enums\Dokumentrolle;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Verweis auf ein Dokument in Paperless-ngx. Die Datei selbst bleibt dort. */
#[Fillable(['user_id', 'paperless_id', 'titel', 'datum', 'rolle'])]
class Dokument extends Model
{
    protected $table = 'dokumente';

    protected function casts(): array
    {
        return ['rolle' => Dokumentrolle::class, 'datum' => 'immutable_date'];
    }
}
