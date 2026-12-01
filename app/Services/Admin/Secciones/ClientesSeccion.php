<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Identidad\CuentaClienteService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;

/**
 * Sección administrativa `clientes` (M02 CRM): expedientes comerciales y solicitudes de privacidad Ley N.º 29733.
 */
class ClientesSeccion implements SeccionAdmin
{
    public function __construct(private CuentaClienteService $clientes) {}

    public function clave(): string
    {
        return 'clientes';
    }

    public function titulo(): string
    {
        return 'Clientes y privacidad';
    }

    public function permiso(): Permiso
    {
        return Permiso::ClienteVer;
    }

    public function orden(): int
    {
        return 70;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        return $this->clientes->listarClientesAdmin($actor);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        return match ($accion) {
            'customer.create', 'customer.update', 'guardar' => $this->clientes->guardarClienteAdmin($datos, $actor),
            'customer.delete', 'desactivar' => $this->clientes->desactivarClienteAdmin(
                (int) ($datos['id'] ?? 0),
                $actor,
            ),
            'address.create' => $this->clientes->guardarDireccionAdmin($datos, $actor),
            'address.delete' => $this->clientes->eliminarDireccionAdmin(
                (int) ($datos['address_id'] ?? $datos['id'] ?? 0),
                $actor,
            ),
            'privacidad.atender', 'resolve_privacy' => $this->clientes->atenderSolicitudPrivacidad(
                (int) ($datos['solicitud_id'] ?? $datos['id'] ?? 0),
                (string) ($datos['estado'] ?? $datos['status'] ?? 'atendida'),
                $actor,
            ),
            default => abort(422, "Acción de CRM no soportada: {$accion}."),
        };
    }
}
