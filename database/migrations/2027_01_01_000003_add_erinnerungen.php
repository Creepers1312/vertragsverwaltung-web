<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tage vor einer Frist, an denen erinnert wird. Leer bedeutet keine E-Mails.
        Schema::table('users', fn (Blueprint $table) => $table->jsonb('erinnerung_tage')->default('[60, 30, 7, 1]'));

        // Welche Erinnerung ist schon verschickt? Der Anlass enthält Datum und Stufe, dadurch kommt jede nur einmal.
        Schema::create('erinnerungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vertrag_id')->constrained('vertraege')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('anlass', 60);
            $table->timestamp('created_at');
            $table->unique(['vertrag_id', 'user_id', 'anlass']);
        });
        DB::statement('ALTER TABLE erinnerungen ENABLE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY erinnerungen_eigene ON erinnerungen USING (
            user_id = NULLIF(current_setting('app.person', true), '')::bigint AND EXISTS (SELECT 1 FROM vertraege v WHERE v.id = vertrag_id))");
    }

    public function down(): void
    {
        Schema::dropIfExists('erinnerungen');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('erinnerung_tage'));
    }
};
