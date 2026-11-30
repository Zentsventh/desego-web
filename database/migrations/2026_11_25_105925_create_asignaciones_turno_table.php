<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `asignaciones_turno` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `empleado_id` BIGINT UNSIGNED NOT NULL,
  `turno_id` BIGINT UNSIGNED NOT NULL,
  `fecha` DATE NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_asignaciones_turno_1` (`empleado_id`, `turno_id`, `fecha`)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('asignaciones_turno');
    }
};
