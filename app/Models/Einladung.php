<?php

namespace App\Models;

use App\Enums\Rolle;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['mandant_id', 'email', 'rolle', 'token_hash', 'gueltig_bis'])]
#[Hidden(['token_hash'])]
class Einladung extends Model
{
    public const GUELTIG_TAGE = 7;

    protected $table = 'einladungen';

    protected function casts(): array
    {
        return ['rolle' => Rolle::class, 'gueltig_bis' => 'datetime'];
    }

    public function mandant(): BelongsTo
    {
        return $this->belongsTo(Mandant::class);
    }

    /**
     * Einladung anlegen oder erneuern. Ein früherer Link für dieselbe Adresse gilt danach nicht mehr.
     *
     * @return array{0: self, 1: string} Einladung und vollständiger Link
     */
    public static function ausstellen(Mandant $mandant, string $email, Rolle $rolle): array
    {
        $token = Str::random(48);
        $einladung = self::updateOrCreate(
            ['mandant_id' => $mandant->id, 'email' => Str::lower(trim($email))],
            ['rolle' => $rolle, 'token_hash' => hash('sha256', $token), 'gueltig_bis' => now()->addDays(self::GUELTIG_TAGE)],
        );

        return [$einladung, route('einladung.zeigen', $token)];
    }

    public static function finden(string $token): ?self
    {
        return self::where('token_hash', hash('sha256', $token))->where('gueltig_bis', '>', now())->first();
    }
}
