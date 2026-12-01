<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Catalogo\CatalogoService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;

class PromocionesSeccion implements SeccionAdmin
{
    public function __construct(private CatalogoService $catalogo) {}

    public function clave(): string
    {
        return 'promociones';
    }

    public function titulo(): string
    {
        return 'Promociones';
    }

    public function permiso(): Permiso
    {
        return Permiso::CatalogoAdministrar;
    }

    public function orden(): int
    {
        return 65;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        return $this->catalogo->datosAdminPromociones($actor);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        return match ($accion) {
            'create', 'update', 'guardar', 'save' => $this->catalogo->guardarPromocion($datos, $actor),
            'toggle' => $this->catalogo->cambiarEstadoPromocion(
                (int) ($datos['id'] ?? 0),
                isset($datos['activa']) ? (bool) $datos['activa'] : (isset($datos['status']) ? $datos['status'] !== 'inactive' : null),
                $actor,
            ),
            'delete', 'desactivar' => $this->catalogo->cambiarEstadoPromocion(
                (int) ($datos['id'] ?? 0),
                false,
                $actor,
            ),
            default => abort(422, "Acción de promociones no soportada: {$accion}."),
        };
    }
}
