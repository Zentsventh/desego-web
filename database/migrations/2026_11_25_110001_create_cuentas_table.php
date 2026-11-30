<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `cuentas` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sesion_id` BIGINT UNSIGNED NULL,
  `cliente_id` BIGINT UNSIGNED NULL,
  `estado` VARCHAR(22) NOT NULL,
  `abierta_en` DATETIME(6) NOT NULL,
  `cerrada_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cuentas_1` (`sesion_id`),
  CONSTRAINT `ck_cuentas_1` CHECK (cerrada_en IS NULL OR cerrada_en >= abierta_en)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('cuentas');
    }
};
