<?php

namespace App\Enums;

use Illuminate\Support\Str;

enum Dokumentrolle: string
{
    case Vertrag = 'vertrag';
    case Nachtrag = 'nachtrag';
    case Rechnung = 'rechnung';
    case Kuendigung = 'kuendigung';
    case Bestaetigung = 'bestaetigung';
    case Sonstiges = 'sonstiges';

    public function titel(): string
    {
        return match ($this) {
            self::Kuendigung => __('Kündigung'),
            self::Bestaetigung => __('Bestätigung'),
            default => __(ucfirst($this->value)),
        };
    }

    /** Vorschlag aus dem Dokumenttyp in Paperless-ngx */
    public static function ausTyp(?string $typ): self
    {
        $typ = Str::ascii(Str::lower((string) $typ), 'de');
        foreach (['kuendigung' => self::Kuendigung, 'bestaetigung' => self::Bestaetigung, 'rechnung' => self::Rechnung, 'nachtrag' => self::Nachtrag,
            'vertrag' => self::Vertrag, 'police' => self::Vertrag, 'versicherungsschein' => self::Vertrag] as $wort => $rolle) {
            if (str_contains($typ, $wort)) {
                return $rolle;
            }
        }

        return $typ === '' ? self::Vertrag : self::Sonstiges;
    }
}
