<?php

namespace App\Enums;

enum Vertragsart: string
{
    case Versicherung = 'versicherung';
    case Internet = 'internet';
    case Mobilfunk = 'mobilfunk';
    case Energie = 'energie';
    case Wohnen = 'wohnen';
    case Abo = 'abo';
    case Freizeit = 'freizeit';
    case Finanzen = 'finanzen';
    case Sonstiges = 'sonstiges';

    public function titel(): string
    {
        return match ($this) {
            self::Internet => __('Internet und Festnetz'),
            self::Abo => __('Abo'),
            self::Freizeit => __('Freizeit und Verein'),
            default => __(ucfirst($this->value)),
        };
    }

    /**
     * Übliche Werte als Ausgangspunkt für das Formular. Maßgeblich ist immer der Vertrag.
     *
     * @return array{laufzeit_monate?: int, danach?: string, verlaengerung_monate?: int, frist_wert?: int, frist_einheit?: string, stichtag?: string}
     */
    public function vorgaben(): array
    {
        $unbefristet = fn (int $laufzeit, int $frist) => [
            'laufzeit_monate' => $laufzeit, 'danach' => 'unbefristet', 'frist_wert' => $frist, 'frist_einheit' => 'monate',
        ];

        return match ($this) {
            self::Versicherung => ['laufzeit_monate' => 12, 'danach' => 'verlaengert', 'verlaengerung_monate' => 12, 'frist_wert' => 3, 'frist_einheit' => 'monate'],
            self::Internet, self::Mobilfunk => $unbefristet(24, 1),
            self::Energie, self::Abo, self::Freizeit => $unbefristet(12, 1),
            self::Wohnen => $unbefristet(0, 3) + ['stichtag' => 'monat'],
            self::Finanzen, self::Sonstiges => [],
        };
    }
}
