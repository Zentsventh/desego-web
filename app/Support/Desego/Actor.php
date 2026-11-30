<?php

namespace App\Support\Desego;

use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\Rol;

/**
 * Identidad autenticada resuelta en el servidor (usuario, roles, permisos y fichas asociadas).
 */
final readonly class Actor
{
    /**
     * @param  list<string>  $roles  Códigos de rol activos.
     * @param  list<string>  $permisos  Códigos de permiso efectivos.
     */
    public function __construct(
        public int $usuarioId,
        public string $correo,
        public string $nombre,
        public array $roles,
        public array $permisos,
        public ?int $clienteId = null,
        public ?int $empleadoId = null,
    ) {}

    public function puede(Permiso $permiso): bool
    {
        return in_array($permiso->value, $this->permisos, true);
    }

    public function tieneRol(Rol $rol): bool
    {
        return in_array($rol->value, $this->roles, true);
    }

    public function esPersonal(): bool
    {
        return $this->empleadoId !== null;
    }

    public function esAdministrador(): bool
    {
        return $this->tieneRol(Rol::Administrador);
    }

    /**
     * @return array{id: int, correo: string, nombre: string, roles: list<string>, permisos: list<string>, cliente_id: ?int, empleado_id: ?int}
     */
    public function aArreglo(): array
    {
        return [
            'id' => $this->usuarioId,
            'correo' => $this->correo,
            'nombre' => $this->nombre,
            'roles' => $this->roles,
            'permisos' => $this->permisos,
            'cliente_id' => $this->clienteId,
            'empleado_id' => $this->empleadoId,
        ];
    }
}
