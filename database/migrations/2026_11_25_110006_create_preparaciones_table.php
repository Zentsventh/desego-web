<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `preparaciones` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `detalle_id` BIGINT UNSIGNED NOT NULL,
  `estacion_id` BIGINT UNSIGNED NOT NULL,
  `cantidad` INT NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `inicio_en` DATETIME(6) NULL,
  `fin_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  KEY `ix_preparaciones_1` (`estacion_id`, `estado`),
  CONSTRAINT `ck_preparaciones_1` CHECK (cantidad > 0),
  CONSTRAINT `ck_preparaciones_2` CHECK (fin_en IS NULL OR (inicio_en IS NOT NULL AND fin_en >= inicio_en))
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('preparaciones');
    }
};
