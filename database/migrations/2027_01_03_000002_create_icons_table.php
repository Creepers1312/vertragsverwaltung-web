<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('icons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mandant_id')->index()->constrained('mandanten')->cascadeOnDelete();
            $table->string('name', 60);
            // Kleines PNG in Base64. In der Datenbank, damit es ohne weiteres Zutun in jeder Sicherung steckt.
            $table->text('bild');
            $table->timestamps();
        });
        DB::statement('ALTER TABLE icons ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY icons_haushalt ON icons USING (mandant_id = NULLIF(current_setting('app.mandant', true), '')::bigint)");

        // Ein Icon gilt für beliebig viele Verträge. Wird es gelöscht, zeigen sie wieder das Symbol ihrer Vertragsart.
        Schema::table('vertraege', fn (Blueprint $table) => $table->foreignId('icon_id')->nullable()->index()->constrained('icons')->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('vertraege', fn (Blueprint $table) => $table->dropConstrainedForeignId('icon_id'));
        Schema::dropIfExists('icons');
    }
};
