<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('esemeny_log', function (Blueprint $table) {
            // ─── Azonosítók ────────────────────────────────────────────────────
            $table->bigIncrements('log_id');

            // ─── Modul (melyik funkcionális terület generálta) ─────────────────
            // ha          → Home Assistant kapcsolat, állapotlekérés, webhook
            // szerviz     → Szervizbejelentések életciklusa
            // pdf         → Megrendelés / számla PDF generálás
            // emlekezteteto → Késedelmes számla emlékeztetők
            // fizetes     → Fizetési folyamatok (kiegészíti a fizetes_audit_log-ot)
            // rendszer    → Általános alkalmazás-szintű események
            // webhook     → Bejövő webhook események
            $table->enum('modul', [
                'ha',
                'szerviz',
                'pdf',
                'emlekezteteto',
                'fizetes',
                'rendszer',
                'webhook',
            ]);

            // ─── Esemény típusa – szabad string (nem enum, rugalmasabb bővítéshez) ──
            // Példák: 'ha_token_mentve', 'szerviz_statusz_valtozas',
            //         'pdf_generalva', 'emlekeztetokuldve', 'webhook_fogadva'
            $table->string('esemeny_tipus', 100);

            // ─── Emberi olvasásra szánt leírás ────────────────────────────────
            $table->text('leiras')->nullable();

            // ─── Kontextus (ki, mihez) ─────────────────────────────────────────
            // NULL = automatikus rendszerfolyamat (scheduler, webhook)
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('megrendeles_id')->nullable();

            // ─── Tetszőleges struktúrált adat JSON-ban ────────────────────────
            // pl. {"ha_url": "http://...", "allapot": "online", "entitasok": 12}
            $table->json('metadata')->nullable();

            // ─── IP cím (IPv4 + IPv6 kompatibilis, 45 kar.) ───────────────────
            $table->string('ip_cim', 45)->nullable();

            // ─── CSAK created_at – audit log immutable ────────────────────────
            $table->timestamp('created_at')->useCurrent();

            // ─── Foreign keys ──────────────────────────────────────────────────
            $table->foreign('user_id')
                ->references('User_ID')->on('users')
                ->onDelete('set null');

            $table->foreign('megrendeles_id')
                ->references('Megrendeles_ID')->on('megrendeles')
                ->onDelete('set null');

            // ─── Indexek ───────────────────────────────────────────────────────
            $table->index('modul');
            $table->index('esemeny_tipus');
            $table->index('created_at');
            $table->index(['modul', 'esemeny_tipus']);
            $table->index(['megrendeles_id', 'created_at']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('esemeny_log');
    }
};
