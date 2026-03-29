<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('szerviz_bejelentesek', function (Blueprint $table) {
            $table->bigIncrements('id');

            // ─── Kontextus ────────────────────────────────────────────────────
            $table->unsignedBigInteger('megrendeles_id');
            $table->unsignedBigInteger('ugyfel_id');

            // ─── Tartalom ─────────────────────────────────────────────────────
            $table->string('cim', 255);
            $table->text('leiras');

            // ─── Státusz életciklus ───────────────────────────────────────────
            // bekulve → visszaigazolva → folyamatban → megoldva → lezarva
            $table->enum('statusz', [
                'bekulve',
                'visszaigazolva',
                'folyamatban',
                'megoldva',
                'lezarva',
            ])->default('bekulve');

            // ─── Prioritás ────────────────────────────────────────────────────
            $table->enum('prioritas', ['normal', 'surgos'])->default('normal');

            // ─── Admin visszajelzés ───────────────────────────────────────────
            $table->text('admin_megjegyzes')->nullable();

            // ─── Lezárás időpontja ────────────────────────────────────────────
            $table->timestamp('lezarva_at')->nullable();

            $table->timestamps();

            // ─── Foreign keys ──────────────────────────────────────────────────
            $table->foreign('megrendeles_id')
                ->references('Megrendeles_ID')->on('megrendeles')
                ->onDelete('cascade');

            $table->foreign('ugyfel_id')
                ->references('Ugyfel_ID')->on('ugyfel')
                ->onDelete('cascade');

            // ─── Indexek ──────────────────────────────────────────────────────
            $table->index('statusz');
            $table->index('prioritas');
            $table->index(['megrendeles_id', 'statusz']);
            $table->index('ugyfel_id');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('szerviz_bejelentesek');
    }
};
