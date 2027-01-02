<?php

namespace App\Support;

use App\Models\Geraet;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Angemeldete Geräte. Die Sitzung merkt sich nur die Nummer ihres Eintrags. Ist der Eintrag weg, ist das Gerät
 * abgemeldet, auch wenn dort „Angemeldet bleiben“ gewählt war.
 */
final class Geraete
{
    private const UNBEKANNT = 'Unbekanntes Gerät';

    private const SCHLUESSEL = 'geraet';

    /** So lange gilt „Angemeldet bleiben“, wie das Cookie von Laravel */
    private const MERKEN_TAGE = 400;

    /** So genau ist „zuletzt aktiv“, damit nicht jede Anfrage schreibt */
    private const GENAU_MINUTEN = 5;

    /** Dieses Gerät anmelden. Passwort und Code sind hier schon geprüft, siehe Anmeldung. */
    public static function anmelden(User $user, bool $merken): void
    {
        $token = $merken ? Str::random(60) : null;
        $geraet = self::anlegen($user, $token);
        self::einloggen($user, $token);
        session()->put(self::SCHLUESSEL, $geraet->id);
    }

    /** Nach einem neuen Passwort: andere Geräte abmelden, dieses bleibt angemeldet und bekommt neue Schlüssel */
    public static function erneuern(User $user): void
    {
        self::andereAbmelden($user);
        $geraet = $user->geraete()->find(self::nummer());
        $token = $geraet?->merker ? Str::random(60) : null;
        if ($token) {
            $geraet->update(['merker' => self::pruefsumme($token), 'angemeldet_am' => now()]);
        }
        self::einloggen($user, $token);
    }

    /** Gehört zur laufenden Sitzung noch ein Eintrag? Hält dabei fest, wann das Gerät zuletzt benutzt wurde. */
    public static function pruefen(User $user): bool
    {
        if (self::nummer() === null) {
            // Sitzung aus der Zeit vor dieser Liste
            session()->put(self::SCHLUESSEL, self::anlegen($user, null)->id);

            return true;
        }
        $geraet = $user->geraete()->find(self::nummer());
        if ($geraet && $geraet->zuletzt_am < now()->subMinutes(self::GENAU_MINUTEN)) {
            $geraet->update(['zuletzt_am' => now(), 'name' => self::name()]);
        }

        return $geraet !== null;
    }

    /** Anmeldung über „Angemeldet bleiben“ */
    public static function wiedererkennen(int $user, #[\SensitiveParameter] string $token): bool
    {
        $geraet = self::gueltig(Geraet::query())->where('user_id', $user)->where('merker', self::pruefsumme($token))->first();
        if ($geraet) {
            session()->put(self::SCHLUESSEL, $geraet->id);
        }

        return $geraet !== null;
    }

    /** Beim Abmelden */
    public static function vergessen(): void
    {
        Geraet::whereKey(self::nummer())->delete();
    }

    public static function andereAbmelden(User $user): void
    {
        $user->geraete()->when(self::nummer(), fn (Builder $q, int $nummer) => $q->whereKeyNot($nummer))->delete();
        // Auch Sitzungen aus der Zeit vor dieser Liste, die noch keinen Eintrag haben
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', session()->getId())->delete();
    }

    /** @return list<array{id: int, name: string, dieses: bool, gemerkt: bool, zuletzt: string}> */
    public static function liste(User $user): array
    {
        return self::gueltig($user->geraete()->getQuery())->orderByDesc('zuletzt_am')->get()
            ->sortByDesc(fn (Geraet $g) => $g->id === self::nummer())
            ->map(fn (Geraet $g) => [
                'id' => $g->id, 'name' => Satz::zeigen(self::satz($g->name)), 'dieses' => $g->id === self::nummer(), 'gemerkt' => $g->merker !== null,
                'zuletzt' => Anzeige::zeitpunkt($g->zuletzt_am),
            ])->values()->all();
    }

    public static function aufraeumen(): void
    {
        $gueltig = self::gueltig(Geraet::query())->select('id');
        Geraet::whereNotIn('id', $gueltig)->delete();
    }

    /** Ohne „Angemeldet bleiben“ endet die Anmeldung mit der Sitzung */
    private static function gueltig(Builder $q): Builder
    {
        return $q->where(fn (Builder $q) => $q
            ->where(fn (Builder $q) => $q->whereNotNull('merker')->where('angemeldet_am', '>', now()->subDays(self::MERKEN_TAGE)))
            ->orWhere('zuletzt_am', '>', now()->subMinutes((int) config('session.lifetime') + 2 * self::GENAU_MINUTEN)));
    }

    private static function anlegen(User $user, #[\SensitiveParameter] ?string $token): Geraet
    {
        return $user->geraete()->create([
            'name' => self::name(), 'merker' => $token === null ? null : self::pruefsumme($token), 'angemeldet_am' => now(), 'zuletzt_am' => now(),
        ]);
    }

    /** Laravel schreibt den Schlüssel aus dem Modell in das Cookie. In der Tabelle users steht er nicht, dort gäbe es nur einen für alle Geräte. */
    private static function einloggen(User $user, #[\SensitiveParameter] ?string $token): void
    {
        $user->setRememberToken($token);
        $user->syncOriginalAttribute($user->getRememberTokenName());
        Auth::login($user, $token !== null);
    }

    private static function nummer(): ?int
    {
        return session(self::SCHLUESSEL);
    }

    private static function pruefsumme(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    /** Der gespeicherte Name zum Übersetzen, zum Beispiel „Firefox auf Windows“ */
    public static function satz(string $name): array
    {
        [$browser, $system] = [...explode(' auf ', $name, 2), null];

        return match (true) {
            $system !== null => Satz::satz(':browser auf :system', ['browser' => $browser, 'system' => $system]),
            $name === self::UNBEKANNT => Satz::satz('Unbekanntes Gerät'),
            default => Satz::satz($name),
        };
    }

    private static function name(): string
    {
        $kennung = (string) request()->userAgent();
        // Die Reihenfolge zählt: Edge nennt sich auch Chrome, und fast alle nennen sich Safari
        $finden = function (array $muster) use ($kennung): ?string {
            foreach ($muster as $name => $teil) {
                if (preg_match("#{$teil}#", $kennung)) {
                    return $name;
                }
            }

            return null;
        };
        $browser = $finden(['Edge' => 'Edg(e|A|iOS)?/', 'Opera' => 'OPR/|OPT/', 'Samsung Internet' => 'SamsungBrowser/', 'Firefox' => 'Firefox/|FxiOS/',
            'Chrome' => 'Chrome/|CriOS/', 'Safari' => 'Safari/']);
        $system = $finden(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'ChromeOS' => 'CrOS',
            'Mac' => 'Macintosh', 'Linux' => 'Linux']);

        return match (true) {
            $browser && $system => "{$browser} auf {$system}",
            default => $browser ?? $system ?? self::UNBEKANNT,
        };
    }
}
