<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mandanten', function (Blueprint $table) {
            $table->string('paperless_url')->nullable();
            // Woran Verträge zu erkennen sind (Nummern aus Paperless-ngx) und welches Schlagwort welche Vertragsart meint
            $table->jsonb('paperless_typen')->default('[]');
            $table->jsonb('paperless_tags')->default('[]');
            $table->jsonb('paperless_arten')->default('{}');
        });
        // Jede Person nutzt ihren eigenen Zugang, verschlüsselt mit APP_KEY
        Schema::table('mitgliedschaften', fn (Blueprint $table) => $table->text('paperless_token')->nullable());

        Schema::create('dokumente', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vertrag_id')->constrained('vertraege')->cascadeOnDelete();
            // Mit dem Zugang dieser Person zeigt die Anwendung das Dokument auch denen, die es in Paperless nicht sehen
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('paperless_id');
            $table->string('titel');
            $table->date('datum')->nullable();
            $table->string('rolle', 20);
            $table->timestamps();
            $table->unique(['vertrag_id', 'paperless_id']);
        });
        DB::statement('ALTER TABLE dokumente ENABLE ROW LEVEL SECURITY');
        DB::statement('CREATE POLICY dokumente_sichtbar ON dokumente USING (EXISTS (SELECT 1 FROM vertraege v WHERE v.id = vertrag_id))');

        // „Kein Vertrag“ gilt für den ganzen Haushalt
        Schema::create('paperless_ausgeblendet', function (Blueprint $table) {
            $table->foreignId('mandant_id')->constrained('mandanten')->cascadeOnDelete();
            $table->unsignedBigInteger('paperless_id');
            $table->primary(['mandant_id', 'paperless_id']);
        });
        DB::statement('ALTER TABLE paperless_ausgeblendet ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY ausgeblendet_haushalt ON paperless_ausgeblendet USING (mandant_id = NULLIF(current_setting('app.mandant', true), '')::bigint)");
    }

    public function down(): void
    {
        Schema::dropIfExists('paperless_ausgeblendet');
        Schema::dropIfExists('dokumente');
        Schema::table('mitgliedschaften', fn (Blueprint $table) => $table->dropColumn('paperless_token'));
        Schema::table('mandanten', fn (Blueprint $table) => $table->dropColumn(['paperless_url', 'paperless_typen', 'paperless_tags', 'paperless_arten']));
    }
};
