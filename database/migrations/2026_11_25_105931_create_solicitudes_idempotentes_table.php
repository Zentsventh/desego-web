<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `solicitudes_idempotentes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `operacion` VARCHAR(80) NOT NULL,
  `clave` VARCHAR(130) NOT NULL,
  `hash_solicitud` VARCHAR(128) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `respuesta_resumen` JSON NULL,
  `creada_en` DATETIME(6) NOT NULL,
  `completada_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_solicitudes_idempotentes_1` (`operacion`, `clave`)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_idempotentes');
    }
};
