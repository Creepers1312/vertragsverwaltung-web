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
            self::Anmeldung => __('Anmeldung'),
            self::Personen => __('Personen'),
            self::Einstellungen => __('Einstellungen'),
            self::EMail => __('E-Mail'),
            self::Sicherung => __('Sicherung'),
            self::Fehler => __('Technische Fehler'),
        };
    }
}
