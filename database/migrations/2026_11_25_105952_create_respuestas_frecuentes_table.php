<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `respuestas_frecuentes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pregunta` VARCHAR(280) NOT NULL,
  `respuesta` TEXT NOT NULL,
  `estado` VARCHAR(20) NOT NULL,
  `actualizada_en` DATETIME(6) NOT NULL,
  `actualizada_por` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_respuestas_frecuentes_1` (`pregunta`)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('respuestas_frecuentes');
    }
};
