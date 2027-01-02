<?php

namespace App\Support;

use App\Enums\Stand;
use App\Models\User;
use App\Models\Vertrag;
use Carbon\CarbonImmutable;

/** Entscheidet, ob heute an einen Vertrag zu erinnern ist */
class Erinnerung
{
    /** Wählbare Vorlaufzeiten in Tagen, höchstens Lage::VORLAUF_TAGE */
    public const STUFEN = [90, 60, 30, 14, 7, 1];

    /** Wählbare Uhrzeiten. Die Prüfung in routes/console.php läuft auch danach noch, um Verpasstes nachzuholen. */
    public const STUNDEN = [6, 7, 8, 9, 10, 12, 14, 16, 18, 20];

    private const NACHHAKEN_TAGE = 14;

    private const NACHHAKEN_HOECHSTENS = 6;

    /**
     * Anlässe, die für heute gelten. Verschickt wird, wenn einer davon neu ist. Es zählt die zuletzt erreichte Stufe,
     * damit auch nach einem Ausfall des Servers oder bei spät erfassten Verträgen genau eine Erinnerung kommt.
     *
     * @return list<string>
     */
    public static function anlaesse(Vertrag $v, User $person, ?CarbonImmutable $heute = null): array
    {
        $heute ??= Anzeige::heute();
        if (! self::gewuenscht($v, $person, $heute)) {
            return [];
        }
        $lage = Lage::fuer($v, $heute);

        if ($v->stand === Stand::Verschickt) {
            $n = min(self::NACHHAKEN_HOECHSTENS, intdiv((int) $v->verschickt_am->diffInDays($heute), self::NACHHAKEN_TAGE));

            return $n > 0 ? ["bestaetigung:{$v->verschickt_am->toDateString()}:{$n}"] : [];
        }
        if (self::ueberfaellig($v, $heute)) {
            return ["verpasst:{$v->kuendigung_frist->toDateString()}"];
        }
        if ($lage->tage === null || ! ($lage->entscheiden || $v->stand === Stand::Geplant)) {
            return [];
        }

        $anlaesse = [];
        $erreicht = array_filter($person->erinnerung_tage, fn (int $tage) => $tage >= $lage->tage);
        if ($erreicht) {
            $anlaesse[] = "{$v->stand->value}:{$lage->datum->toDateString()}:".min($erreicht);
        }
        if ($lage->entscheiden && $v->spaeter_bis) {
            $anlaesse[] = "spaeter:{$v->spaeter_bis->toDateString()}";
        }

        return $anlaesse;
    }

    /** Will diese Person E-Mails für die Lage, in der der Vertrag gerade ist? */
    public static function gewuenscht(Vertrag $v, User $person, ?CarbonImmutable $heute = null): bool
    {
        return $v->stand === Stand::Verschickt || self::ueberfaellig($v, $heute ?? Anzeige::heute())
            ? $person->erinnerung_kuendigung
            : (bool) $person->erinnerung_tage;
    }

    /** Kündigen war geplant, aber der letzte Tag dafür ist vorbei */
    private static function ueberfaellig(Vertrag $v, CarbonImmutable $heute): bool
    {
        return $v->stand === Stand::Geplant && $v->kuendigung_frist && $v->kuendigung_frist < $heute;
    }
}
