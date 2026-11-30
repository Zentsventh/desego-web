<?php

namespace App\Support\Desego\Domain;

/**
 * Ciclo de vida del pago: creado → pendiente → aprobado/rechazado; luego anulado o reembolsado.
 */
enum EstadoPago: string
{
    case Creado = 'creado';
    case Pendiente = 'pendiente';
    case Aprobado = 'aprobado';
    case Rechazado = 'rechazado';
    case Anulado = 'anulado';
    case Reembolsado = 'reembolsado';

    /**
     * @return list<self>
     */
    public function siguientesPermitidos(): array
    {
        return match ($this) {
            self::Creado => [self::Pendiente, self::Aprobado, self::Rechazado, self::Anulado],
            self::Pendiente => [self::Aprobado, self::Rechazado, self::Anulado],
            self::Aprobado => [self::Reembolsado, self::Anulado],
            self::Rechazado, self::Anulado, self::Reembolsado => [],
        };
    }

    public function puedePasarA(self $destino): bool
    {
        return in_array($destino, $this->siguientesPermitidos(), true);
    }

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
