<?php

namespace App\Support\Desego\Domain;

/**
 * conciliacion_detalles.resultado.
 */
enum ResultadoConciliacion: string
{
    case Conciliado = 'conciliado';
    case Pendiente = 'pendiente';
    case Rechazado = 'rechazado';
    case Duplicado = 'duplicado';
    case Tardio = 'tardio';
    case Diferencia = 'diferencia';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
