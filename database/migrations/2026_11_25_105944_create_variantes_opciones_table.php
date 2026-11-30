<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `variantes_opciones` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `variante_id` BIGINT UNSIGNED NOT NULL,
  `opcion_id` BIGINT UNSIGNED NOT NULL,
  `cantidad_min` INT NOT NULL,
  `cantidad_max` INT NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_variantes_opciones_1` (`variante_id`, `opcion_id`),
  CONSTRAINT `ck_variantes_opciones_1` CHECK (cantidad_min >= 0),
  CONSTRAINT `ck_variantes_opciones_2` CHECK (cantidad_max >= cantidad_min)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('variantes_opciones');
    }
};
