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
        Schema::table('promociones', function (Blueprint $table): void {
            $table->string('tipo', 20)->default('coupon');
            $table->string('tipo_descuento', 20)->default('percentage');
            $table->decimal('descuento_valor', 12, 2)->nullable();
            $table->decimal('compra_minima', 12, 2)->default(0);
            $table->decimal('descuento_maximo', 12, 2)->nullable();
            $table->unsignedInteger('limite_usos')->nullable();
            $table->unsignedInteger('limite_cliente')->default(0);
            $table->string('descripcion', 255)->nullable();
        });
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->foreignId('promocion_id')->nullable()->constrained('promociones');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pedidos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('promocion_id');
        });
        Schema::table('promociones', function (Blueprint $table): void {
            $table->dropColumn(['tipo', 'tipo_descuento', 'descuento_valor', 'compra_minima', 'descuento_maximo', 'limite_usos', 'limite_cliente', 'descripcion']);
        });
    }
};
