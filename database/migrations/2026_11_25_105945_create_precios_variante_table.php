<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `precios_variante` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `variante_id` BIGINT UNSIGNED NOT NULL,
  `canal` VARCHAR(24) NOT NULL,
  `precio` DECIMAL(12,2) NOT NULL,
  `valido_desde` DATETIME(6) NOT NULL,
  `valido_hasta` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  KEY `ix_precios_variante_1` (`variante_id`, `canal`, `valido_desde`, `valido_hasta`),
  CONSTRAINT `ck_precios_variante_1` CHECK (precio >= 0),
  CONSTRAINT `ck_precios_variante_2` CHECK (valido_hasta IS NULL OR valido_hasta > valido_desde)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('precios_variante');
    }
};
