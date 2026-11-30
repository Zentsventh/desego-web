<?php

namespace App\Services\Admin;

use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;

/**
 * Catálogo de secciones del panel, resuelto desde config('desego_admin.secciones').
 */
class RegistroSecciones
{
    /**
     * @return array<string, SeccionAdmin> Indexadas por clave y ordenadas para el menú.
     */
    public function todas(): array
    {
        $secciones = [];
        foreach ((array) config('desego_admin.secciones', []) as $clase) {
            /** @var SeccionAdmin $seccion */
            $seccion = app($clase);
            $secciones[$seccion->clave()] = $seccion;
        }
        uasort($secciones, static fn (SeccionAdmin $a, SeccionAdmin $b): int => $a->orden() <=> $b->orden());

        return $secciones;
    }

    public function buscar(string $clave): ?SeccionAdmin
    {
        return $this->todas()[$clave] ?? null;
    }

    public function autorizado(SeccionAdmin $seccion, Actor $actor): bool
    {
        if ($actor->puede($seccion->permiso())) {
            return true;
        }

        if (method_exists($seccion, 'permisosAdicionales')) {
            /** @var list<Permiso> $extras */
            $extras = $seccion->permisosAdicionales();
            foreach ($extras as $permiso) {
                if ($actor->puede($permiso)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function primeraPermitida(Actor $actor): ?SeccionAdmin
    {
        foreach ($this->todas() as $seccion) {
            if ($this->autorizado($seccion, $actor)) {
                return $seccion;
            }
        }

        return null;
    }

    /**
     * @return list<array{key: string, title: string}>
     */
    public function menu(Actor $actor): array
    {
        $menu = [];
        foreach ($this->todas() as $clave => $seccion) {
            if ($this->autorizado($seccion, $actor)) {
                $menu[] = ['key' => $clave, 'title' => $seccion->titulo()];
            }
        }

        return $menu;
    }
}
