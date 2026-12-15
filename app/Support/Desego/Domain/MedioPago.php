<?php

namespace App\Support\Desego\Domain;

/**
 * pagos.medio e intentos_pasarela.medio.
 */
enum MedioPago: string
{
    case TarjetaNiubiz = 'tarjeta_niubiz';
    case Efectivo = 'efectivo';
    case Yape = 'yape';
    case Plin = 'plin';
    case Pos = 'pos';
    case Transferencia = 'transferencia';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
