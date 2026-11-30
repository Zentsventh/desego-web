<?php

namespace App\Support\Desego\Domain;

/**
 * sesiones_consumo.estado.
 */
enum EstadoSesionConsumo: string
{
    case Abierta = 'abierta';
    case CuentaSolicitada = 'cuenta_solicitada';
    case Pagada = 'pagada';
    case Cerrada = 'cerrada';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
