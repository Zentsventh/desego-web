<?php

namespace App\Support\Desego\Domain;

/**
 * productos.tipo.
 */
enum TipoProducto: string
{
    case Plato = 'plato';
    case Bebida = 'bebida';
    case Combo = 'combo';
    case Adicional = 'adicional';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
