<?php

namespace App\Enums;

/** Worum es in einem Protokolleintrag geht */
enum Bereich: string
{
    case Anmeldung = 'anmeldung';
    case Personen = 'personen';
    case Einstellungen = 'einstellungen';
    case EMail = 'email';
    case Sicherung = 'sicherung';
    case Fehler = 'fehler';

    public function titel(): string
    {
        return match ($this) {
            self::Anmeldung => 'Anmeldung',
            self::Personen => 'Personen',
            self::Einstellungen => 'Einstellungen',
            self::EMail => 'E-Mail',
            self::Sicherung => 'Sicherung',
            self::Fehler => 'Technische Fehler',
        };
    }
}
