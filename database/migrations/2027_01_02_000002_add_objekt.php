<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Als Text am Vertrag statt als eigene Liste: so gelten die Zeilenregeln, und niemand sieht Objekte aus fremden privaten Verträgen
        Schema::table('vertraege', fn (Blueprint $table) => $table->string('objekt', 60)->nullable());
    }

    public function down(): void
    {
        Schema::table('vertraege', fn (Blueprint $table) => $table->dropColumn('objekt'));
    }
};
