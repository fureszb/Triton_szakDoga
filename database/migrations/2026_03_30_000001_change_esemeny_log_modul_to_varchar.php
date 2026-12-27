<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // ENUM → VARCHAR(50) – új modulokat (adat, auth) is fogad
        \Illuminate\Support\Facades\DB::statement(
            "ALTER TABLE esemeny_log MODIFY COLUMN modul VARCHAR(50) NOT NULL"
        );
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\DB::statement(
            "ALTER TABLE esemeny_log MODIFY COLUMN modul ENUM(
                'ha','szerviz','pdf','emlekezteteto','fizetes','rendszer','webhook'
            ) NOT NULL"
        );
    }
};
