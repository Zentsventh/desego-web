<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sesiones_consumo', function (Blueprint $table): void {
            $table->unsignedBigInteger('abierta_por')->nullable()->change();
        });
        Schema::table('ocupaciones_mesa', function (Blueprint $table): void {
            $table->unsignedBigInteger('validada_por')->nullable()->change();
        });
        Schema::table('participantes_sesion', function (Blueprint $table): void {
            $table->string('nombre', 100)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('sesiones_consumo')->whereNull('abierta_por')->exists()
            || DB::table('ocupaciones_mesa')->whereNull('validada_por')->exists()) {
            throw new RuntimeException('Existen ingresos por QR sin personal asignado.');
        }

        Schema::table('sesiones_consumo', function (Blueprint $table): void {
            $table->unsignedBigInteger('abierta_por')->nullable(false)->change();
        });
        Schema::table('ocupaciones_mesa', function (Blueprint $table): void {
            $table->unsignedBigInteger('validada_por')->nullable(false)->change();
        });
        Schema::table('participantes_sesion', function (Blueprint $table): void {
            $table->dropColumn('nombre');
        });
    }
};
