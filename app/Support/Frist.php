<?php

namespace App\Support;

use App\Enums\Danach;
use App\Enums\Fristeinheit;
use App\Enums\Stichtag;
use App\Models\Vertrag;
use Carbon\CarbonImmutable;

/**
 * Berechnet aus den Angaben eines Vertrags den nächsten Kündigungstag.
 *
 * Gerechnet wird mit dem ersten Tag nach der Laufzeit („Folgetag“). Eine Laufzeit ab dem 1.4. über 12 Monate hat
 * den Folgetag 1.4., ihr letzter Tag ist der 31.3. Bei drei Monaten Frist muss die Kündigung spätestens am 31.12. da sein.
 * Fehlt der Tag im Zielmonat, endet die Laufzeit am Monatsletzten (§ 188 Abs. 3 BGB), beim Rückrechnen gilt der frühere Tag.
 */
final readonly class Frist
{
    public const FEHLT = 'fehlt';           // Angaben reichen nicht

    public const DATUM = 'datum';           // es gibt einen letzten Kündigungstag

    public const JEDERZEIT = 'jederzeit';   // unbefristet, nur die Frist zählt

    public const ENDET = 'endet';           // läuft ohne Kündigung aus

    public const ABGELAUFEN = 'abgelaufen';

    /** @param list<string> $fehlend */
    private function __construct(
        public string $art,
        public ?CarbonImmutable $kuendigenBis = null,
        public ?CarbonImmutable $ende = null,
        public ?int $tage = null,
        public array $fehlend = [],
    ) {}

    public static function fuer(Vertrag $v, ?CarbonImmutable $heute = null): self
    {
        $heute ??= Anzeige::heute();
        $folgetag = fn (int $monate) => $v->laufzeit_ende
            ? self::plusMonate($v->laufzeit_ende->addDay(), $monate)
            : self::plusMonate($v->beginn, ($v->laufzeit_monate ?? 0) + $monate);

        $stichtag = $v->danach === Danach::Unbefristet ? $v->stichtag : Stichtag::Tag;

        // Ohne Mindestlaufzeit ist ein unbefristeter Vertrag auch ohne Beginn berechenbar
        $sofortKuendbar = $v->danach === Danach::Unbefristet && $v->laufzeit_monate === 0 && ! $v->beginn && ! $v->laufzeit_ende;
        $fehlend = array_keys(array_filter([
            __('Vertragsbeginn') => ! $v->beginn && ! $v->laufzeit_ende && ! $sofortKuendbar,
            __('Mindestlaufzeit') => $v->laufzeit_monate === null && ! $v->laufzeit_ende,
            __('Verhalten nach der Laufzeit') => $v->danach === null,
            __('Verlängerung') => $v->danach === Danach::Verlaengert && ! $v->verlaengerung_monate,
            __('Kündigungsfrist') => $v->danach !== Danach::Endet && $v->frist_wert === null,
        ]));
        if ($fehlend) {
            return new self(self::FEHLT, fehlend: $fehlend);
        }

        if ($v->danach === Danach::Endet) {
            $ende = $folgetag(0)->subDay();

            return new self($ende < $heute ? self::ABGELAUFEN : self::ENDET, ende: $ende, tage: self::tage($heute, $ende));
        }

        if (! $sofortKuendbar) {
            $monate = 0;
            do {
                $ende = $stichtag->naechster($folgetag($monate)->subDay())->addDay();
                $bis = self::minusFrist($ende, $v->frist_wert, $v->frist_einheit)->subDay();
                $monate += (int) $v->verlaengerung_monate;
            } while ($bis < $heute && $v->danach === Danach::Verlaengert);

            if ($bis >= $heute) {
                return new self(self::DATUM, $bis, $ende->subDay(), self::tage($heute, $bis));
            }
        }

        $ende = $stichtag->naechster(self::plusFrist($heute->addDay(), $v->frist_wert, $v->frist_einheit)->subDay());

        // Bei festen Stichtagen bleibt für dasselbe Ende oft noch Zeit
        return new self(self::JEDERZEIT, $stichtag === Stichtag::Tag ? null
            : self::minusFrist($ende->addDay(), $v->frist_wert, $v->frist_einheit)->subDay(), $ende);
    }

    private static function tage(CarbonImmutable $von, CarbonImmutable $bis): int
    {
        return (int) round($von->diffInDays($bis));
    }

    /** Folgetag eines Zeitraums, der am angegebenen Tag beginnt */
    private static function plusMonate(CarbonImmutable $tag, int $monate): CarbonImmutable
    {
        $ziel = $tag->addMonthsNoOverflow($monate);

        return $ziel->day === $tag->day ? $ziel : $ziel->addDay();
    }

    private static function plusFrist(CarbonImmutable $tag, int $wert, Fristeinheit $einheit): CarbonImmutable
    {
        return match ($einheit) {
            Fristeinheit::Tage => $tag->addDays($wert),
            Fristeinheit::Wochen => $tag->addWeeks($wert),
            Fristeinheit::Monate => self::plusMonate($tag, $wert),
        };
    }

    private static function minusFrist(CarbonImmutable $tag, int $wert, Fristeinheit $einheit): CarbonImmutable
    {
        return match ($einheit) {
            Fristeinheit::Tage => $tag->subDays($wert),
            Fristeinheit::Wochen => $tag->subWeeks($wert),
            Fristeinheit::Monate => $tag->subMonthsNoOverflow($wert),
        };
    }

    public static function dauer(int $wert, Fristeinheit $einheit): string
    {
        return match ($einheit) {
            Fristeinheit::Tage => Anzeige::anzahl($wert, 'Tag', 'Tage'),
            Fristeinheit::Wochen => Anzeige::anzahl($wert, 'Woche', 'Wochen'),
            Fristeinheit::Monate => Anzeige::anzahl($wert, 'Monat', 'Monate'),
        };
    }

    public function titel(): string
    {
        return match ($this->art) {
            self::FEHLT => __('Angaben fehlen'),
            self::DATUM => __('Kündigen bis :tag', ['tag' => Anzeige::datum($this->kuendigenBis)]),
            self::JEDERZEIT => $this->kuendigenBis ? __('Kündbar zum :tag', ['tag' => Anzeige::datum($this->ende)]) : __('Jederzeit kündbar'),
            self::ENDET => __('Endet am :tag', ['tag' => Anzeige::datum($this->ende)]),
            self::ABGELAUFEN => __('Abgelaufen am :tag', ['tag' => Anzeige::datum($this->ende)]),
        };
    }

    /** Was passiert, wenn niemand handelt? */
    public function folge(Vertrag $v): string
    {
        $monat = $v->monatspreis();
        $weiter = Anzeige::datum($this->ende?->addDay());

        return match ($this->art) {
            self::FEHLT => __('Für die Berechnung fehlt noch: :angaben.', ['angaben' => implode(', ', $this->fehlend)]),
            self::ENDET => __('Der Vertrag endet von selbst. Du musst nicht kündigen.'),
            self::ABGELAUFEN => __('Der Vertrag ist von selbst ausgelaufen und zählt nicht mehr zu den Kosten.'),
            self::JEDERZEIT => $this->kuendigenBis
                ? __('Dafür muss die Kündigung bis :tag beim Anbieter sein. Sonst läuft der Vertrag weiter.', ['tag' => Anzeige::datum($this->kuendigenBis)])
                : __('Wenn die Kündigung heute ankommt, endet der Vertrag frühestens am :tag.', ['tag' => Anzeige::datum($this->ende)]),
            self::DATUM => $v->danach === Danach::Verlaengert
                ? __('Ohne Kündigung verlängert sich der Vertrag am :tag um :dauer.', ['tag' => $weiter, 'dauer' => self::dauer($v->verlaengerung_monate, Fristeinheit::Monate)])
                    .($monat ? ' '.__('Das kostet :betrag.', ['betrag' => Anzeige::euro((int) round($monat * $v->verlaengerung_monate))]) : '')
                : ($monat
                    ? __('Ohne Kündigung läuft der Vertrag ab :tag unbefristet weiter und kostet :betrag im Monat.', ['tag' => $weiter, 'betrag' => Anzeige::euro((int) round($monat))])
                    : __('Ohne Kündigung läuft der Vertrag ab :tag unbefristet weiter.', ['tag' => $weiter])),
        };
    }
}
