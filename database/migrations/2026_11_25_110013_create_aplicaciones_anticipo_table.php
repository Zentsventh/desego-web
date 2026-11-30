<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `aplicaciones_anticipo` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pago_id` BIGINT UNSIGNED NOT NULL,
  `cuenta_id` BIGINT UNSIGNED NOT NULL,
  `monto` DECIMAL(12,2) NOT NULL,
  `aplicado_en` DATETIME(6) NOT NULL,
  `revertido_en` DATETIME(6) NULL,
  `revertido_por` BIGINT UNSIGNED NULL,
  `motivo_reversion` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_aplicaciones_anticipo_1` (`pago_id`),
  CONSTRAINT `ck_aplicaciones_anticipo_1` CHECK (monto > 0),
  CONSTRAINT `ck_aplicaciones_anticipo_2` CHECK ((revertido_en IS NULL AND revertido_por IS NULL AND motivo_reversion IS NULL) OR (revertido_en IS NOT NULL AND revertido_por IS NOT NULL AND motivo_reversion IS NOT NULL AND revertido_en >= aplicado_en))
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('aplicaciones_anticipo');
    }
};
