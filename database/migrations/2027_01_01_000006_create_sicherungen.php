<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Eine Zeile je gelungener automatischer Sicherung, geschrieben von docker/sichern.sh */
    public function up(): void
    {
        Schema::create('sicherungen', function (Blueprint $table) {
            $table->timestamp('fertig_am')->primary();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sicherungen');
    }
};
