<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vertraege', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mandant_id')->index()->constrained('mandanten')->cascadeOnDelete();
            // Wer den Vertrag angelegt hat. Private Verträge bleiben erhalten, wenn die Person den Haushalt verlässt.
            $table->foreignId('besitzer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('zustaendig_id')->nullable()->constrained('mitgliedschaften')->nullOnDelete();
            $table->boolean('privat')->default(false);

            $table->string('name', 150);
            $table->string('art', 30);
            $table->string('anbieter', 150)->nullable();
            $table->string('vertragsnummer', 100)->nullable();
            $table->string('kundennummer', 100)->nullable();
            $table->text('notizen')->nullable();

            $table->date('beginn')->nullable();
            $table->unsignedSmallInteger('laufzeit_monate')->nullable();
            // Bekanntes Ende der laufenden Laufzeit, hat Vorrang vor Beginn und Mindestlaufzeit
            $table->date('laufzeit_ende')->nullable();
            $table->string('danach', 20)->nullable();
            $table->unsignedSmallInteger('verlaengerung_monate')->nullable();
            $table->unsignedSmallInteger('frist_wert')->nullable();
            $table->string('frist_einheit', 10)->default('monate');
            $table->boolean('geprueft')->default(false);

            $table->unsignedInteger('betrag_cent')->nullable();
            // Abstand der Zahlungen in Monaten, 0 bedeutet einmalig
            $table->unsignedSmallInteger('zahlung_monate')->default(1);

            $table->timestamps();
            $table->softDeletes();
        });

        // Zweite Sicherung neben der Anwendung: Ohne gesetzten Haushalt ist nichts sichtbar, Privates nur für den Besitzer
        $regel = "mandant_id = NULLIF(current_setting('app.mandant', true), '')::bigint
            AND (NOT privat OR besitzer_id = NULLIF(current_setting('app.person', true), '')::bigint)";
        DB::statement('ALTER TABLE vertraege ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY vertraege_sichtbar ON vertraege USING ({$regel}) WITH CHECK ({$regel})");
    }

    public function down(): void
    {
        Schema::dropIfExists('vertraege');
    }
};
