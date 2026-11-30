<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `solicitudes_atencion` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sesion_id` BIGINT UNSIGNED NOT NULL,
  `tipo` VARCHAR(35) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `solicitada_en` DATETIME(6) NOT NULL,
  `atendida_por` BIGINT UNSIGNED NULL,
  `atendida_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_atencion');
    }
};
