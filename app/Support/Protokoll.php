<?php

namespace App\Support;

use App\Enums\Bereich;
use App\Jobs\DokumentAbholen;
use App\Models\Mitgliedschaft;
use App\Models\User;
use App\Notifications\EinladungGesendet;
use App\Notifications\EmailBestaetigen;
use App\Notifications\EmailGeaendert;
use App\Notifications\PasswortZuruecksetzen;
use App\Notifications\Vertragserinnerung;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Ereignisse für „Einstellungen → Erweitert“. Verwalter lesen mit, deshalb nie Angaben zu Verträgen eintragen:
 * ein Vertrag kann privat sein. Aus demselben Grund fehlen bei Fehlern die Meldungstexte, die Werte enthalten können.
 */
final class Protokoll
{
    public const TAGE = 90;

    private const HOECHSTENS = 20000;

    private const MAILS = [
        EinladungGesendet::class => 'Einladung',
        EmailBestaetigen::class => 'Link für eine neue E-Mail-Adresse',
        EmailGeaendert::class => 'Hinweis auf eine geänderte E-Mail-Adresse',
        PasswortZuruecksetzen::class => 'Link für ein neues Passwort',
        Vertragserinnerung::class => 'Erinnerung an Fristen',
    ];

    /** Ohne Mandant betrifft der Eintrag die ganze Installation. Ein Fehler beim Schreiben stört den eigentlichen Vorgang nie. */
    public static function schreiben(Bereich $bereich, string $text, ?int $mandant = null, string $stufe = 'info', ?string $details = null): void
    {
        try {
            // Eigener Sicherungspunkt, falls gerade eine Transaktion läuft
            DB::transaction(fn () => DB::table('protokoll')->insert([
                'zeitpunkt' => now(), 'mandant_id' => $mandant, 'stufe' => $stufe, 'bereich' => $bereich->value,
                'text' => Str::limit($text, 290), 'details' => $details === null ? null : Str::limit($details, 490),
            ]));
        } catch (Throwable) {
        }
    }

    /** Ereignis rund um ein Konto, sichtbar im Haushalt dieser Person */
    public static function konto(?User $user, Bereich $bereich, string $text, string $stufe = 'info', ?string $details = null): void
    {
        // Auch ohne Konto nachschlagen, damit die Antwortzeit nicht verrät, ob es eine Adresse gibt
        $mandant = Mitgliedschaft::where('user_id', $user->id ?? 0)->oldest('id')->value('mandant_id');
        self::schreiben($bereich, $text, $mandant, $stufe, $details);
    }

    /** Nur Art und Ort des Fehlers. Die ganze Meldung steht im Protokoll auf dem Server. */
    public static function fehler(Throwable $e): void
    {
        try {
            $art = class_basename($e).($e instanceof QueryException ? ' '.$e->getCode() : '').' in '.self::ort($e);
            // Derselbe Fehler kann sich im Hintergrund sehr oft wiederholen
            if (! Cache::add('protokoll:'.hash('sha256', $art), true, 600)) {
                return;
            }
            // Das Muster der Adresse, nicht die Adresse selbst: sie enthält Nummern von Verträgen
            $route = request()->route();
            $seite = $route ? ', '.request()->method().' /'.ltrim($route->uri(), '/') : '';
            self::schreiben(Bereich::Fehler, $route ? 'Beim Öffnen oder Speichern einer Seite ist ein Fehler aufgetreten.' : 'Bei einer Aufgabe im Hintergrund ist ein Fehler aufgetreten.',
                stufe: 'fehler', details: $art.$seite);
        } catch (Throwable) {
        }
    }

    public static function mailVerschickt(string $klasse): void
    {
        if (isset(self::MAILS[$klasse]) && config('mail.default') !== 'log') {
            self::schreiben(Bereich::EMail, 'E-Mail verschickt: '.self::MAILS[$klasse].'.');
        }
    }

    /** Alle Versuche sind gescheitert */
    public static function aufgabeGescheitert(string $klasse): void
    {
        if (isset(self::MAILS[$klasse])) {
            self::schreiben(Bereich::EMail, 'E-Mail nicht verschickt: '.self::MAILS[$klasse].'.', stufe: 'fehler', details: 'Den Mailserver prüfst du auf dem Server mit ./deploy.sh mail-test E-MAIL.');
        } elseif ($klasse === DokumentAbholen::class) {
            self::schreiben(Bereich::Fehler, 'Ein hochgeladenes Dokument ließ sich nicht aus Paperless abholen.', stufe: 'fehler');
        }
    }

    /** Was diese Person lesen darf: den eigenen Haushalt, und die Installation nur als Betreiber */
    public static function fuer(Mitgliedschaft $ich): Builder
    {
        return DB::table('protokoll')->where(fn (Builder $q) => $q->where('mandant_id', $ich->mandant_id)
            ->when($ich->mandant->betreibt(), fn (Builder $q) => $q->orWhereNull('mandant_id')));
    }

    public static function aufraeumen(): void
    {
        DB::table('protokoll')->where('zeitpunkt', '<', now()->subDays(self::TAGE))->delete();
        if ($grenze = DB::table('protokoll')->orderByDesc('id')->skip(self::HOECHSTENS)->value('id')) {
            DB::table('protokoll')->where('id', '<=', $grenze)->delete();
        }
    }

    /** Die erste Stelle im eigenen Code, sonst die im Framework */
    private static function ort(Throwable $e): string
    {
        foreach ([['file' => $e->getFile(), 'line' => $e->getLine()], ...$e->getTrace()] as $stelle) {
            if (str_starts_with($stelle['file'] ?? '', app_path())) {
                return Str::after($stelle['file'], base_path().'/').':'.$stelle['line'];
            }
        }

        return Str::after($e->getFile(), base_path().'/').':'.$e->getLine();
    }
}
