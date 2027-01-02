<?php

namespace App\Enums;

/** Was nach der Laufzeit passiert, wenn niemand kündigt */
enum Danach: string
{
    case Unbefristet = 'unbefristet';
    case Verlaengert = 'verlaengert';
    case Endet = 'endet';

    public function titel(): string
    {
        return match ($this) {
            self::Unbefristet => __('läuft unbefristet weiter'),
            self::Verlaengert => __('verlängert sich'),
            self::Endet => __('endet von selbst'),
        };
    }
}
