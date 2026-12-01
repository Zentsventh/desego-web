<?php

namespace App\Services\Compartido;

use App\Support\Desego\Domain\EstadoSolicitudIdempotente;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

/**
 * Idempotencia por intención de negocio (tabla solicitudes_idempotentes).
 *
 * La misma clave con el mismo contenido devuelve el resultado ya registrado; la misma clave con contenido
 * distinto produce un conflicto 409. La acción se ejecuta una sola vez y su resumen JSON queda persistido.
 */
class Idempotencia
{
    /**
     * @param  array<string, mixed>  $solicitud  Contenido semántico de la solicitud (se usa para la huella).
     * @param  Closure(): array<string, mixed>  $accion  Debe devolver el resumen serializable del resultado.
     * @return array<string, mixed>
     */
    public function ejecutar(string $operacion, string $clave, array $solicitud, Closure $accion): array
    {
        $huella = hash('sha256', json_encode($this->ordenar($solicitud), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $ahora = now()->utc();

        return DB::transaction(function () use ($operacion, $clave, $huella, $ahora, $accion): array {
            try {
                $registroId = (int) DB::table('solicitudes_idempotentes')->insertGetId([
                    'operacion' => $operacion,
                    'clave' => $clave,
                    'hash_solicitud' => $huella,
                    'estado' => EstadoSolicitudIdempotente::EnProceso->value,
                    'creada_en' => $ahora,
                ]);
            } catch (QueryException $excepcion) {
                if (! $this->esDuplicado($excepcion)) {
                    throw $excepcion;
                }

                return $this->resultadoExistente($operacion, $clave, $huella);
            }

            $resultado = $accion();
            DB::table('solicitudes_idempotentes')->where('id', $registroId)->update([
                'estado' => EstadoSolicitudIdempotente::Completada->value,
                'respuesta_resumen' => json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'completada_en' => now()->utc(),
            ]);

            return $resultado;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function resultadoExistente(string $operacion, string $clave, string $huella): array
    {
        $existente = DB::table('solicitudes_idempotentes')
            ->where('operacion', $operacion)
            ->where('clave', $clave)
            ->lockForUpdate()
            ->first();
        if ($existente === null || ! hash_equals((string) $existente->hash_solicitud, $huella)) {
            throw new HttpResponseException(ApiRespuesta::error(
                409,
                'idempotencia_conflicto',
                'La clave de idempotencia ya se usó con un contenido distinto.',
            ));
        }
        if ($existente->estado !== EstadoSolicitudIdempotente::Completada->value) {
            throw new HttpResponseException(ApiRespuesta::error(
                409,
                'idempotencia_en_proceso',
                'La operación sigue en proceso. Consulta el estado antes de reintentar.',
            ));
        }

        return (array) json_decode((string) $existente->respuesta_resumen, true);
    }

    private function esDuplicado(QueryException $excepcion): bool
    {
        return (int) ($excepcion->errorInfo[1] ?? 0) === 1062;
    }

    /**
     * @param  array<array-key, mixed>  $valor
     * @return array<array-key, mixed>
     */
    private function ordenar(array $valor): array
    {
        foreach ($valor as $clave => $elemento) {
            if (is_array($elemento)) {
                $valor[$clave] = $this->ordenar($elemento);
            }
        }
        if (! array_is_list($valor)) {
            ksort($valor);
        }

        return $valor;
    }
}
