<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `consentimientos_cliente` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cliente_id` BIGINT UNSIGNED NOT NULL,
  `finalidad` VARCHAR(100) NOT NULL,
  `concedido` TINYINT(1) NOT NULL,
  `registrado_en` DATETIME(6) NOT NULL,
  `revocado_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_consentimientos_cliente_1` CHECK (concedido IN (0, 1))
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('consentimientos_cliente');
    }
};
