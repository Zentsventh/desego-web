<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Informes\InformesService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Consulta paginada, filtrable y exportable de eventos de auditoría comercial y operativa (`auditoria_eventos`, M13).
 */
class AuditoriaSeccion implements SeccionAdmin
{
    public function __construct(private InformesService $informes) {}

    public function clave(): string
    {
        return 'auditoria';
    }

    public function titulo(): string
    {
        return 'Auditoría';
    }

    public function permiso(): Permiso
    {
        return Permiso::AuditoriaVer;
    }

    public function orden(): int
    {
        return 210;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        abort_unless($actor->puede($this->permiso()), 403);

        $pagina = max(1, (int) $peticion->query('page', 1));
        $porPagina = min(100, max(5, (int) $peticion->query('per_page', 25)));

        $consultaBase = $this->construirConsultaFiltrada($peticion);
        $total = (clone $consultaBase)->count('ae.id');
        $totalPaginas = max(1, (int) ceil($total / $porPagina));
        $paginaEfectiva = min($pagina, $totalPaginas);

        $filas = (clone $consultaBase)
            ->orderByDesc('ae.registrado_en')
            ->orderByDesc('ae.id')
            ->offset(($paginaEfectiva - 1) * $porPagina)
            ->limit($porPagina)
            ->get([
                'ae.id',
                'ae.usuario_id',
                'ae.accion',
                'ae.entidad',
                'ae.registro_id',
                'ae.datos_resumen',
                'ae.registrado_en',
                'u.correo as actor_correo',
                'e.nombre as empleado_nombre',
                'c.nombre as cliente_nombre',
            ]);

        $eventos = $filas->map(fn (object $fila): array => $this->transformarFila($fila))->values()->all();

        $entidadesDisponibles = DB::table('auditoria_eventos')
            ->distinct()
            ->orderBy('entidad')
            ->pluck('entidad')
            ->values()
            ->all();

        return [
            'summary' => [
                'eventos_filtrados' => $total,
            ],
            'events' => $eventos,
            'eventos' => $eventos,
            'pagination' => [
                'page' => $paginaEfectiva,
                'per_page' => $porPagina,
                'total' => $total,
                'total_pages' => $totalPaginas,
                'has_more' => $paginaEfectiva < $totalPaginas,
            ],
            'filters' => [
                'accion' => (string) $peticion->query('accion', ''),
                'entidad' => (string) $peticion->query('entidad', ''),
                'usuario_id' => $peticion->filled('usuario_id') ? (int) $peticion->query('usuario_id') : null,
                'q' => (string) $peticion->query('q', ''),
                'desde' => (string) $peticion->query('desde', $peticion->query('from', '')),
                'hasta' => (string) $peticion->query('hasta', $peticion->query('to', '')),
                'entidades_disponibles' => $entidadesDisponibles,
            ],
        ];
    }

