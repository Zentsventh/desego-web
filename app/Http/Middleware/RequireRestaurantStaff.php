<?php

namespace App\Http\Middleware;

use App\Services\Compartido\IdentidadService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireRestaurantStaff
{
    public function __construct(private IdentidadService $identidad) {}

    public function handle(Request $request, Closure $next): Response
    {
        $actor = $this->identidad->actor($request);
        if ($actor === null) {
            return redirect()->route('admin.home');
        }

        abort_if(! $actor->esPersonal() || $actor->permisos === [], 403, 'No tienes autorización para acceder al panel del personal.');

        return $next($request);
    }
}
