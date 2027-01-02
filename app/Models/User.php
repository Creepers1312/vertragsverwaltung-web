<?php

namespace App\Models;

use App\Notifications\PasswortZuruecksetzen;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'darstellung', 'erinnerung_tage', 'erinnerung_kuendigung', 'erinnerung_stunde', 'sprache'])]
#[Hidden(['password', 'remember_token', 'faktor_geheimnis', 'faktor_ersatz', 'email_neu_token'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['sprache' => 'de', 'darstellung' => 'dunkel', 'erinnerung_tage' => '[60, 30, 7, 1]', 'erinnerung_kuendigung' => true, 'erinnerung_stunde' => 7, 'faktor_geheimnis' => null, 'faktor_seit' => null, 'faktor_zuletzt' => 0, 'faktor_ersatz' => '[]',
        'email_neu' => null, 'email_neu_token' => null, 'email_neu_bis' => null];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'erinnerung_tage' => 'array', 'erinnerung_kuendigung' => 'boolean', 'erinnerung_stunde' => 'integer', 'faktor_geheimnis' => 'encrypted', 'faktor_seit' => 'immutable_datetime', 'faktor_ersatz' => 'array',
            'email_neu_bis' => 'immutable_datetime'];
    }

    /** E-Mail-Adressen immer klein, damit Anmeldung und Eindeutigkeit nicht an der Schreibweise hängen */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $wert) => Str::lower(trim($wert)));
    }

    /** Prüft den gespeicherten Wert, ohne ihn zu entschlüsseln */
    public function faktorAktiv(): bool
    {
        return ($this->getAttributes()['faktor_geheimnis'] ?? null) !== null;
    }

    public function mitgliedschaften(): HasMany
    {
        return $this->hasMany(Mitgliedschaft::class);
    }

    public function geraete(): HasMany
    {
        return $this->hasMany(Geraet::class);
    }

    /** Ein offener Link an eine neue Adresse gilt danach nicht mehr. Speichern muss der Aufrufer. */
    public function emailWechselVerwerfen(): static
    {
        return $this->forceFill(['email_neu' => null, 'email_neu_token' => null, 'email_neu_bis' => null]);
    }

    /** Laravel verschickt E-Mails an diese Person in ihrer Sprache */
    public function preferredLocale(): string
    {
        return $this->sprache;
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new PasswortZuruecksetzen($token));
    }
}
