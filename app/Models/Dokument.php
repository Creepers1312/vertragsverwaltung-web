<?php

namespace App\Models;

use App\Enums\Dokumentrolle;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Verweis auf ein Dokument in Paperless-ngx. Die Datei selbst bleibt dort. */
#[Fillable(['user_id', 'paperless_id', 'titel', 'datum', 'rolle', 'fehler'])]
class Dokument extends Model
{
    protected $table = 'dokumente';

    protected function casts(): array
    {
        return ['paperless_id' => 'integer', 'rolle' => Dokumentrolle::class, 'datum' => 'immutable_date'];
    }

    /** bereit, wartet (Paperless-ngx verarbeitet noch) oder fehler. Nach einem Tag fragt die Anwendung nicht mehr nach. */
    public function stand(): string
    {
        return match (true) {
            $this->paperless_id !== null => 'bereit',
            $this->fehler === null && $this->created_at->isAfter(now()->subDay()) => 'wartet',
            default => 'fehler',
        };
    }
}
