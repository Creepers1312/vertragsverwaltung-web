<?php

namespace App\Support;

use Illuminate\Mail\Message;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Der Mailserver der ganzen Installation: in der Anwendung eingestellt, sonst aus der .env. Gelesen wird bei jeder E-Mail neu,
 * damit eine Änderung auch im dauerhaft laufenden Hintergrunddienst sofort gilt.
 */
final class Mailversand
{
    public const VERSCHLUESSELUNG = ['starttls', 'tls', 'ohne'];

    private const MAILER = 'anwendung';

    public static function aktiv(): bool
    {
        $zeile = self::zeile();

        return $zeile ? $zeile->host !== null : config('mail.default') !== 'log';
    }

    /** Jede E-Mail der Anwendung beginnt hiermit, sonst geht sie am eingestellten Mailserver vorbei */
    public static function nachricht(): MailMessage
    {
        $zeile = self::zeile();
        $mail = (new MailMessage)->mailer(self::mailer($zeile));

        return $zeile?->host ? $mail->from($zeile->absender, $zeile->absendername) : $mail;
    }

    /**
     * Sendet sofort, null heißt angenommen
     *
     * @return array{ursache: string, meldung: string}|null Die Ursache in einfachen Worten und die technische Meldung dazu
     */
    public static function testen(string $email): ?array
    {
        $zeile = self::zeile();
        try {
            Mail::mailer(self::mailer($zeile, 10))->raw(__('Der Mailversand der Vertragsverwaltung funktioniert.'), function (Message $m) use ($zeile, $email) {
                $m->to($email)->subject(__('Test-E-Mail'));
                if ($zeile?->host) {
                    $m->from($zeile->absender, $zeile->absendername);
                }
            });
        } catch (TransportExceptionInterface $e) {
            return ['ursache' => self::ursache($e), 'meldung' => Str::limit(trim(preg_replace('/\s+/', ' ', $e->getMessage())), 200)];
        }

        return null;
    }

    /**
     * Für die Oberfläche, deshalb ohne Passwort
     *
     * @return array{host: ?string, port: int, verschluesselung: string, benutzer: ?string, hatPasswort: bool, absender: ?string, absendername: ?string, eigene: bool}
     */
    public static function angaben(): array
    {
        $zeile = self::zeile();
        $a = $zeile ?? self::ausEnv();

        return [
            'host' => $a->host, 'port' => (int) $a->port, 'verschluesselung' => $a->verschluesselung, 'benutzer' => $a->benutzer,
            'hatPasswort' => (string) $a->passwort !== '', 'absender' => $a->absender, 'absendername' => $a->absendername, 'eigene' => $zeile !== null,
        ];
    }

    /** Ist auf dem Server auch ein Mailserver eingetragen? */
    public static function inEnv(): bool
    {
        return self::ausEnv()->host !== null;
    }

    /** Ohne neues Passwort bleibt das gespeicherte. Ob das erlaubt ist, entscheidet passwortNoetig(). */
    public static function speichern(array $angaben, #[\SensitiveParameter] ?string $passwort): void
    {
        $alt = self::zeile();
        $geheim = match (true) {
            ! $angaben['host'] || ! $angaben['benutzer'] => null,
            (string) $passwort !== '' => Crypt::encryptString($passwort),
            $alt !== null => $alt->passwort,
            (string) self::ausEnv()->passwort !== '' => Crypt::encryptString(self::ausEnv()->passwort),
            default => null,
        };
        DB::table('maileinstellungen')->upsert(['id' => 1, ...$angaben, 'passwort' => $geheim, 'geaendert_am' => now()], 'id');
    }

    /** Das gespeicherte Passwort geht nie an einen anderen Server, zu einem anderen Benutzer oder neuerdings unverschlüsselt hinaus */
    public static function passwortNoetig(string $host, ?string $benutzer, string $verschluesselung): bool
    {
        $alt = self::angaben();

        return $benutzer && (! $alt['hatPasswort'] || $host !== $alt['host'] || $benutzer !== $alt['benutzer']
            || ($verschluesselung === 'ohne' && $alt['verschluesselung'] !== 'ohne'));
    }

    /** Danach gilt wieder die .env */
    public static function verwerfen(): void
    {
        DB::table('maileinstellungen')->delete();
    }

    private static function mailer(?object $zeile, int $sekunden = 20): string
    {
        if (! $zeile) {
            return config('mail.default');
        }
        if (! $zeile->host) {
            return 'log';
        }
        config(['mail.mailers.'.self::MAILER => [
            'transport' => 'smtp',
            'scheme' => $zeile->verschluesselung === 'tls' ? 'smtps' : 'smtp',
            'auto_tls' => $zeile->verschluesselung !== 'ohne',
            'require_tls' => $zeile->verschluesselung !== 'ohne',
            'host' => $zeile->host,
            'port' => (int) $zeile->port,
            'username' => $zeile->benutzer,
            'password' => $zeile->passwort === null ? null : Crypt::decryptString($zeile->passwort),
            'timeout' => $sekunden,
            'local_domain' => config('mail.mailers.smtp.local_domain'),
        ]]);
        // Sonst bliebe die Verbindung mit den alten Angaben bestehen
        Mail::purge(self::MAILER);

        return self::MAILER;
    }

    private static function zeile(): ?object
    {
        return DB::table('maileinstellungen')->first();
    }

    private static function ausEnv(): object
    {
        $smtp = config('mail.default') === 'smtp' ? config('mail.mailers.smtp') : [];

        return (object) [
            'host' => ($smtp['host'] ?? null) ?: null,
            'port' => ($smtp['port'] ?? null) ?: 587,
            'verschluesselung' => ($smtp['port'] ?? null) == 465 ? 'tls' : 'starttls',
            'benutzer' => ($smtp['username'] ?? null) ?: null,
            'passwort' => $smtp['password'] ?? null,
            'absender' => $smtp ? config('mail.from.address') : null,
            'absendername' => config('mail.from.name'),
        ];
    }

    private static function ursache(TransportExceptionInterface $e): string
    {
        $text = $e->getMessage();

        return match (true) {
            str_contains($text, 'authenticat') || in_array($e->getCode(), [530, 534, 535], true) => __('Der Mailserver lehnt die Anmeldung ab. Prüfe Benutzer und Passwort. Manche Anbieter verlangen ein eigenes App-Passwort.'),
            str_contains($text, 'TLS') || str_contains($text, 'SSL') || str_contains($text, 'certificate') => __('Die verschlüsselte Verbindung kam nicht zustande. Prüfe Verschlüsselung und Port, und ob der Name des Mailservers zum Zertifikat passt.'),
            str_contains($text, 'Connection could not be established') || str_contains($text, 'timed out') => __('Der Mailserver ist nicht erreichbar. Prüfe Name, Port und Verschlüsselung.'),
            $e->getCode() >= 500 => __('Der Mailserver nimmt die E-Mail nicht an. Oft passt die Absenderadresse nicht zum Benutzer.'),
            default => __('Der Mailserver hat die E-Mail nicht angenommen.'),
        };
    }
}
