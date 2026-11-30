<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `clientes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` BIGINT UNSIGNED NULL,
  `nombre` VARCHAR(160) NOT NULL,
  `telefono` VARCHAR(30) NULL,
  `correo` VARCHAR(254) NULL,
  `creado_en` DATETIME(6) NOT NULL,
  `canal_contacto_preferido` VARCHAR(24) NULL,
  `preferencias_declaradas` TEXT NULL,
  `estado` VARCHAR(20) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clientes_1` (`usuario_id`)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('clientes');
    }
};
