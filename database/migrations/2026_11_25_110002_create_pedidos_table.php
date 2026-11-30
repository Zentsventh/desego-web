<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `pedidos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cuenta_id` BIGINT UNSIGNED NOT NULL,
  `cliente_id` BIGINT UNSIGNED NULL,
  `creado_por` BIGINT UNSIGNED NULL,
  `canal` VARCHAR(20) NOT NULL,
  `modalidad` VARCHAR(24) NOT NULL,
  `estado` VARCHAR(24) NOT NULL,
  `clave_idempotencia` VARCHAR(130) NOT NULL,
  `creado_en` DATETIME(6) NOT NULL,
  `participante_id` BIGINT UNSIGNED NULL,
  `confirmado_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pedidos_1` (`clave_idempotencia`),
  KEY `ix_pedidos_1` (`cuenta_id`, `estado`),
  KEY `ix_pedidos_2` (`canal`, `creado_en`)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('pedidos');
    }
};
