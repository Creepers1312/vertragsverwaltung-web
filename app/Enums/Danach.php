<?php

namespace App\Enums;

/** Was nach der Laufzeit passiert, wenn niemand kündigt */
enum Danach: string
{
    case Unbefristet = 'unbefristet';
    case Verlaengert = 'verlaengert';
    case Endet = 'endet';
}
