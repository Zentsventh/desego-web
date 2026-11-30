<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `direcciones_cliente` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cliente_id` BIGINT UNSIGNED NOT NULL,
  `etiqueta` VARCHAR(50) NULL,
  `distrito` VARCHAR(90) NOT NULL,
  `direccion` VARCHAR(240) NOT NULL,
  `referencia` VARCHAR(240) NULL,
  `activa` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_direcciones_cliente_1` CHECK (activa IN (0, 1))
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('direcciones_cliente');
    }
};
