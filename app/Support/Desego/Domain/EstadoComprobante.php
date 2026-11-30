<?php

namespace App\Support\Desego\Domain;

/**
 * comprobantes.estado.
 */
enum EstadoComprobante: string
{
    case Pendiente = 'pendiente';
    case Emitido = 'emitido';
    case Anulado = 'anulado';
    case Rechazado = 'rechazado';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
