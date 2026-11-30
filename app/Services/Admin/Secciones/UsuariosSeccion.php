<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Identidad\UsuariosAdminService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;

/**
 * Sección administrativa de cuentas de usuario y asignación de roles (`clave = usuarios`).
 */
class UsuariosSeccion implements SeccionAdmin
{
    public function __construct(private UsuariosAdminService $usuariosAdmin) {}

    public function clave(): string
    {
        return 'usuarios';
    }

    public function titulo(): string
    {
        return 'Usuarios';
    }

    public function permiso(): Permiso
    {
        return Permiso::RolesAdministrar;
    }

    public function orden(): int
    {
        return 80;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        return $this->usuariosAdmin->listarUsuarios($actor);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message?: string}&array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        $accionResuelta = $accion !== '' ? $accion : (string) ($datos['action'] ?? 'actualizar');

        return match ($accionResuelta) {
            'crear', 'create', 'usuario.crear' => [
                'id' => $this->usuariosAdmin->crearUsuario($actor, $datos),
                'message' => 'Usuario creado correctamente.',
            ],
            'actualizar', 'update', 'usuario.actualizar' => (function () use ($actor, $datos): array {
                $this->usuariosAdmin->actualizarUsuario($actor, $datos);

                return ['message' => 'Usuario actualizado correctamente.'];
            })(),
            'estado', 'status' => (function () use ($actor, $datos): array {
                $this->usuariosAdmin->cambiarEstadoUsuario(
                    $actor,
                    (int) ($datos['id'] ?? 0),
                    (string) ($datos['estado'] ?? $datos['status'] ?? EstadoUsuario::Inactivo->value),
                );

                return ['message' => 'Estado del usuario actualizado.'];
            })(),
            'desactivar', 'delete' => (function () use ($actor, $datos): array {
                $this->usuariosAdmin->cambiarEstadoUsuario($actor, (int) ($datos['id'] ?? 0), EstadoUsuario::Inactivo->value);

                return ['message' => 'Cuenta de usuario desactivada.'];
            })(),
            default => abort(422, 'Acción no reconocida en la sección de usuarios.'),
        };
    }
}
