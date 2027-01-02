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

    /**
     * Der Text ist deutsch mit Platzhaltern wie bei Satz::satz(), jede Person liest ihn in ihrer Sprache.
     *
     * Ohne Mandant betrifft der Eintrag die ganze Installation. Ein Fehler beim Schreiben stört den eigentlichen Vorgang nie.
     *
     * @param  string|array|null  $details  Text, der unverändert bleibt, oder ein Satz
     */
    public static function schreiben(Bereich $bereich, string $text, ?int $mandant = null, string $stufe = 'info', string|array|null $details = null, array $werte = []): void
    {
        try {
            $satz = Satz::satz($text, $werte);
            // Eigener Sicherungspunkt, falls gerade eine Transaktion läuft
            DB::transaction(fn () => DB::table('protokoll')->insert([
                'zeitpunkt' => now(), 'mandant_id' => $mandant, 'stufe' => $stufe, 'bereich' => $bereich->value,
                'text' => Str::limit(Satz::deutsch($satz), 290), 'vorlage' => json_encode($satz, JSON_THROW_ON_ERROR),
                'details' => $details === null ? null : Str::limit(is_array($details) ? Satz::deutsch($details) : $details, 490),
                'vorlage_details' => is_array($details) ? json_encode($details, JSON_THROW_ON_ERROR) : null,
            ]));
        } catch (Throwable) {
        }
    }

    /** Ereignis rund um ein Konto, sichtbar im Haushalt dieser Person */
    public static function konto(?User $user, Bereich $bereich, string $text, string $stufe = 'info', string|array|null $details = null, array $werte = []): void
    {
        // Auch ohne Konto nachschlagen, damit die Antwortzeit nicht verrät, ob es eine Adresse gibt
        $mandant = Mitgliedschaft::where('user_id', $user->id ?? 0)->oldest('id')->value('mandant_id');
        self::schreiben($bereich, $text, $mandant, $stufe, $details, $werte);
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

    private static function mail(string $klasse): ?array
    {
        return match ($klasse) {
            EinladungGesendet::class => Satz::satz('Einladung'),
            EmailBestaetigen::class => Satz::satz('Link für eine neue E-Mail-Adresse'),
            EmailGeaendert::class => Satz::satz('Hinweis auf eine geänderte E-Mail-Adresse'),
            PasswortZuruecksetzen::class => Satz::satz('Link für ein neues Passwort'),
            Vertragserinnerung::class => Satz::satz('Erinnerung an Fristen'),
            default => null,
        };
    }

    public static function mailVerschickt(string $klasse): void
    {
        if (($art = self::mail($klasse)) && Mailversand::aktiv()) {
            self::schreiben(Bereich::EMail, 'E-Mail verschickt: :art.', werte: ['art' => $art]);
        }
    }

    /** Alle Versuche sind gescheitert */
    public static function aufgabeGescheitert(string $klasse): void
    {
        if ($art = self::mail($klasse)) {
            self::schreiben(Bereich::EMail, 'E-Mail nicht verschickt: :art.', stufe: 'fehler', details: Satz::satz('Den Mailserver prüfst du unter Einstellungen → Benachrichtigungen.'), werte: ['art' => $art]);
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
