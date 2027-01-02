<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

/** Zu welchen Tagen ein unbefristeter Vertrag enden kann */
enum Stichtag: string
{
    case Tag = 'tag';
    case Monat = 'monat';
    case Quartal = 'quartal';
    case Jahr = 'jahr';

    /** Der angegebene oder der nächste erlaubte letzte Vertragstag */
    public function naechster(CarbonImmutable $tag): CarbonImmutable
    {
        return match ($this) {
            self::Tag => $tag,
            self::Monat => $tag->endOfMonth()->startOfDay(),
            self::Quartal => $tag->endOfQuarter()->startOfDay(),
            self::Jahr => $tag->endOfYear()->startOfDay(),
        };
    }

    public function titel(): string
    {
        return match ($this) {
            self::Tag => __('zu jedem Tag'),
            self::Monat => __('nur zum Monatsende'),
            self::Quartal => __('nur zum Quartalsende'),
            self::Jahr => __('nur zum Jahresende'),
        };
    }
}
