<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `despachos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pedido_id` BIGINT UNSIGNED NOT NULL,
  `zona_id` BIGINT UNSIGNED NOT NULL,
  `direccion_cliente_id` BIGINT UNSIGNED NULL,
  `direccion_snapshot` VARCHAR(250) NOT NULL,
  `repartidor_id` BIGINT UNSIGNED NULL,
  `estado` VARCHAR(24) NOT NULL,
  `empaquetado_por` BIGINT UNSIGNED NULL,
  `salida_en` DATETIME(6) NULL,
  `tarifa_aplicada` DECIMAL(12,2) NOT NULL,
  `entrega_confirmada_por` BIGINT UNSIGNED NULL,
  `liquidado_por` BIGINT UNSIGNED NULL,
  `liquidado_en` DATETIME(6) NULL,
  `entregado_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_despachos_1` (`pedido_id`),
  KEY `ix_despachos_1` (`estado`, `salida_en`),
  CONSTRAINT `ck_despachos_1` CHECK (tarifa_aplicada >= 0),
  CONSTRAINT `ck_despachos_2` CHECK (entregado_en IS NULL OR entrega_confirmada_por IS NOT NULL),
  CONSTRAINT `ck_despachos_3` CHECK ((liquidado_en IS NULL) = (liquidado_por IS NULL))
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('despachos');
    }
};
