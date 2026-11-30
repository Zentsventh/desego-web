<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Catalogo\CatalogoService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;

class CategoriasSeccion implements SeccionAdmin
{
    public function __construct(private CatalogoService $catalogo) {}

    public function clave(): string
    {
        return 'categorias';
    }

    public function titulo(): string
    {
        return 'Categorías';
    }

    public function permiso(): Permiso
    {
        return Permiso::CatalogoAdministrar;
    }

    public function orden(): int
    {
        return 55;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        return $this->catalogo->datosAdminCategorias($actor);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        return match ($accion) {
            'category.create', 'category.update', 'guardar', 'save' => $this->catalogo->guardarCategoria($datos, $actor),
            'category.status', 'estado' => $this->catalogo->cambiarEstadoCategoria(
                (int) ($datos['id'] ?? 0),
                ($datos['status'] ?? 'active') === 'active',
                $actor,
            ),
            'category.delete' => $this->catalogo->cambiarEstadoCategoria((int) ($datos['id'] ?? 0), false, $actor),
            default => abort(422, "Acción de categorías no soportada: {$accion}."),
        };
    }
}
