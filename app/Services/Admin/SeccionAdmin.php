<?php

namespace App\Services\Admin;

use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;

/**
 * Sección del panel administrativo web. Cada módulo registra las suyas en config/desego_admin.php.
 *
 * - `datos()` alimenta la propiedad `data` de la página Inertia `Restaurant/Admin`.
 * - `ejecutar()` atiende los POST de `/admin/acciones/{clave}`; debe autorizar por acción, validar y auditar.
 */
interface SeccionAdmin
{
    /** Identificador de la sección en la URL (`/admin/seccion/{clave}`). */
    public function clave(): string;

    public function titulo(): string;

    /** Permiso mínimo para ver la sección en el menú y abrirla. */
    public function permiso(): Permiso;

    /** Posición en el menú lateral (menor = primero). */
    public function orden(): int;

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array;

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message?: string}&array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array;
}
