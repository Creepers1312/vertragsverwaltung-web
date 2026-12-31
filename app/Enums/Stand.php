<?php

namespace App\Enums;

/** Wie weit eine Kündigung ist */
enum Stand: string
{
    case Laufend = 'laufend';
    case Geplant = 'geplant';
    case Verschickt = 'verschickt';
    case Bestaetigt = 'bestaetigt';
}
