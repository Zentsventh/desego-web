<?php

namespace App\Support\Desego\Domain;

/**
 * Ciclo de vida del pedido (especificación 49.6): borrador → pendiente_confirmacion → confirmado →
 * en_preparacion → listo → entregado, con ramas de cancelación o rechazo.
 */
enum EstadoPedido: string
{
    case Borrador = 'borrador';
    case PendienteConfirmacion = 'pendiente_confirmacion';
    case Confirmado = 'confirmado';
    case EnPreparacion = 'en_preparacion';
    case Listo = 'listo';
    case Entregado = 'entregado';
    case Cancelado = 'cancelado';
    case Rechazado = 'rechazado';

    /**
     * @return list<self>
     */
    public function siguientesPermitidos(): array
    {
        return match ($this) {
            self::Borrador => [self::PendienteConfirmacion, self::Confirmado, self::Cancelado],
            self::PendienteConfirmacion => [self::Confirmado, self::Rechazado, self::Cancelado],
            self::Confirmado => [self::EnPreparacion, self::Cancelado],
            self::EnPreparacion => [self::Listo, self::Cancelado],
            self::Listo => [self::Entregado],
            self::Entregado, self::Cancelado, self::Rechazado => [],
        };
    }

    public function puedePasarA(self $destino): bool
    {
        return in_array($destino, $this->siguientesPermitidos(), true);
    }

    public function esFinal(): bool
    {
        return $this->siguientesPermitidos() === [];
    }

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
