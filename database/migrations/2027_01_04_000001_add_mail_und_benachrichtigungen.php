<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Höchstens eine Zeile. Ohne sie gelten MAIL_HOST und die anderen Angaben aus der .env, ohne Host ist der Versand aus.
        Schema::create('maileinstellungen', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('host', 200)->nullable();
            $table->unsignedInteger('port')->default(587);
            $table->string('verschluesselung', 10)->default('starttls');
            $table->string('benutzer', 200)->nullable();
            $table->text('passwort')->nullable();
            $table->string('absender', 255)->nullable();
            $table->string('absendername', 100)->nullable();
            $table->timestamp('geaendert_am');
        });
        DB::statement('ALTER TABLE maileinstellungen ADD CHECK (id = 1)');

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('erinnerung_kuendigung')->default(true);
            $table->unsignedSmallInteger('erinnerung_stunde')->default(7);
        });
        // Wer bisher keine E-Mails wollte, bekommt auch weiter keine
        DB::table('users')->whereRaw("erinnerung_tage = '[]'::jsonb")->update(['erinnerung_kuendigung' => false]);

        // An welchem Tag die Verträge zuletzt für diese Person geprüft wurden
        Schema::table('mitgliedschaften', fn (Blueprint $table) => $table->date('erinnerung_geprueft')->nullable());
    }

    public function down(): void
    {
        Schema::table('mitgliedschaften', fn (Blueprint $table) => $table->dropColumn('erinnerung_geprueft'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['erinnerung_kuendigung', 'erinnerung_stunde']));
        Schema::dropIfExists('maileinstellungen');
    }
};
