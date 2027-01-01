<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Verschlüsselt mit APP_KEY. Erst mit bestätigtem Code eingetragen, ein Wert heißt also: eingeschaltet
            $table->text('faktor_geheimnis')->nullable();
            $table->timestamp('faktor_seit')->nullable();
            // Zeitfenster des zuletzt benutzten Codes, damit keiner zweimal gilt
            $table->unsignedBigInteger('faktor_zuletzt')->default(0);
            // Prüfsummen der noch unbenutzten Ersatzcodes
            $table->jsonb('faktor_ersatz')->default('[]');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['faktor_geheimnis', 'faktor_seit', 'faktor_zuletzt', 'faktor_ersatz']));
    }
};
