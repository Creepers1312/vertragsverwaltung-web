<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;

/** Einheitliche Schreibweise für Beträge, Daten und Zeiträume */
class Anzeige
{
    public static function euro(int $cent): string
    {
        return sprintf(Sprache::angabe('euro'), self::zahl($cent / 100, 2));
    }

    public static function zahl(float $zahl, int $stellen, bool $tausender = true): string
    {
        return number_format($zahl, $stellen, Sprache::angabe('komma'), $tausender ? Sprache::angabe('tausender') : '');
    }

    public static function datum(?DateTimeInterface $tag): ?string
    {
        return $tag?->format(Sprache::angabe('datum'));
    }

    /** Tag und Uhrzeit in der eingestellten Zeitzone */
    public static function zeitpunkt(CarbonInterface $zeit): string
    {
        return $zeit->timezone(config('app.anzeige_zeitzone'))->format(Sprache::angabe('datum').', '.Sprache::angabe('zeit'));
    }

    /** Zum Beispiel „Januar 2027“ */
    public static function monat(CarbonInterface $tag): string
    {
        return $tag->locale(app()->getLocale())->isoFormat('MMMM YYYY');
    }

    public static function anzahl(int $n, string $einzahl, string $mehrzahl): string
    {
        return $n.' '.__($n === 1 ? $einzahl : $mehrzahl);
    }

    /** Der heutige Kalendertag in der eingestellten Zeitzone, ohne Uhrzeit */
    public static function heute(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(config('app.anzeige_zeitzone'))->toDateString(), 'UTC');
    }
}
