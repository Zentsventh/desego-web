<?php

namespace App\Support\Desego\Domain;

/**
 * comprobantes.tipo.
 */
enum TipoComprobante: string
{
    case Boleta = 'boleta';
    case Factura = 'factura';
    case NotaCredito = 'nota_credito';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
