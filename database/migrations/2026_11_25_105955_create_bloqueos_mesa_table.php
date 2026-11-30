<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `bloqueos_mesa` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reserva_id` BIGINT UNSIGNED NOT NULL,
  `mesa_id` BIGINT UNSIGNED NOT NULL,
  `inicio_en` DATETIME(6) NOT NULL,
  `fin_en` DATETIME(6) NOT NULL,
  `estado` VARCHAR(20) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_bloqueos_mesa_1` (`mesa_id`, `inicio_en`, `fin_en`, `estado`),
  CONSTRAINT `ck_bloqueos_mesa_1` CHECK (inicio_en < fin_en)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('bloqueos_mesa');
    }
};
