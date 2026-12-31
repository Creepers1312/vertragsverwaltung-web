<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ein Mandant ist ein abgeschlossener Bereich, zunächst ein Haushalt
        Schema::create('mandanten', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        // Wer gehört mit welcher Rolle zu welchem Mandanten?
        Schema::create('mitgliedschaften', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mandant_id')->constrained('mandanten')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('rolle', 20);
            $table->timestamps();
            $table->unique(['mandant_id', 'user_id']);
        });

        Schema::create('einladungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mandant_id')->constrained('mandanten')->cascadeOnDelete();
            $table->string('email');
            $table->string('rolle', 20);
            // Nur die Prüfsumme – der Link selbst ist nirgends gespeichert
            $table->string('token_hash', 64)->unique();
            $table->timestamp('gueltig_bis');
            $table->timestamps();
            $table->unique(['mandant_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('einladungen');
        Schema::dropIfExists('mitgliedschaften');
        Schema::dropIfExists('mandanten');
    }
};
