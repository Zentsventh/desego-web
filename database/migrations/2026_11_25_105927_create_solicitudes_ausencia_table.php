<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `solicitudes_ausencia` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `empleado_id` BIGINT UNSIGNED NOT NULL,
  `tipo` VARCHAR(30) NOT NULL,
  `fecha_inicio` DATE NOT NULL,
  `fecha_fin` DATE NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `aprobada_por` BIGINT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_solicitudes_ausencia_1` CHECK (fecha_inicio <= fecha_fin)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_ausencia');
    }
};
