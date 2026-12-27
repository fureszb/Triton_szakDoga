<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ugyfel', function (Blueprint $table) {
            $table->unsignedBigInteger('billingo_partner_id')->nullable();
        });

        // A számlán már választható volt a készpénz, a befizetés rögzítése viszont hibára futott
        DB::statement("ALTER TABLE fizetesek MODIFY fizetes_mod ENUM('stripe','banki_atutalas','keszpenz') NOT NULL DEFAULT 'stripe'");
    }

    public function down(): void
    {
        // A készpénzes sorok elvesznének a szűkebb listával, ezért az enum bővítése megmarad
        Schema::table('ugyfel', fn (Blueprint $table) => $table->dropColumn('billingo_partner_id'));
    }
};
