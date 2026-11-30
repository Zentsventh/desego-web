<?php

namespace App\Support\Desego\Domain;

/**
 * precios_variante.canal y disponibilidades_variante.canal.
 */
enum CanalComercial: string
{
    case Presencial = 'presencial';
    case Web = 'web';
    case App = 'app';
    case Whatsapp = 'whatsapp';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
