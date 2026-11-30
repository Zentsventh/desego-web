<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `comprobantes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cuenta_id` BIGINT UNSIGNED NOT NULL,
  `tipo` VARCHAR(20) NOT NULL,
  `serie` VARCHAR(20) NOT NULL,
  `numero` VARCHAR(35) NOT NULL,
  `importe` DECIMAL(12,2) NOT NULL,
  `emitido_en` DATETIME(6) NULL,
  `estado` VARCHAR(24) NOT NULL,
  `referencia_externa` VARCHAR(160) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_comprobantes_1` (`tipo`, `serie`, `numero`),
  CONSTRAINT `ck_comprobantes_1` CHECK (importe >= 0)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('comprobantes');
    }
};
