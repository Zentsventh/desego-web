<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE `promociones_variantes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `promocion_id` BIGINT UNSIGNED NOT NULL,
  `variante_id` BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_promociones_variantes_1` (`promocion_id`, `variante_id`)
) ENGINE=InnoDB;
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('promociones_variantes');
    }
};
