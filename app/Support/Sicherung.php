<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Die Anwendung sieht den Ordner mit den Sicherungen nicht und bekommt die Dateien auch nicht zu lesen, denn darin stehen
 * auch private Verträge. Sie kennt nur die Liste in der Datenbank und stellt Aufträge, die docker/sichern.sh ausführt.
 */
class Sicherung
{
    /** Auswahl, wie viele tägliche Sicherungen bleiben, 0 = ausgeschaltet */
    public const STUFEN = [0, 7, 14, 30, 60, 90, 180, 365];

    public static function fehlt(): bool
    {
        if (! self::tage()) {
            return false;
        }
        // Eine neue Installation zählt ab ihrem ersten Haushalt, nach dem Einschalten zählt die Änderung
        $seit = collect([self::letzte() ?? DB::table('mandanten')->min('created_at'), DB::table('sicherungseinstellungen')->value('geaendert_am')])
            ->filter()->map(fn ($zeit) => CarbonImmutable::parse($zeit, 'UTC'))->max();

        return $seit && $seit->isBefore(now()->subDays(2));
    }

    /** In der Anwendung eingestellt, sonst BACKUP_TAGE aus der .env */
    public static function tage(): int
    {
        return (int) (DB::table('sicherungseinstellungen')->value('tage') ?? config('app.sicherung_tage'));
    }

    public static function behalten(int $tage): void
    {
        DB::table('sicherungseinstellungen')->upsert(['id' => 1, 'tage' => $tage, 'geaendert_am' => now()], 'id');
    }

    public static function text(): string
    {
        $letzte = self::letzte();

        return $letzte ? Anzeige::zeitpunkt($letzte) : __('Noch keine');
    }

    /** @return list<array{datei: string, zeit: string, anlass: string, groesse: string, neueste: bool}> Die neueste zuerst */
    public static function liste(): array
    {
        return DB::table('sicherungsdateien')->get()
            ->map(function ($d) {
                // Aufbau: projekt_JJJJ-MM-TT_HHMMSS_anlass.sql.gz
                $passt = preg_match('/_(\d{4})-(\d\d)-(\d\d)_(\d\d)(\d\d)\d\d_(.*)\.sql\.gz$/D', $d->datei, $t);

                return [
                    'datei' => $d->datei,
                    'zeit' => $passt ? Anzeige::zeitpunkt(CarbonImmutable::create((int) $t[1], (int) $t[2], (int) $t[3], (int) $t[4], (int) $t[5], 0, config('app.anzeige_zeitzone'))) : $d->datei,
                    'anlass' => match ($passt ? $t[6] : '') {
                        'taeglich' => __('Täglich'),
                        'vor-Update' => __('Vor einem Update'),
                        'vor-Wiederherstellung' => __('Vor dem Zurückspielen'),
                        'manuell', '' => __('Von Hand'),
                        default => __('Von Hand: :name', ['name' => $t[6]]),
                    },
                    'groesse' => self::groesse((int) $d->groesse),
                ];
            })
            // Gleicher Anfang, also entscheidet die Zeit. Byteweise wie in docker/sichern.sh.
            ->sortByDesc('datei', SORT_STRING)->values()
            ->map(fn (array $d, int $i) => [...$d, 'neueste' => $i === 0])->all();
    }

    /** Stellt einen Auftrag ein. Wartet derselbe schon, bleibt es bei dem einen. */
    public static function beauftragen(string $art, string $datei = ''): void
    {
        DB::table('sicherungsauftraege')->insertOrIgnore(['art' => $art, 'datei' => $datei, 'angelegt_am' => now()]);
    }

    /** @return array{sichert: bool, loescht: list<string>, langsam: bool, fehler: ?string} */
    public static function auftraege(): array
    {
        $offen = DB::table('sicherungsauftraege')->whereNull('erledigt_am')->get();
        $letzter = DB::table('sicherungsauftraege')->whereNotNull('erledigt_am')->orderByDesc('id')->first();

        return [
            'sichert' => $offen->contains('art', 'sichern'),
            'loescht' => $offen->where('art', 'loeschen')->pluck('datei')->all(),
            'langsam' => $offen->contains(fn ($a) => CarbonImmutable::parse($a->angelegt_am, 'UTC')->isBefore(now()->subMinutes(2))),
            'fehler' => $letzter && CarbonImmutable::parse($letzter->erledigt_am, 'UTC')->isAfter(now()->subDay()) ? Satz::gespeichert($letzter->fehler) : null,
        ];
    }

    private static function groesse(int $bytes): string
    {
        return $bytes < 1_000_000 ? max(1, (int) round($bytes / 1000))."\u{a0}KB" : Anzeige::zahl($bytes / 1_000_000, 1)."\u{a0}MB";
    }

    private static function letzte(): ?CarbonImmutable
    {
        $letzte = DB::table('sicherungen')->max('fertig_am');

        return $letzte ? CarbonImmutable::parse($letzte, 'UTC') : null;
    }
}
