<?php

namespace App\Services\Compartido;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Formato canónico de respuestas JSON y errores para `/api/v1` (especificación §53.4).
 */
class ApiRespuesta
{
    public static function correlationId(?Request $peticion = null): string
    {
        $peticion ??= request();
        $actual = $peticion->attributes->get('correlation_id');
        if (is_string($actual) && $actual !== '') {
            return $actual;
        }
        $cabecera = trim((string) $peticion->header('X-Correlation-ID', ''));
        $id = ($cabecera !== '' && strlen($cabecera) <= 80 && preg_match('/^[A-Za-z0-9._-]+$/', $cabecera) === 1)
            ? $cabecera
            : Str::uuid()->toString();
        $peticion->attributes->set('correlation_id', $id);

        return $id;
    }

    public static function monto(float|int|string $valor): string
    {
        return number_format((float) $valor, 2, '.', '');
    }

    public static function id(int|string|null $valor): ?string
    {
        return $valor === null ? null : (string) $valor;
    }

    public static function fechaIso(DateTimeInterface|string|null $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if ($valor instanceof DateTimeInterface) {
            return CarbonImmutable::instance($valor)->utc()->toIso8601String();
        }

        return CarbonImmutable::parse($valor, 'UTC')->utc()->toIso8601String();
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  array<string, string>  $cabeceras
     */
    public static function ok(array $datos, int $estado = 200, array $cabeceras = []): JsonResponse
    {
        $correlationId = self::correlationId();

        return response()->json($datos, $estado, array_merge([
            'X-Correlation-ID' => $correlationId,
        ], $cabeceras));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $extra
     */
    public static function paginada(array $items, int $pagina, int $porPagina, bool $hayMas, array $extra = []): JsonResponse
    {
        return self::ok([
            'data' => $items,
            'meta' => [
                'page' => $pagina,
                'per_page' => $porPagina,
                'has_more' => $hayMas,
            ],
            ...$extra,
        ], 200, [
            'X-Page' => (string) $pagina,
            'X-Has-More' => $hayMas ? 'true' : 'false',
        ]);
    }

    /**
     * @param  array<string, list<string>>|null  $errores
     */
    public static function error(int $estado, string $codigo, string $mensaje, ?array $errores = null): JsonResponse
    {
        $correlationId = self::correlationId();
        $cuerpo = [
            'status' => $estado,
            'code' => $codigo,
            'message' => $mensaje,
            'correlation_id' => $correlationId,
        ];
        if ($errores !== null && $errores !== []) {
            $cuerpo['errors'] = $errores;
        }

        return response()->json($cuerpo, $estado, ['X-Correlation-ID' => $correlationId]);
    }
}
