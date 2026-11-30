<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `notificaciones` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cliente_id` BIGINT UNSIGNED NULL,
  `reserva_id` BIGINT UNSIGNED NULL,
  `pedido_id` BIGINT UNSIGNED NULL,
  `canal` VARCHAR(24) NOT NULL,
  `tipo` VARCHAR(60) NOT NULL,
  `estado` VARCHAR(22) NOT NULL,
  `programada_en` DATETIME(6) NULL,
  `destinatario` VARCHAR(254) NULL,
  `referencia_proveedor` VARCHAR(160) NULL,
  `ultimo_error` VARCHAR(300) NULL,
  `enviada_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  KEY `ix_notificaciones_1` (`estado`, `programada_en`)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('notificaciones');
    }
};
