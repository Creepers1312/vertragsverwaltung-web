<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Läuft nach den Migrationen mit dem Eigentümer-Zugang. Die Anwendung selbst nutzt eine eigene Rolle,
 * die Daten lesen und schreiben, aber weder das Schema ändern noch Zeilenregeln umgehen darf.
 */
class Datenbankrolle extends Command
{
    protected $signature = 'app:datenbankrolle';

    protected $description = 'Datenbankrolle der Anwendung anlegen und Rechte abgleichen';

    public function handle(): int
    {
        $rolle = (string) config('database.anwendung.rolle');
        $passwort = (string) config('database.anwendung.passwort');
        if (! preg_match('/^[a-z_][a-z0-9_]*$/', $rolle) || $passwort === '' || $rolle === config('database.connections.pgsql.username')) {
            $this->error('DB_APP_USERNAME oder DB_APP_PASSWORD fehlt oder ist ungültig.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($rolle, $passwort) {
            if (! DB::selectOne('SELECT 1 FROM pg_roles WHERE rolname = ?', [$rolle])) {
                DB::statement("CREATE ROLE {$rolle}");
            }
            DB::statement("ALTER ROLE {$rolle} LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS PASSWORD ".DB::getPdo()->quote($passwort));
            DB::statement('REVOKE CREATE ON SCHEMA public FROM PUBLIC');
            DB::statement("GRANT USAGE ON SCHEMA public TO {$rolle}");
            DB::statement("GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO {$rolle}");
            DB::statement("GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO {$rolle}");
            DB::statement("REVOKE INSERT, UPDATE, DELETE ON migrations FROM {$rolle}");
            // Diese Listen führt allein docker/sichern.sh, ein Protokolleintrag ändert sich nie
            DB::statement("REVOKE INSERT, UPDATE, DELETE ON sicherungen, sicherungsdateien FROM {$rolle}");
            DB::statement("REVOKE UPDATE, DELETE ON sicherungsauftraege FROM {$rolle}");
            DB::statement("REVOKE UPDATE ON protokoll FROM {$rolle}");
        });
        $this->info("Rechte der Rolle {$rolle} sind aktuell.");

        return self::SUCCESS;
    }
}
