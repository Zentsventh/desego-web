<?php

namespace App\Support\Desego\Domain;

/**
 * despachos.estado.
 */
enum EstadoDespacho: string
{
    case Pendiente = 'pendiente';
    case Empaquetado = 'empaquetado';
    case EnRuta = 'en_ruta';
    case Entregado = 'entregado';
    case Fallido = 'fallido';
    case Cancelado = 'cancelado';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
