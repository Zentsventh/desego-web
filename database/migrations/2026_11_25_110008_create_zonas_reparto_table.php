<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `zonas_reparto` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(110) NOT NULL,
  `tarifa` DECIMAL(12,2) NOT NULL,
  `activa` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_zonas_reparto_1` (`nombre`),
  CONSTRAINT `ck_zonas_reparto_1` CHECK (tarifa >= 0),
  CONSTRAINT `ck_zonas_reparto_2` CHECK (activa IN (0, 1))
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('zonas_reparto');
    }
};
