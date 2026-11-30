<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `disponibilidades_variante` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `variante_id` BIGINT UNSIGNED NOT NULL,
  `canal` VARCHAR(24) NOT NULL,
  `disponible` TINYINT(1) NOT NULL,
  `hora_desde` TIME NULL,
  `hora_hasta` TIME NULL,
  `actualizado_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_disponibilidades_variante_1` (`variante_id`, `canal`),
  CONSTRAINT `ck_disponibilidades_variante_1` CHECK (disponible IN (0, 1))
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('disponibilidades_variante');
    }
};
