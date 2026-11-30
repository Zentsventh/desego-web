<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `intentos_pasarela` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pago_id` BIGINT UNSIGNED NOT NULL,
  `proveedor` VARCHAR(35) NOT NULL,
  `referencia` VARCHAR(160) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `respuesta_hash` VARCHAR(128) NULL,
  `confirmado_en` DATETIME(6) NULL,
  `monto_solicitado` DECIMAL(12,2) NOT NULL,
  `medio` VARCHAR(30) NOT NULL,
  `creado_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_intentos_pasarela_1` (`proveedor`, `referencia`),
  CONSTRAINT `ck_intentos_pasarela_1` CHECK (monto_solicitado > 0)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('intentos_pasarela');
    }
};
