<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fizetes_emlekeztetok', function (Blueprint $table) {
            // auto   = Laravel Scheduler indította
            // manualis = admin kézzel indította (EmlekeztetoController)
            $table->enum('kuldesi_mod', ['auto', 'manualis'])->default('auto')->after('tipus');

            // Hány nappal határidő előtt (pozitív) vagy után (negatív) ment ki
            // pl. 3 = 3 nappal előtte, -7 = 7 nappal a lejárat után
            $table->smallInteger('napok_hatra')->nullable()->after('kuldesi_mod');
        });
    }

    public function down(): void
    {
        Schema::table('fizetes_emlekeztetok', function (Blueprint $table) {
            $table->dropColumn(['kuldesi_mod', 'napok_hatra']);
        });
    }
};
