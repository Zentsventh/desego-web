<?php

namespace App\Contracts\Desego;

/**
 * Contrato de registro de comandas presenciales (salón/mozo/QR) implementado por el módulo de Pedidos.
 */
interface ComandasContrato
{
    /**
     * Registra un pedido confirmado en una cuenta abierta de salón y genera sus preparaciones por estación.
     *
     * @param  list<array{variante_id?: int, producto_id?: int, cantidad: int, observacion?: ?string, opciones?: list<array{opcion_id: int, cantidad?: int}>}>  $lineas
     * @return array{pedido_id: int, estado: string, total: string, preparaciones: int}
     */
    public function registrarPedidoSalon(
        int $cuentaId,
        ?int $participanteId,
        ?int $creadoPorUsuarioId,
        string $canal,
        string $claveIdempotencia,
        array $lineas,
    ): array;
}
