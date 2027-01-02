<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('sprache', 5)->default('de'));
        // Woraus der deutsche Text entstanden ist, damit er sich in anderen Sprachen zeigen lässt (App\Support\Satz)
        Schema::table('verlauf', fn (Blueprint $table) => $table->jsonb('vorlage')->nullable());
        Schema::table('protokoll', function (Blueprint $table) {
            $table->jsonb('vorlage')->nullable();
            $table->jsonb('vorlage_details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('protokoll', fn (Blueprint $table) => $table->dropColumn(['vorlage', 'vorlage_details']));
        Schema::table('verlauf', fn (Blueprint $table) => $table->dropColumn('vorlage'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('sprache'));
    }
};
