<?php

namespace App\Contracts\Desego;

use App\Support\Desego\Actor;
use App\Support\Desego\Domain\MedioPago;

/**
 * Contrato transversal de cobros, anticipos, saldos y reembolsos implementado por el módulo de Caja y Pagos.
 */
interface PagosContrato
{
    public function disponiblePasarela(): bool;

    /**
     * @return array{subtotal: string, descuento: string, despacho: string, total: string, pagado: string, anticipo_aplicado: string, reembolsado: string, saldo_exigible: string}
     */
    public function totalesCuenta(int $cuentaId): array;

    public function saldoExigible(int $cuentaId): string;

    /**
     * @return array{pago_id: int, intento_id: ?int, referencia: ?string, checkout_url: ?string, monto: string, estado: string}
     */
    public function iniciarPagoCuenta(
        int $cuentaId,
        MedioPago $medio,
        string $claveIdempotencia,
        ?int $pedidoId = null,
        ?Actor $actor = null,
        ?string $montoSolicitado = null,
    ): array;

    /**
     * @return array{pago_id: int, monto: string, saldo_restante: string, cuenta_estado: string}
     */
    public function registrarCobroPresencial(
        int $cuentaId,
        MedioPago $medio,
        string $monto,
        string $claveIdempotencia,
        Actor $actor,
        ?int $despachoId = null,
        ?int $recaudadoPorEmpleadoId = null,
    ): array;

    /**
     * @return array{pago_id: int, intento_id: int, referencia: string, checkout_url: string, monto: string, estado: string}
     */
    public function iniciarPagoReserva(int $reservaId, string $claveIdempotencia): array;

    /**
     * Aplica los anticipos aprobados de una reserva a la cuenta de consumo y devuelve el monto aplicado ("0.00").
     */
    public function aplicarAnticipo(int $reservaId, int $cuentaId): string;

    public function revertirAnticipo(int $pagoId, string $motivo, Actor $actor): void;

    /**
     * @return array{reembolso_id: int, estado: string, monto: string}
     */
    public function reembolsar(int $pagoId, string $monto, string $motivo, Actor $actor): array;
}
