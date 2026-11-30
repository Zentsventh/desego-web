<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `auditoria_eventos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` BIGINT UNSIGNED NULL,
  `accion` VARCHAR(110) NOT NULL,
  `entidad` VARCHAR(90) NOT NULL,
  `registro_id` BIGINT UNSIGNED NULL,
  `datos_resumen` JSON NULL,
  `registrado_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_auditoria_eventos_1` (`entidad`, `registro_id`, `registrado_en`)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria_eventos');
    }
};
