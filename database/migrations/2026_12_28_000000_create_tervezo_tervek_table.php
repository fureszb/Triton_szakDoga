<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('megrendeles', function (Blueprint $table) {
            // Az okosotthon-tervezőben létrejött ház; a tervezőt mindig a portál hívja
            $table->unsignedBigInteger('tervezo_haz_id')->nullable();
            $table->boolean('minta')->default(false);
            // A tervező legutóbbi válasza: allapot, szereles, ellenorizve
            $table->json('tervezo_allapot')->nullable();
        });

        // A jóváhagyott tervverziók saját másolata: a tervező kiesésekor is olvasható, és nem íródik felül
        Schema::create('tervezo_tervek', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('megrendeles_id')->index();
            $table->unsignedBigInteger('haz_id');
            $table->unsignedInteger('verzio');
            $table->json('terv');
            $table->timestamps();
            $table->unique(['megrendeles_id', 'haz_id', 'verzio']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tervezo_tervek');
        Schema::table('megrendeles', fn (Blueprint $table) => $table->dropColumn(['tervezo_haz_id', 'minta', 'tervezo_allapot']));
    }
};
