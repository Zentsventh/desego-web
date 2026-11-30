<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `eventos_preparacion` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `preparacion_id` BIGINT UNSIGNED NOT NULL,
  `usuario_id` BIGINT UNSIGNED NOT NULL,
  `estado_nuevo` VARCHAR(24) NOT NULL,
  `motivo` VARCHAR(240) NULL,
  `registrado_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_eventos_preparacion_1` (`preparacion_id`, `registrado_en`)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('eventos_preparacion');
    }
};
