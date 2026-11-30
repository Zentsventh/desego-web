<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Catalogo\CatalogoService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;

class AlergenosSeccion implements SeccionAdmin
{
    public function __construct(private CatalogoService $catalogo) {}

    public function clave(): string
    {
        return 'alergenos';
    }

    public function titulo(): string
    {
        return 'Alérgenos';
    }

    public function permiso(): Permiso
    {
        return Permiso::CatalogoAdministrar;
    }

    public function orden(): int
    {
        return 60;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        return $this->catalogo->datosAdminAlergenos($actor);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        return match ($accion) {
            'allergen.create', 'allergen.update', 'guardar', 'save' => $this->catalogo->guardarAlergeno($datos, $actor),
            'allergen.delete', 'eliminar' => $this->catalogo->eliminarAlergeno((int) ($datos['id'] ?? 0), $actor),
            default => abort(422, "Acción de alérgenos no soportada: {$accion}."),
        };
    }
}
