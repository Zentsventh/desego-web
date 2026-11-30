<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `limpiezas_mesa` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ocupacion_id` BIGINT UNSIGNED NOT NULL,
  `realizada_por` BIGINT UNSIGNED NOT NULL,
  `completada_en` DATETIME(6) NOT NULL,
  `validada` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_limpiezas_mesa_1` (`ocupacion_id`),
  CONSTRAINT `ck_limpiezas_mesa_1` CHECK (validada IN (0, 1))
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('limpiezas_mesa');
    }
};
