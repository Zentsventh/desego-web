<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `sesiones_acceso` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id` BIGINT UNSIGNED NOT NULL,
  `token_hash` VARCHAR(128) NOT NULL,
  `inicia_en` DATETIME(6) NOT NULL,
  `expira_en` DATETIME(6) NOT NULL,
  `revocada_en` DATETIME(6) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sesiones_acceso_1` (`token_hash`),
  CONSTRAINT `ck_sesiones_acceso_1` CHECK (expira_en > inicia_en),
  CONSTRAINT `ck_sesiones_acceso_2` CHECK (revocada_en IS NULL OR revocada_en >= inicia_en)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sesiones_acceso');
    }
};
