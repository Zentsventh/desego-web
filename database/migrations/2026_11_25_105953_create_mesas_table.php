<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `mesas` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `codigo` VARCHAR(20) NOT NULL,
  `capacidad` INT NOT NULL,
  `sector` VARCHAR(60) NULL,
  `posicion_x` DECIMAL(8,2) NULL,
  `posicion_y` DECIMAL(8,2) NULL,
  `qr_codigo` VARCHAR(120) NULL,
  `estado` VARCHAR(24) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mesas_1` (`codigo`),
  UNIQUE KEY `uq_mesas_2` (`qr_codigo`),
  CONSTRAINT `ck_mesas_1` CHECK (capacidad > 0)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('mesas');
    }
};
