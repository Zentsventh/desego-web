<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `reembolsos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pago_id` BIGINT UNSIGNED NOT NULL,
  `referencia` VARCHAR(160) NULL,
  `monto` DECIMAL(12,2) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `solicitado_en` DATETIME(6) NOT NULL,
  `confirmado_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reembolsos_1` (`pago_id`, `referencia`),
  KEY `ix_reembolsos_1` (`pago_id`, `estado`),
  CONSTRAINT `ck_reembolsos_1` CHECK (monto > 0),
  CONSTRAINT `ck_reembolsos_2` CHECK (confirmado_en IS NULL OR confirmado_en >= solicitado_en)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('reembolsos');
    }
};
