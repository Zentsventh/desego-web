<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `conciliaciones` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `desde_en` DATETIME(6) NOT NULL,
  `hasta_en` DATETIME(6) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `responsable_id` BIGINT UNSIGNED NULL,
  `cerrada_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_conciliaciones_1` CHECK (desde_en < hasta_en)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('conciliaciones');
    }
};
