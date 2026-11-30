<?php

namespace App\Contracts\Desego;

use App\Support\Desego\Actor;

/**
 * Contrato de apertura autorizada de sesión de consumo y ocupación de mesa.
 */
interface SalonContrato
{
    /**
     * @return array{sesion_id: int, ocupacion_id: int, cuenta_id: int}
     */
    public function abrirSesionMesa(int $mesaId, Actor $actor, ?int $reservaId = null): array;
}
