<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `eventos_pedido` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pedido_id` BIGINT UNSIGNED NOT NULL,
  `usuario_id` BIGINT UNSIGNED NULL,
  `estado_anterior` VARCHAR(24) NULL,
  `estado_nuevo` VARCHAR(24) NOT NULL,
  `motivo` VARCHAR(255) NULL,
  `ocurrido_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_eventos_pedido_1` (`pedido_id`, `ocurrido_en`)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('eventos_pedido');
    }
};
