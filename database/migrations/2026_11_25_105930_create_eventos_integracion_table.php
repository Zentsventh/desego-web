<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `eventos_integracion` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `servicio` VARCHAR(60) NOT NULL,
  `evento_externo` VARCHAR(170) NULL,
  `resumen_hash` VARCHAR(128) NULL,
  `estado` VARCHAR(24) NOT NULL,
  `intentos` INT NOT NULL,
  `siguiente_intento_en` DATETIME(6) NULL,
  `recibido_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_eventos_integracion_1` (`servicio`, `evento_externo`),
  KEY `ix_eventos_integracion_1` (`estado`, `siguiente_intento_en`),
  CONSTRAINT `ck_eventos_integracion_1` CHECK (intentos >= 0)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('eventos_integracion');
    }
};
