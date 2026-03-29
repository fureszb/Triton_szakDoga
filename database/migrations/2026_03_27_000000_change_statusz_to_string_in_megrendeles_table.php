<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 0 → temp marker, mert az ALTER után '0' stringként nem egyezne
        DB::statement("UPDATE `megrendeles` SET `Statusz` = 99 WHERE `Statusz` = 0");

        DB::statement("ALTER TABLE `megrendeles` CHANGE `Statusz` `statusz` VARCHAR(20) NOT NULL DEFAULT 'Folyamatban'");

        DB::statement("UPDATE `megrendeles` SET `statusz` = 'Folyamatban' WHERE `statusz` = '1'");
        DB::statement("UPDATE `megrendeles` SET `statusz` = 'Befejezve'   WHERE `statusz` = '99'");
    }

    public function down(): void
    {
        DB::statement("UPDATE `megrendeles` SET `statusz` = 1 WHERE `statusz` IN ('Folyamatban', 'Számlára vár', 'Fizetésre vár')");
        DB::statement("UPDATE `megrendeles` SET `statusz` = 0 WHERE `statusz` = 'Befejezve'");

        DB::statement("ALTER TABLE `megrendeles` CHANGE `statusz` `Statusz` TINYINT(1) NOT NULL DEFAULT 0");
    }
};
