<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `incidencias_despacho` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `despacho_id` BIGINT UNSIGNED NOT NULL,
  `reportada_por` BIGINT UNSIGNED NULL,
  `categoria` VARCHAR(65) NOT NULL,
  `detalle` TEXT NOT NULL,
  `registrada_en` DATETIME(6) NOT NULL,
  `resuelta_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('incidencias_despacho');
    }
};
