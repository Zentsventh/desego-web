<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `asistencias` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `asignacion_id` BIGINT UNSIGNED NOT NULL,
  `entrada_en` DATETIME(6) NULL,
  `salida_en` DATETIME(6) NULL,
  `observacion` VARCHAR(255) NULL,
  `registrada_por` BIGINT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_asistencias_1` (`asignacion_id`),
  CONSTRAINT `ck_asistencias_1` CHECK (salida_en IS NULL OR (entrada_en IS NOT NULL AND salida_en > entrada_en))
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('asistencias');
    }
};
