<?php

namespace App\Support;

use App\Enums\Danach;
use App\Enums\Stand;
use App\Models\Vertrag;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Was die laufenden Verträge kosten, im Schnitt je Vertragsart und voraussichtlich in den nächsten Monaten */
class Kosten
{
    /** @param Collection<int, Vertrag> $vertraege nur laufende */
    public static function nachArt(Collection $vertraege): Collection
    {
        $mitPreis = $vertraege->filter(fn (Vertrag $v) => $v->monatspreis() !== null);
        $summe = $mitPreis->sum(fn (Vertrag $v) => $v->monatspreis());

        return $mitPreis->groupBy(fn (Vertrag $v) => $v->art->value)
            ->map(function (Collection $gruppe) use ($summe) {
                $monat = $gruppe->sum(fn (Vertrag $v) => $v->monatspreis());

                return [
                    'art' => $gruppe[0]->art->value, 'titel' => $gruppe[0]->art->titel(), 'anzahl' => $gruppe->count(), 'cent' => $monat,
                    'monat' => Anzeige::euro((int) round($monat)), 'jahr' => Anzeige::euro((int) round($monat * 12)),
                    'anteil' => $summe > 0 ? (int) round($monat / $summe * 100) : 0,
                ];
            })->sortByDesc('cent')->values();
    }

    /**
     * Zahlungen je Kalendermonat ab dem laufenden. Den Zahlungsmonat leiten wir aus dem Beginn ab, das genaue Datum kennt nur der Anbieter.
     *
     * @param  Collection<int, Vertrag>  $vertraege  nur laufende
     * @return list<array{titel: string, summe: string, besondere: list<string>}>
     */
    public static function vorschau(Collection $vertraege, CarbonImmutable $heute, int $monate = 12): array
    {
        $vorschau = [];
        for ($i = 0; $i < $monate; $i++) {
            $monat = $heute->startOfMonth()->addMonths($i);
            $faellig = $vertraege->filter(fn (Vertrag $v) => self::faellig($v, $monat));
            $vorschau[] = [
                'titel' => $monat->locale('de')->isoFormat('MMMM YYYY'),
                'summe' => Anzeige::euro($faellig->sum('betrag_cent')),
                'besondere' => $faellig->filter(fn (Vertrag $v) => $v->zahlung_monate > 1)->map(fn (Vertrag $v) => "{$v->name} ".Anzeige::euro($v->betrag_cent))->values()->all(),
            ];
        }

        return $vorschau;
    }

    /** Nicht monatliche Zahlungen, deren Monat sich nicht ableiten lässt */
    public static function ohneMonat(Collection $vertraege): array
    {
        return $vertraege->filter(fn (Vertrag $v) => $v->betrag_cent && $v->zahlung_monate > 1 && ! self::anker($v))->pluck('name')->values()->all();
    }

    private static function faellig(Vertrag $v, CarbonImmutable $monat): bool
    {
        $anker = self::anker($v);
        if (! $v->betrag_cent || ! $v->zahlung_monate || (! $anker && $v->zahlung_monate > 1)) {
            return false;
        }
        if ($v->beginn && $v->beginn->startOfMonth() > $monat) {
            return false;
        }
        $abstand = $anker ? ($monat->year - $anker->year) * 12 + $monat->month - $anker->month : 0;
        // Am Monatsende zählt der letzte Tag, den es gibt
        $tag = $monat->setDay(min($anker->day ?? 1, $monat->daysInMonth));
        $ende = self::ende($v);

        return $abstand % $v->zahlung_monate === 0 && (! $ende || $tag <= $ende);
    }

    private static function anker(Vertrag $v): ?CarbonImmutable
    {
        return $v->beginn ?? $v->laufzeit_ende?->addDay();
    }

    /** Letzter Tag, soweit er feststeht. Eine unbestätigte Kündigung zählt noch nicht. */
    private static function ende(Vertrag $v): ?CarbonImmutable
    {
        return match (true) {
            $v->stand === Stand::Bestaetigt => $v->endet_am,
            $v->danach === Danach::Endet => $v->frist()->ende,
            default => null,
        };
    }
}
