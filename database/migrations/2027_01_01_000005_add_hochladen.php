<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dokumente', function (Blueprint $table) {
            // Nach dem Hochladen dauert es, bis Paperless-ngx eine Nummer vergibt
            $table->unsignedBigInteger('paperless_id')->nullable()->change();
            $table->string('fehler')->nullable();
        });
    }

    public function down(): void
    {
        DB::table('dokumente')->whereNull('paperless_id')->delete();
        Schema::table('dokumente', function (Blueprint $table) {
            $table->unsignedBigInteger('paperless_id')->nullable(false)->change();
            $table->dropColumn('fehler');
        });
    }
};
