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
            self::Unbefristet => 'läuft unbefristet weiter',
            self::Verlaengert => 'verlängert sich',
            self::Endet => 'endet von selbst',
        };
    }
}
