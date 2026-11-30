<?php

namespace App\Support\Desego\Domain;

/**
 * Ciclo de vida de la reserva: retenida → confirmada → atendida/finalizada; expirada o cancelada.
 * Un pago tardío nunca reactiva una reserva expirada.
 */
enum EstadoReserva: string
{
    case Retenida = 'retenida';
    case Confirmada = 'confirmada';
    case Atendida = 'atendida';
    case Finalizada = 'finalizada';
    case Expirada = 'expirada';
    case Cancelada = 'cancelada';

    /**
     * @return list<self>
     */
    public function siguientesPermitidos(): array
    {
        return match ($this) {
            self::Retenida => [self::Confirmada, self::Expirada, self::Cancelada],
            self::Confirmada => [self::Atendida, self::Cancelada, self::Expirada],
            self::Atendida => [self::Finalizada],
            self::Finalizada, self::Expirada, self::Cancelada => [],
        };
    }

    public function puedePasarA(self $destino): bool
    {
        return in_array($destino, $this->siguientesPermitidos(), true);
    }

    /**
     * Estados que mantienen ocupadas las mesas bloqueadas.
     *
     * @return list<self>
     */
    public static function activas(): array
    {
        return [self::Retenida, self::Confirmada, self::Atendida];
    }

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
