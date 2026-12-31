<?php

namespace App\Models;

use App\Notifications\PasswortZuruecksetzen;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'darstellung', 'erinnerung_tage'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['darstellung' => 'dunkel', 'erinnerung_tage' => '[60, 30, 7, 1]'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'erinnerung_tage' => 'array'];
    }

    /** E-Mail-Adressen immer klein, damit Anmeldung und Eindeutigkeit nicht an der Schreibweise hängen */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $wert) => Str::lower(trim($wert)));
    }

    public function mitgliedschaften(): HasMany
    {
        return $this->hasMany(Mitgliedschaft::class);
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new PasswortZuruecksetzen($token));
    }
}
