<?php

namespace App\Http\Middleware;

use App\Services\Compartido\ApiRespuesta;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Asigna y propaga el identificador de correlación `X-Correlation-ID` en cada petición.
 */
class CorrelacionApi
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = ApiRespuesta::correlationId($request);
        $respuesta = $next($request);
        $respuesta->headers->set('X-Correlation-ID', $correlationId);

        return $respuesta;
    }
}
