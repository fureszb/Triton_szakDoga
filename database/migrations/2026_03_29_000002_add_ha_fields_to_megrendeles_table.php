<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('megrendeles', function (Blueprint $table) {
            // ─── Home Assistant kapcsolat ─────────────────────────────────────
            // ha_url: az ügyfél HA instance nyilvános/VPN URL-je
            $table->string('ha_url', 500)->nullable()->after('pdf_eleresi_ut');

            // ha_token: long-lived access token – Laravel encrypt() AES-256-CBC
            // Az APP_KEY a .env-ben él, soha nem kerül verziókövetőbe
            $table->text('ha_token')->nullable()->after('ha_url');

            // ha_aktiv: gyors on/off kapcsoló – ha false, a backend nem hívja a HA API-t
            $table->boolean('ha_aktiv')->default(false)->after('ha_token');

            // ha_utolso_ellenorzes: mikor kérdeztük le utoljára a HA állapotát
            $table->timestamp('ha_utolso_ellenorzes')->nullable()->after('ha_aktiv');

            // ha_webhook_secret: HMAC-SHA256 ellenőrzéshez használt shared secret
            // A HA oldalán is be kell állítani ezt az értéket
            $table->string('ha_webhook_secret', 128)->nullable()->after('ha_utolso_ellenorzes');
        });
    }

    public function down(): void
    {
        Schema::table('megrendeles', function (Blueprint $table) {
            $table->dropColumn([
                'ha_url',
                'ha_token',
                'ha_aktiv',
                'ha_utolso_ellenorzes',
                'ha_webhook_secret',
            ]);
        });
    }
};
