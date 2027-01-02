<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ein Eintrag je angemeldetem Browser. Ohne Eintrag gilt weder die Sitzung noch „Angemeldet bleiben“.
        Schema::create('geraete', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained('users')->cascadeOnDelete();
            // Nur Browser und Betriebssystem, zum Beispiel „Firefox auf Windows“. Mehr wird nicht gespeichert.
            $table->string('name', 60);
            // Prüfsumme des Schlüssels für „Angemeldet bleiben“, leer ohne diese Auswahl
            $table->string('merker', 64)->nullable()->unique();
            $table->timestamp('angemeldet_am');
            $table->timestamp('zuletzt_am');
        });

        Schema::table('users', function (Blueprint $table) {
            // Gewünschte neue Adresse, bis der Link in der E-Mail bestätigt ist
            $table->string('email_neu')->nullable();
            $table->string('email_neu_token', 64)->nullable()->unique();
            $table->timestamp('email_neu_bis')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['email_neu', 'email_neu_token', 'email_neu_bis']));
        Schema::dropIfExists('geraete');
    }
};
