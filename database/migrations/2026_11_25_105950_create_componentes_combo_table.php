<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `componentes_combo` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `combo_variante_id` BIGINT UNSIGNED NOT NULL,
  `componente_variante_id` BIGINT UNSIGNED NOT NULL,
  `cantidad` INT NOT NULL,
  `obligatorio` TINYINT(1) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_componentes_combo_1` (`combo_variante_id`, `componente_variante_id`),
  CONSTRAINT `ck_componentes_combo_1` CHECK (cantidad > 0),
  CONSTRAINT `ck_componentes_combo_2` CHECK (combo_variante_id <> componente_variante_id),
  CONSTRAINT `ck_componentes_combo_3` CHECK (obligatorio IN (0, 1))
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('componentes_combo');
    }
};
