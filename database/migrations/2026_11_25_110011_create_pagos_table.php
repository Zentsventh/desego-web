<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `pagos` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cuenta_id` BIGINT UNSIGNED NULL,
  `reserva_id` BIGINT UNSIGNED NULL,
  `pedido_id` BIGINT UNSIGNED NULL,
  `medio` VARCHAR(30) NOT NULL,
  `monto` DECIMAL(12,2) NOT NULL,
  `moneda` VARCHAR(3) NOT NULL,
  `estado` VARCHAR(22) NOT NULL,
  `clave_idempotencia` VARCHAR(130) NOT NULL,
  `verificado_en` DATETIME(6) NULL,
  `registrado_por` BIGINT UNSIGNED NULL,
  `despacho_id` BIGINT UNSIGNED NULL,
  `recaudado_por` BIGINT UNSIGNED NULL,
  `creado_en` DATETIME(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pagos_1` (`clave_idempotencia`),
  KEY `ix_pagos_1` (`cuenta_id`, `estado`),
  KEY `ix_pagos_2` (`pedido_id`, `estado`),
  KEY `ix_pagos_3` (`reserva_id`, `estado`),
  CONSTRAINT `ck_pagos_1` CHECK (monto > 0),
  CONSTRAINT `ck_pagos_2` CHECK (moneda = 'PEN'),
  CONSTRAINT `ck_pagos_3` CHECK ((cuenta_id IS NOT NULL) <> (reserva_id IS NOT NULL)),
  CONSTRAINT `ck_pagos_4` CHECK (pedido_id IS NULL OR cuenta_id IS NOT NULL)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos');
    }
};
