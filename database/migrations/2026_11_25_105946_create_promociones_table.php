<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `promociones` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `codigo` VARCHAR(50) NOT NULL,
  `nombre` VARCHAR(130) NOT NULL,
  `descuento_pct` DECIMAL(7,2) NOT NULL,
  `desde` DATETIME(6) NOT NULL,
  `hasta` DATETIME(6) NOT NULL,
  `activa` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_promociones_1` (`codigo`),
  CONSTRAINT `ck_promociones_1` CHECK (descuento_pct BETWEEN 0 AND 100),
  CONSTRAINT `ck_promociones_2` CHECK (desde < hasta),
  CONSTRAINT `ck_promociones_3` CHECK (activa IN (0, 1))
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('promociones');
    }
};
