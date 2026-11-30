<?php

namespace App\Support\Desego\Domain;

/**
 * Ciclo de vida de una preparación (comanda por estación): registrada → aceptada → en_preparacion → lista → servida.
 */
enum EstadoPreparacion: string
{
    case Registrada = 'registrada';
    case Aceptada = 'aceptada';
    case EnPreparacion = 'en_preparacion';
    case Lista = 'lista';
    case Servida = 'servida';
    case Cancelada = 'cancelada';

    /**
     * @return list<self>
     */
    public function siguientesPermitidos(): array
    {
        return match ($this) {
            self::Registrada => [self::Aceptada, self::Cancelada],
            self::Aceptada => [self::EnPreparacion, self::Cancelada],
            self::EnPreparacion => [self::Lista, self::Cancelada],
            self::Lista => [self::Servida],
            self::Servida, self::Cancelada => [],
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
