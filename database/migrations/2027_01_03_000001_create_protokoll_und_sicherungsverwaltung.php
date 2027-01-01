<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ohne Mandant betrifft ein Eintrag die ganze Installation. Vertragsdaten gehören hier nicht hinein.
        Schema::create('protokoll', function (Blueprint $table) {
            $table->id();
            $table->timestamp('zeitpunkt')->index();
            $table->foreignId('mandant_id')->nullable()->constrained('mandanten')->cascadeOnDelete();
            $table->string('stufe', 10);
            $table->string('bereich', 20);
            $table->string('text', 300);
            $table->string('details', 500)->nullable();
        });

        // Was im Ordner für Sicherungen liegt, gepflegt von docker/sichern.sh. Die Anwendung selbst sieht den Ordner nicht.
        Schema::create('sicherungsdateien', function (Blueprint $table) {
            $table->string('datei', 200)->primary();
            $table->unsignedBigInteger('groesse');
        });

        // Aufträge der Anwendung an den Dienst „sicherung“
        Schema::create('sicherungsauftraege', function (Blueprint $table) {
            $table->id();
            $table->string('art', 10);
            $table->string('datei', 200)->default('');
            $table->timestamp('angelegt_am');
            $table->timestamp('erledigt_am')->nullable();
            $table->string('fehler', 300)->nullable();
        });
        DB::statement("ALTER TABLE sicherungsauftraege ADD CHECK (art IN ('sichern', 'loeschen')), ADD CHECK (datei ~ '^[A-Za-z0-9._-]*$')");
        // Derselbe Auftrag wartet nur einmal
        DB::statement('CREATE UNIQUE INDEX sicherungsauftraege_offen ON sicherungsauftraege (art, datei) WHERE erledigt_am IS NULL');

        // Höchstens eine Zeile. Ohne sie gilt BACKUP_TAGE aus der .env.
        Schema::create('sicherungseinstellungen', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->unsignedSmallInteger('tage');
            $table->timestamp('geaendert_am');
        });
        DB::statement('ALTER TABLE sicherungseinstellungen ADD CHECK (id = 1)');
    }

    public function down(): void
    {
        foreach (['sicherungseinstellungen', 'sicherungsauftraege', 'sicherungsdateien', 'protokoll'] as $tabelle) {
            Schema::dropIfExists($tabelle);
        }
    }
};
