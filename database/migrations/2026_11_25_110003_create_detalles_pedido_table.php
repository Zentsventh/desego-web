<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `detalles_pedido` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pedido_id` BIGINT UNSIGNED NOT NULL,
  `variante_id` BIGINT UNSIGNED NOT NULL,
  `descripcion_snapshot` VARCHAR(220) NOT NULL,
  `cantidad` INT NOT NULL,
  `precio_unitario` DECIMAL(12,2) NOT NULL,
  `descuento_unitario` DECIMAL(12,2) NOT NULL,
  `observacion` VARCHAR(300) NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_detalles_pedido_1` CHECK (cantidad > 0),
  CONSTRAINT `ck_detalles_pedido_2` CHECK (precio_unitario >= 0),
  CONSTRAINT `ck_detalles_pedido_3` CHECK (descuento_unitario BETWEEN 0 AND precio_unitario)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('detalles_pedido');
    }
};
