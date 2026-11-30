<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `opciones_detalle_pedido` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `detalle_id` BIGINT UNSIGNED NOT NULL,
  `opcion_id` BIGINT UNSIGNED NOT NULL,
  `cantidad` INT NOT NULL,
  `precio_unitario` DECIMAL(12,2) NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_opciones_detalle_pedido_1` CHECK (cantidad > 0),
  CONSTRAINT `ck_opciones_detalle_pedido_2` CHECK (precio_unitario >= 0)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('opciones_detalle_pedido');
    }
};
