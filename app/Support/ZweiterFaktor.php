<?php

namespace App\Support;

use App\Enums\Bereich;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** Codes aus einer Authenticator-App (TOTP) und einmalige Ersatzcodes. Das Geheimnis verlässt die Anwendung nur beim Einrichten. */
final class ZweiterFaktor
{
    public const ERSATZCODES = 8;

    private const SEKUNDEN = 30;

    /** Ein Code gilt auch im Zeitfenster davor und danach, falls eine Uhr etwas falsch geht */
    private const TOLERANZ = 1;

    /** Ohne leicht verwechselbare Zeichen */
    private const ZEICHEN = 'abcdefghjkmnpqrstuvwxyz23456789';

    public static function neuesGeheimnis(): string
    {
        return (new Google2FA)->generateSecretKey(32);
    }

    /** QR-Code als Bildadresse, erzeugt auf dem eigenen Server */
    public static function bild(User $user, #[\SensitiveParameter] string $geheimnis): string
    {
        $adresse = (new Google2FA)->getQRCodeUrl(config('app.name'), $user->email, $geheimnis);

        return 'data:image/svg+xml;base64,'.base64_encode((new Writer(new ImageRenderer(new RendererStyle(220, 2), new SvgImageBackEnd)))->writeString($adresse));
    }

    /** Zeitfenster, in dem der Code gilt, oder null. Nur Fenster nach $zuletzt zählen. */
    public static function fenster(#[\SensitiveParameter] string $geheimnis, #[\SensitiveParameter] string $code, int $zuletzt = 0): ?int
    {
        $code = preg_replace('/\s/u', '', $code);
        if (! preg_match('/^[0-9]{6}$/D', (string) $code)) {
            return null;
        }

        return (new Google2FA)->verifyKeyNewer($geheimnis, $code, $zuletzt, self::TOLERANZ, intdiv(now()->getTimestamp(), self::SEKUNDEN)) ?: null;
    }

    /**
     * Schaltet den zweiten Faktor ein und meldet alle anderen Geräte ab.
     *
     * @return list<string> Ersatzcodes, nur hier im Klartext
     */
    public static function einschalten(User $user, #[\SensitiveParameter] string $geheimnis, int $fenster, string $sitzung): array
    {
        return DB::transaction(function () use ($user, $geheimnis, $fenster, $sitzung) {
            $user->forceFill(['faktor_geheimnis' => $geheimnis, 'faktor_seit' => now(), 'faktor_zuletzt' => $fenster, 'remember_token' => Str::random(60)]);
            $codes = self::neueErsatzcodes($user);
            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $sitzung)->delete();
            Protokoll::konto($user, Bereich::Anmeldung, "Zweiter Faktor eingeschaltet bei {$user->name}.");

            return $codes;
        });
    }

    /** @return list<string> */
    public static function neueErsatzcodes(User $user): array
    {
        $codes = [];
        while (count($codes) < self::ERSATZCODES) {
            $zeichen = '';
            for ($i = 0; $i < 10; $i++) {
                $zeichen .= self::ZEICHEN[random_int(0, strlen(self::ZEICHEN) - 1)];
            }
            $codes[] = substr($zeichen, 0, 5).'-'.substr($zeichen, 5);
        }
        $user->forceFill(['faktor_ersatz' => array_map(self::pruefsumme(...), $codes)])->save();

        return $codes;
    }

    /** Ohne Umweg über das Modell, damit es auch geht, wenn das Geheimnis nach einem Wechsel von APP_KEY nicht mehr lesbar ist */
    public static function ausschalten(User $user): void
    {
        DB::table('users')->where('id', $user->id)->update(['faktor_geheimnis' => null, 'faktor_seit' => null, 'faktor_zuletzt' => 0, 'faktor_ersatz' => '[]']);
        Protokoll::konto($user, Bereich::Anmeldung, "Zweiter Faktor ausgeschaltet bei {$user->name}.", 'warnung');
    }

    /** Prüft und verbraucht einen Code. Die Zeile ist gesperrt, derselbe Code gilt auch bei gleichzeitigen Anfragen nur einmal. */
    public static function einloesen(User $user, #[\SensitiveParameter] string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($user->faktor_geheimnis === null) {
                return false;
            }
            if ($fenster = self::fenster($user->faktor_geheimnis, $code, $user->faktor_zuletzt)) {
                return $user->forceFill(['faktor_zuletzt' => $fenster])->save();
            }
            $summe = self::pruefsumme($code);
            $uebrig = array_values(array_filter($user->faktor_ersatz, fn (string $s) => ! hash_equals($s, $summe)));

            return count($uebrig) < count($user->faktor_ersatz) && $user->forceFill(['faktor_ersatz' => $uebrig])->save();
        });
    }

    private static function pruefsumme(#[\SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', preg_replace('/[^a-z0-9]/', '', Str::lower($code)), config('app.key'));
    }
}
