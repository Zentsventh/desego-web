<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('grupos_opciones_producto', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('variante_id')->constrained('variantes_producto');
            $table->string('nombre', 160);
            $table->boolean('obligatorio')->default(false);
            $table->unsignedInteger('max_selecciones')->default(1);
        });

        Schema::table('variantes_opciones', function (Blueprint $table): void {
            $table->foreignId('grupo_id')->nullable()->constrained('grupos_opciones_producto');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('variantes_opciones', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('grupo_id');
        });
        Schema::dropIfExists('grupos_opciones_producto');
    }
};
