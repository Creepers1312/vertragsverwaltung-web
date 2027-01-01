<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Liest, wann der Dienst „sicherung“ zuletzt erfolgreich war. Das Sichern selbst erledigt docker/sichern.sh. */
class Sicherung
{
    public static function fehlt(): bool
    {
        if (! config('app.sicherung_tage')) {
            return false;
        }
        // Eine neue Installation zählt ab ihrem ersten Haushalt
        $seit = self::letzte() ?? DB::table('mandanten')->min('created_at');

        return $seit && CarbonImmutable::parse($seit)->isBefore(now()->subDays(2));
    }

    public static function text(): string
    {
        $letzte = self::letzte();

        return match (true) {
            ! config('app.sicherung_tage') => 'Ausgeschaltet',
            $letzte !== null => 'Zuletzt am '.$letzte->timezone(config('app.anzeige_zeitzone'))->format('d.m.Y \u\m H:i').' Uhr',
            default => 'Noch keine',
        };
    }

    private static function letzte(): ?CarbonImmutable
    {
        $letzte = DB::table('sicherungen')->max('fertig_am');

        return $letzte ? CarbonImmutable::parse($letzte, 'UTC') : null;
    }
}
