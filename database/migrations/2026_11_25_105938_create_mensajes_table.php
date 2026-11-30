<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `mensajes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `conversacion_id` BIGINT UNSIGNED NOT NULL,
  `autor_tipo` VARCHAR(24) NOT NULL,
  `contenido` TEXT NOT NULL,
  `autor_usuario_id` BIGINT UNSIGNED NULL,
  `id_externo` VARCHAR(160) NULL,
  `enviado_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mensajes_1` (`conversacion_id`, `id_externo`),
  KEY `ix_mensajes_1` (`conversacion_id`, `enviado_en`)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('mensajes');
    }
};
