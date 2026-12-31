<?php

namespace App\Support;

use App\Models\Mitgliedschaft;
use Illuminate\Support\Facades\DB;

/** Sagt PostgreSQL, für wen gerade gearbeitet wird. Darauf bauen die Zeilenregeln auf. */
class Zugriff
{
    public static function als(Mitgliedschaft $m): void
    {
        self::setzen((string) $m->mandant_id, (string) $m->user_id);
    }

    public static function niemand(): void
    {
        self::setzen('', '');
    }

    private static function setzen(string $mandant, string $person): void
    {
        DB::select("SELECT set_config('app.mandant', ?, false), set_config('app.person', ?, false)", [$mandant, $person]);
    }
}
