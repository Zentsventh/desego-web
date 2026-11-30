<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `ocupaciones_mesa` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sesion_id` BIGINT UNSIGNED NOT NULL,
  `mesa_id` BIGINT UNSIGNED NOT NULL,
  `validada_por` BIGINT UNSIGNED NOT NULL,
  `inicio_en` DATETIME(6) NOT NULL,
  `fin_en` DATETIME(6) NULL,
  `mesa_id_activa` BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN `fin_en` IS NULL THEN `mesa_id` ELSE NULL END) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ocupaciones_mesa_1` (`mesa_id_activa`),
  CONSTRAINT `ck_ocupaciones_mesa_1` CHECK (fin_en IS NULL OR fin_en > inicio_en)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ocupaciones_mesa');
    }
};
