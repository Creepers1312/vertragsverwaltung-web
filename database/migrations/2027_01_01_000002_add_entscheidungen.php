<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vertraege', function (Blueprint $table) {
            $table->string('stichtag', 10)->default('tag');
            $table->string('stand', 20)->default('laufend');
            // Kündigungstag, für den „Behalten“ entschieden wurde. Beim nächsten wird wieder gefragt.
            $table->date('behalten_frist')->nullable();
            $table->date('spaeter_bis')->nullable();
            // Beim Planen festgehalten, damit eine verpasste Frist auffällt und nicht still auf die nächste springt
            $table->date('kuendigung_frist')->nullable();
            $table->date('kuendigung_zum')->nullable();
            $table->date('verschickt_am')->nullable();
            $table->date('endet_am')->nullable();
        });

        Schema::create('verlauf', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vertrag_id')->index()->constrained('vertraege')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('text');
            $table->timestamp('created_at');
        });

        // Sichtbar ist der Verlauf genau dann, wenn der Vertrag es ist. Dessen Zeilenregeln gelten in der Unterabfrage mit.
        DB::statement('ALTER TABLE verlauf ENABLE ROW LEVEL SECURITY');
        DB::statement('CREATE POLICY verlauf_sichtbar ON verlauf USING (EXISTS (SELECT 1 FROM vertraege v WHERE v.id = vertrag_id))');
    }

    public function down(): void
    {
        Schema::dropIfExists('verlauf');
        Schema::table('vertraege', fn (Blueprint $table) => $table->dropColumn([
            'stichtag', 'stand', 'behalten_frist', 'spaeter_bis', 'kuendigung_frist', 'kuendigung_zum', 'verschickt_am', 'endet_am',
        ]));
    }
};
