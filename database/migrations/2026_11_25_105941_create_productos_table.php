<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `productos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `categoria_id` BIGINT UNSIGNED NOT NULL,
  `estacion_id` BIGINT UNSIGNED NULL,
  `nombre` VARCHAR(160) NOT NULL,
  `descripcion` TEXT NULL,
  `activo` TINYINT(1) NOT NULL,
  `tipo` VARCHAR(20) NOT NULL,
  `fotografia_url` VARCHAR(500) NULL,
  `ingredientes_publicados` TEXT NULL,
  `disponible` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_productos_1` CHECK (activo IN (0, 1)),
  CONSTRAINT `ck_productos_2` CHECK (disponible IN (0, 1))
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('productos');
    }
};