    /**
     * Genera un CSV UTF-8 con BOM de los eventos de auditoría que cumplen los filtros solicitados.
     */
    public function exportarCsv(Request $peticion, Actor $actor): string
    {
        abort_unless($actor->puede($this->permiso()), 403);

        $filas = $this->construirConsultaFiltrada($peticion)
            ->orderByDesc('ae.registrado_en')
            ->orderByDesc('ae.id')
            ->limit(5000)
            ->get([
                'ae.id',
                'ae.usuario_id',
                'ae.accion',
                'ae.entidad',
                'ae.registro_id',
                'ae.datos_resumen',
                'ae.registrado_en',
                'u.correo as actor_correo',
                'e.nombre as empleado_nombre',
                'c.nombre as cliente_nombre',
            ]);

        $encabezados = ['ID', 'Fecha UTC', 'Actor nombre', 'Actor correo', 'Acción', 'Entidad', 'Registro ID', 'Resumen'];
        $datosCsv = [];

        foreach ($filas as $fila) {
            $item = $this->transformarFila($fila);
            $datosCsv[] = [
                $item['id'],
                $item['registrado_en'],
                $item['actor_nombre'] ?? 'Sistema',
                $item['actor_correo'] ?? '',
                $item['accion'],
                $item['entidad'],
                $item['registro_id'] ?? '',
                $item['resumen_texto'],
            ];
        }

        return $this->informes->serializarCsv($encabezados, $datosCsv);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message?: string}&array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        throw ValidationException::withMessages([
            'action' => 'El registro de auditoría es inmutable y solo admite consulta o exportación.',
        ]);
    }

    private function construirConsultaFiltrada(Request $peticion): Builder
    {
        $consulta = DB::table('auditoria_eventos as ae')
            ->leftJoin('usuarios as u', 'u.id', '=', 'ae.usuario_id')
            ->leftJoin('empleados as e', 'e.usuario_id', '=', 'u.id')
            ->leftJoin('clientes as c', 'c.usuario_id', '=', 'u.id');

        if ($peticion->filled('accion')) {
            $consulta->where('ae.accion', (string) $peticion->query('accion'));
        }
        if ($peticion->filled('entidad')) {
            $consulta->where('ae.entidad', (string) $peticion->query('entidad'));
        }
        if ($peticion->filled('usuario_id')) {
            $consulta->where('ae.usuario_id', (int) $peticion->query('usuario_id'));
        }

        $desde = trim((string) $peticion->query('desde', $peticion->query('from', '')));
        $hasta = trim((string) $peticion->query('hasta', $peticion->query('to', '')));
        if ($desde !== '') {
            try {
                $desdeUtc = CarbonImmutable::createFromFormat('Y-m-d', $desde, 'America/Lima')
                    ->startOfDay()
                    ->setTimezone('UTC')
                    ->format('Y-m-d H:i:s.u');
                $consulta->where('ae.registrado_en', '>=', $desdeUtc);
            } catch (Throwable) {
                throw ValidationException::withMessages(['desde' => 'Formato de fecha inicial no válido.']);
            }
        }
        if ($hasta !== '') {
            try {
                $finExclusivoUtc = CarbonImmutable::createFromFormat('Y-m-d', $hasta, 'America/Lima')
                    ->addDay()
                    ->startOfDay()
                    ->setTimezone('UTC')
                    ->format('Y-m-d H:i:s.u');
                $consulta->where('ae.registrado_en', '<', $finExclusivoUtc);
            } catch (Throwable) {
                throw ValidationException::withMessages(['hasta' => 'Formato de fecha final no válido.']);
            }
        }

        $busqueda = trim((string) $peticion->query('q', ''));
        if ($busqueda !== '') {
            $patron = '%'.$busqueda.'%';
            $consulta->where(static function (Builder $sub) use ($patron): void {
                $sub->where('ae.accion', 'like', $patron)
                    ->orWhere('ae.entidad', 'like', $patron)
                    ->orWhere('u.correo', 'like', $patron)
                    ->orWhere('e.nombre', 'like', $patron)
                    ->orWhere('c.nombre', 'like', $patron);
            });
        }

        return $consulta;
    }

    /**
     * @return array<string, mixed>
     */
    private function transformarFila(object $fila): array
    {
        $nombre = $fila->empleado_nombre ?? $fila->cliente_nombre ?? null;
        $correo = $fila->actor_correo !== null ? (string) $fila->actor_correo : null;
        $actorEtiqueta = $nombre !== null && $correo !== null
            ? "{$nombre} ({$correo})"
            : ($nombre !== null ? (string) $nombre : ($correo ?? 'Sistema'));

        $resumenArr = null;
        $resumenTexto = '';
        if (is_string($fila->datos_resumen) && $fila->datos_resumen !== '') {
            $decodificado = json_decode($fila->datos_resumen, true);
            if (is_array($decodificado)) {
                $resumenArr = $decodificado;
                $resumenTexto = (string) json_encode($decodificado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } else {
                $resumenTexto = $fila->datos_resumen;
            }
        }

        $instanteIso = CarbonImmutable::parse((string) $fila->registrado_en, 'UTC')->toIso8601String();
        $entidadDetalle = (string) $fila->entidad.($fila->registro_id !== null ? ' #'.(int) $fila->registro_id : '');

        return [
            'id' => (int) $fila->id,
            'usuario_id' => $fila->usuario_id !== null ? (int) $fila->usuario_id : null,
            'actor_nombre' => $nombre !== null ? (string) $nombre : null,
            'actor_correo' => $correo,
            'actor_name' => $actorEtiqueta,
            'accion' => (string) $fila->accion,
            'event_code' => (string) $fila->accion,
            'entidad' => (string) $fila->entidad,
            'registro_id' => $fila->registro_id !== null ? (int) $fila->registro_id : null,
            'target_entity' => $entidadDetalle,
            'ip_address' => $entidadDetalle,
            'datos_resumen' => $resumenArr,
            'resumen_texto' => $resumenTexto,
            'registrado_en' => $instanteIso,
            'created_at' => $instanteIso,
        ];
    }
}
