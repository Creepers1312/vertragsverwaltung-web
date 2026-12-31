<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** Einheitliche Schreibweise für Beträge, Daten und Zeiträume */
class Anzeige
{
    public static function euro(int $cent): string
    {
        return number_format($cent / 100, 2, ',', '.')."\u{a0}€";
    }

    public static function datum(?DateTimeInterface $tag): ?string
    {
        return $tag?->format('d.m.Y');
    }

    public static function anzahl(int $n, string $einzahl, string $mehrzahl): string
    {
        return $n.' '.($n === 1 ? $einzahl : $mehrzahl);
    }

    /** Der heutige Kalendertag in der eingestellten Zeitzone, ohne Uhrzeit */
    public static function heute(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(config('app.anzeige_zeitzone'))->toDateString(), 'UTC');
    }
}
