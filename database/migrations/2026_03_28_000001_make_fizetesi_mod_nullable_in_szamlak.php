<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE szamlak MODIFY COLUMN fizetesi_mod ENUM('stripe','banki_atutalas','keszpenz') NULL DEFAULT NULL");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE szamlak MODIFY COLUMN fizetesi_mod ENUM('stripe','banki_atutalas','keszpenz') NOT NULL DEFAULT 'stripe'");
    }
};
