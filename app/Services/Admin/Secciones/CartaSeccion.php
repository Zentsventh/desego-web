<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Catalogo\CatalogoService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;

/**
 * Sección administrativa `carta` (M03.1 / M03.2): catálogo gastronómico, variantes, precios y disponibilidad.
 */
class CartaSeccion implements SeccionAdmin
{
    public function __construct(private CatalogoService $catalogo) {}

    public function clave(): string
    {
        return 'carta';
    }

    public function titulo(): string
    {
        return 'Carta y productos';
    }

    public function permiso(): Permiso
    {
        return Permiso::CatalogoVer;
    }

    public function orden(): int
    {
        return 50;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        return $this->catalogo->datosAdminCarta($actor);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        return match ($accion) {
            'product.create', 'product.update', 'guardar', 'save' => $this->catalogo->guardarProducto($datos, $actor),
            'product.delete', 'desactivar' => $this->catalogo->desactivarProducto((int) ($datos['id'] ?? 0), $actor),
            'category.create', 'category.update' => $this->catalogo->guardarCategoria($datos, $actor),
            'category.status' => $this->catalogo->cambiarEstadoCategoria(
                (int) ($datos['id'] ?? 0),
                ($datos['status'] ?? 'active') === 'active',
                $actor,
            ),
            'category.delete' => $this->catalogo->cambiarEstadoCategoria((int) ($datos['id'] ?? 0), false, $actor),
            'allergen.create', 'allergen.update' => $this->catalogo->guardarAlergeno($datos, $actor),
            'allergen.delete' => $this->catalogo->eliminarAlergeno((int) ($datos['id'] ?? 0), $actor),
            default => abort(422, "Acción de catálogo no soportada: {$accion}."),
        };
    }
}
