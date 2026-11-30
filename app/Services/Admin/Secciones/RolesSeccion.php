<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Identidad\UsuariosAdminService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;

/**
 * Sección administrativa de roles y matriz de permisos RBAC (`clave = roles`).
 */
class RolesSeccion implements SeccionAdmin
{
    public function __construct(private UsuariosAdminService $usuariosAdmin) {}

    public function clave(): string
    {
        return 'roles';
    }

    public function titulo(): string
    {
        return 'Roles y permisos';
    }

    public function permiso(): Permiso
    {
        return Permiso::RolesAdministrar;
    }

    public function orden(): int
    {
        return 85;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        return $this->usuariosAdmin->listarRolesYPermisos($actor);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message?: string}&array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        $accionResuelta = $accion !== '' ? $accion : (string) ($datos['action'] ?? 'actualizar');

        return match ($accionResuelta) {
            'crear', 'create', 'rol.crear' => [
                'id' => $this->usuariosAdmin->crearRol($actor, $datos),
                'message' => 'Rol creado correctamente.',
            ],
            'actualizar', 'update', 'rol.actualizar' => (function () use ($actor, $datos): array {
                $this->usuariosAdmin->actualizarRol($actor, $datos);

                return ['message' => 'Permisos del rol actualizados.'];
            })(),
            default => abort(422, 'Acción no reconocida en la sección de roles.'),
        };
    }
}
