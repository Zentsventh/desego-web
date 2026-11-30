<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `reservas` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cliente_id` BIGINT UNSIGNED NULL,
  `contacto_nombre` VARCHAR(160) NOT NULL,
  `contacto_telefono` VARCHAR(30) NOT NULL,
  `personas` INT NOT NULL,
  `inicio_en` DATETIME(6) NOT NULL,
  `fin_en` DATETIME(6) NOT NULL,
  `retencion_expira_en` DATETIME(6) NULL,
  `anticipo_requerido` TINYINT(1) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `creada_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_reservas_1` (`inicio_en`, `fin_en`, `estado`),
  CONSTRAINT `ck_reservas_1` CHECK (personas > 0),
  CONSTRAINT `ck_reservas_2` CHECK (inicio_en < fin_en),
  CONSTRAINT `ck_reservas_3` CHECK (anticipo_requerido IN (0, 1))
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('reservas');
    }
};
