<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE fizetes_audit_log MODIFY COLUMN esemeny ENUM(
            'szamla_kiallitva',
            'dijbekero_kiallitva',
            'statusz_valtozas',
            'fizetes_rogzitve',
            'fizetes_teljesult',
            'fizetes_sikertelen',
            'storno_kiallitva',
            'billingo_szinkron',
            'emlekeztetokuldve',
            'manualis_fizetes',
            'atutalas_bejelentve',
            'ertesito_email_kuldve'
        ) NOT NULL");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE fizetes_audit_log MODIFY COLUMN esemeny ENUM(
            'szamla_kiallitva',
            'dijbekero_kiallitva',
            'statusz_valtozas',
            'fizetes_rogzitve',
            'fizetes_teljesult',
            'fizetes_sikertelen',
            'storno_kiallitva',
            'billingo_szinkron',
            'emlekeztetokuldve',
            'manualis_fizetes',
            'atutalas_bejelentve'
        ) NOT NULL");
    }
};
