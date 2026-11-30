<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `conciliacion_detalles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `conciliacion_id` BIGINT UNSIGNED NOT NULL,
  `pago_id` BIGINT UNSIGNED NOT NULL,
  `importe` DECIMAL(12,2) NOT NULL,
  `resultado` VARCHAR(24) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_conciliacion_detalles_1` (`conciliacion_id`, `pago_id`)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('conciliacion_detalles');
    }
};
