<?php

namespace App\Services\Personal;

use App\Services\Compartido\Auditoria;
use App\Services\Compartido\IdentidadService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoAsignacionTurno;
use App\Support\Desego\Domain\EstadoSolicitudAusencia;
use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\Rol;
use App\Support\Desego\Domain\TipoAusencia;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Gestión integral del personal operativo (M11): empleados, turnos, asignaciones, asistencias y ausencias.
 *
 * Aplica aislamiento estricto (RF-78–81): toda consulta exige `Permiso::PersonalConsultar` y toda mutación
 * exige `Permiso::PersonalAdministrar`, registrando trazabilidad en `auditoria_eventos`.
 */
class PersonalService
{
    public function __construct(
        private Auditoria $auditoria,
        private IdentidadService $identidad,
    ) {}

    /**
     * Construye el resumen operativo y los listados del módulo de personal para el panel administrativo.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function resumenPanel(Actor $actor, array $filtros = []): array
    {
        $this->exigirConsulta($actor);

        $empleados = $this->listarEmpleados($actor);
        $turnos = $this->listarTurnos($actor);
        $asignaciones = $this->listarAsignaciones($actor, $filtros);
        $asistencias = $this->listarAsistencias($actor, $filtros);
        $ausencias = $this->listarAusencias($actor, $filtros);

        $rolesPersonal = DB::table('roles')
            ->where('activo', 1)
            ->where('codigo', '<>', Rol::Cliente->value)
            ->orderBy('id')
            ->get(['id', 'codigo', 'descripcion'])
            ->map(static fn (object $rol): array => [
                'id' => (int) $rol->id,
                'code' => (string) $rol->codigo,
                'codigo' => (string) $rol->codigo,
                'name' => (string) ($rol->descripcion ?: $rol->codigo),
                'descripcion' => (string) ($rol->descripcion ?: $rol->codigo),
            ])
            ->values()
            ->all();

        $usuariosVinculados = DB::table('empleados')
            ->whereNotNull('usuario_id')
            ->pluck('id', 'usuario_id')
            ->all();

        $usuariosDisponibles = DB::table('usuarios')
            ->where('estado', EstadoUsuario::Activo->value)
            ->orderBy('correo')
            ->get(['id', 'correo'])
            ->map(static fn (object $usuario): array => [
                'id' => (int) $usuario->id,
                'correo' => (string) $usuario->correo,
                'email' => (string) $usuario->correo,
                'empleado_id' => isset($usuariosVinculados[$usuario->id]) ? (int) $usuariosVinculados[$usuario->id] : null,
            ])
            ->values()
            ->all();

        $empleadosActivos = count(array_filter(
            $empleados,
            static fn (array $fila): bool => $fila['estado'] === EstadoUsuario::Activo->value,
        ));
        $turnosActivos = count(array_filter(
            $turnos,
            static fn (array $fila): bool => $fila['activo'] === true,
        ));
        $asignacionesProgramadas = count(array_filter(
            $asignaciones,
            static fn (array $fila): bool => $fila['estado'] === EstadoAsignacionTurno::Programada->value,
        ));
        $asistenciasAbiertas = count(array_filter(
            $asistencias,
            static fn (array $fila): bool => $fila['entrada_en'] !== null && $fila['salida_en'] === null,
        ));
        $ausenciasPendientes = count(array_filter(
            $ausencias,
            static fn (array $fila): bool => $fila['estado'] === EstadoSolicitudAusencia::Pendiente->value,
        ));

        return [
            'summary' => [
                'empleados_activos' => $empleadosActivos,
                'turnos_activos' => $turnosActivos,
                'asignaciones_programadas' => $asignacionesProgramadas,
                'asistencias_abiertas' => $asistenciasAbiertas,
                'ausencias_pendientes' => $ausenciasPendientes,
            ],
            'employees' => $empleados,
            'shifts' => $turnos,
            'assignments' => $asignaciones,
            'attendances' => $asistencias,
            'absences' => $ausencias,
            'roles' => $rolesPersonal,
            'users' => $usuariosDisponibles,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listarEmpleados(Actor $actor): array
    {
        $this->exigirConsulta($actor);

        $filas = DB::table('empleados as e')
            ->leftJoin('usuarios as u', 'u.id', '=', 'e.usuario_id')
            ->orderBy('e.nombre')
            ->orderBy('e.id')
            ->get([
                'e.id',
                'e.usuario_id',
                'e.nombre',
                'e.cargo',
                'e.fecha_ingreso',
                'e.estado',
                'u.correo as usuario_correo',
                'u.estado as usuario_estado',
            ]);

        $usuarioIds = $filas->pluck('usuario_id')->filter()->map(static fn (mixed $id): int => (int) $id)->values()->all();
        $rolesPorUsuario = [];
        if ($usuarioIds !== []) {
            $asignacionesRol = DB::table('usuarios_roles as ur')
                ->join('roles as r', 'r.id', '=', 'ur.rol_id')
                ->whereIn('ur.usuario_id', $usuarioIds)
                ->where('r.activo', 1)
                ->orderBy('r.id')
                ->get(['ur.usuario_id', 'r.id as rol_id', 'r.codigo', 'r.descripcion']);

            foreach ($asignacionesRol as $rolFila) {
                $uid = (int) $rolFila->usuario_id;
                $rolesPorUsuario[$uid][] = [
                    'id' => (int) $rolFila->rol_id,
                    'codigo' => (string) $rolFila->codigo,
                    'descripcion' => (string) ($rolFila->descripcion ?: $rolFila->codigo),
                ];
            }
        }

        $resultado = [];
        foreach ($filas as $fila) {
            $empleadoId = (int) $fila->id;
            $usuarioId = $fila->usuario_id !== null ? (int) $fila->usuario_id : null;
            $rolesUsuario = $usuarioId !== null ? ($rolesPorUsuario[$usuarioId] ?? []) : [];
            $rolPrincipal = $rolesUsuario[0] ?? null;

            $resultado[] = [
                'id' => $empleadoId,
                'employee_code' => 'EMP-'.str_pad((string) $empleadoId, 4, '0', STR_PAD_LEFT),
                'usuario_id' => $usuarioId,
                'user_id' => $usuarioId,
                'nombre' => (string) $fila->nombre,
                'full_name' => (string) $fila->nombre,
                'cargo' => (string) $fila->cargo,
                'job_title' => (string) $fila->cargo,
                'fecha_ingreso' => (string) $fila->fecha_ingreso,
                'hire_date' => (string) $fila->fecha_ingreso,
                'estado' => (string) $fila->estado,
                'status' => (string) $fila->estado,
                'correo' => $fila->usuario_correo !== null ? (string) $fila->usuario_correo : null,
                'email' => $fila->usuario_correo !== null ? (string) $fila->usuario_correo : '',
                'phone' => null,
                'branch_name' => $rolPrincipal !== null ? $rolPrincipal['codigo'] : 'Sin rol vinculado',
                'rol_id' => $rolPrincipal !== null ? $rolPrincipal['id'] : null,
                'role_id' => $rolPrincipal !== null ? $rolPrincipal['id'] : null,
                'rol_codigo' => $rolPrincipal !== null ? $rolPrincipal['codigo'] : null,
                'role_code' => $rolPrincipal !== null ? $rolPrincipal['codigo'] : null,
                'roles' => array_map(static fn (array $r): string => $r['codigo'], $rolesUsuario),
            ];
        }

        return $resultado;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listarTurnos(Actor $actor): array
    {
        $this->exigirConsulta($actor);

        return DB::table('turnos')
            ->orderBy('hora_inicio')
            ->orderBy('id')
            ->get(['id', 'nombre', 'hora_inicio', 'hora_fin', 'activo'])
            ->map(static fn (object $turno): array => [
                'id' => (int) $turno->id,
                'nombre' => (string) $turno->nombre,
                'hora_inicio' => substr((string) $turno->hora_inicio, 0, 5),
                'hora_fin' => substr((string) $turno->hora_fin, 0, 5),
                'activo' => (int) $turno->activo === 1,
                'status' => (int) $turno->activo === 1 ? EstadoUsuario::Activo->value : EstadoUsuario::Inactivo->value,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    public function listarAsignaciones(Actor $actor, array $filtros = []): array
    {
        $this->exigirConsulta($actor);

        $consulta = DB::table('asignaciones_turno as at')
            ->join('empleados as e', 'e.id', '=', 'at.empleado_id')
            ->join('turnos as t', 't.id', '=', 'at.turno_id')
            ->leftJoin('asistencias as a', 'a.asignacion_id', '=', 'at.id')
            ->orderByDesc('at.fecha')
            ->orderBy('t.hora_inicio')
            ->orderByDesc('at.id');

        if (! empty($filtros['empleado_id'])) {
            $consulta->where('at.empleado_id', (int) $filtros['empleado_id']);
        }
        if (! empty($filtros['desde'])) {
            $consulta->where('at.fecha', '>=', (string) $filtros['desde']);
        }
        if (! empty($filtros['hasta'])) {
            $consulta->where('at.fecha', '<=', (string) $filtros['hasta']);
        }

        return $consulta
            ->limit(200)
            ->get([
                'at.id',
                'at.empleado_id',
                'e.nombre as empleado_nombre',
                'at.turno_id',
                't.nombre as turno_nombre',
                't.hora_inicio',
                't.hora_fin',
                'at.fecha',
                'at.estado',
                'a.id as asistencia_id',
                'a.entrada_en',
                'a.salida_en',
                'a.observacion',
            ])
            ->map(fn (object $fila): array => [
                'id' => (int) $fila->id,
                'empleado_id' => (int) $fila->empleado_id,
                'empleado_nombre' => (string) $fila->empleado_nombre,
                'turno_id' => (int) $fila->turno_id,
                'turno_nombre' => (string) $fila->turno_nombre,
                'horario' => substr((string) $fila->hora_inicio, 0, 5).' - '.substr((string) $fila->hora_fin, 0, 5),
                'fecha' => (string) $fila->fecha,
                'estado' => (string) $fila->estado,
                'status' => (string) $fila->estado,
                'asistencia_id' => $fila->asistencia_id !== null ? (int) $fila->asistencia_id : null,
                'entrada_en' => $this->formatearUtcIso($fila->entrada_en),
                'salida_en' => $this->formatearUtcIso($fila->salida_en),
                'observacion' => $fila->observacion !== null ? (string) $fila->observacion : null,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    public function listarAsistencias(Actor $actor, array $filtros = []): array
    {
        $this->exigirConsulta($actor);

        $consulta = DB::table('asistencias as a')
            ->join('asignaciones_turno as at', 'at.id', '=', 'a.asignacion_id')
            ->join('empleados as e', 'e.id', '=', 'at.empleado_id')
            ->join('turnos as t', 't.id', '=', 'at.turno_id')
            ->leftJoin('usuarios as u', 'u.id', '=', 'a.registrada_por')
            ->orderByDesc('at.fecha')
            ->orderByDesc('a.id');

        if (! empty($filtros['empleado_id'])) {
            $consulta->where('at.empleado_id', (int) $filtros['empleado_id']);
        }

        return $consulta
            ->limit(200)
            ->get([
                'a.id',
                'a.asignacion_id',
                'at.empleado_id',
                'e.nombre as empleado_nombre',
                't.nombre as turno_nombre',
                'at.fecha',
                'a.entrada_en',
                'a.salida_en',
                'a.observacion',
                'a.registrada_por',
                'u.correo as registrada_por_correo',
            ])
            ->map(fn (object $fila): array => [
                'id' => (int) $fila->id,
                'asignacion_id' => (int) $fila->asignacion_id,
                'empleado_id' => (int) $fila->empleado_id,
                'empleado_nombre' => (string) $fila->empleado_nombre,
                'turno_nombre' => (string) $fila->turno_nombre,
                'fecha' => (string) $fila->fecha,
                'entrada_en' => $this->formatearUtcIso($fila->entrada_en),
                'salida_en' => $this->formatearUtcIso($fila->salida_en),
                'observacion' => $fila->observacion !== null ? (string) $fila->observacion : null,
                'registrada_por' => $fila->registrada_por !== null ? (int) $fila->registrada_por : null,
                'registrada_por_correo' => $fila->registrada_por_correo !== null ? (string) $fila->registrada_por_correo : null,
                'status' => $fila->salida_en !== null ? EstadoAsignacionTurno::Cumplida->value : EstadoAsignacionTurno::Programada->value,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    public function listarAusencias(Actor $actor, array $filtros = []): array
    {
        $this->exigirConsulta($actor);

        $consulta = DB::table('solicitudes_ausencia as sa')
            ->join('empleados as e', 'e.id', '=', 'sa.empleado_id')
            ->leftJoin('usuarios as u', 'u.id', '=', 'sa.aprobada_por')
            ->orderByDesc('sa.fecha_inicio')
            ->orderByDesc('sa.id');

        if (! empty($filtros['empleado_id'])) {
            $consulta->where('sa.empleado_id', (int) $filtros['empleado_id']);
        }
        if (! empty($filtros['estado_ausencia'])) {
            $consulta->where('sa.estado', (string) $filtros['estado_ausencia']);
        }

        return $consulta
            ->limit(200)
            ->get([
                'sa.id',
                'sa.empleado_id',
                'e.nombre as empleado_nombre',
                'sa.tipo',
                'sa.fecha_inicio',
                'sa.fecha_fin',
                'sa.estado',
                'sa.aprobada_por',
                'u.correo as aprobada_por_correo',
            ])
            ->map(static fn (object $fila): array => [
                'id' => (int) $fila->id,
                'empleado_id' => (int) $fila->empleado_id,
                'empleado_nombre' => (string) $fila->empleado_nombre,
                'tipo' => (string) $fila->tipo,
                'fecha_inicio' => (string) $fila->fecha_inicio,
                'fecha_fin' => (string) $fila->fecha_fin,
                'estado' => (string) $fila->estado,
                'status' => (string) $fila->estado,
                'aprobada_por' => $fila->aprobada_por !== null ? (int) $fila->aprobada_por : null,
                'aprobada_por_correo' => $fila->aprobada_por_correo !== null ? (string) $fila->aprobada_por_correo : null,
            ])
            ->values()
            ->all();
    }

    /**
     * Crea o actualiza la ficha de un empleado y vincula o registra su cuenta de usuario y rol cuando corresponda.
     *
     * @param  array<string, mixed>  $datos
     * @return array{id: int, usuario_id: ?int, message: string}
     */
    public function guardarEmpleado(Actor $actor, array $datos): array
    {
        $this->exigirAdministracion($actor);

        $estadoEntrada = (string) ($datos['estado'] ?? $datos['status'] ?? EstadoUsuario::Activo->value);
        $estadoNormalizado = match ($estadoEntrada) {
            'active' => EstadoUsuario::Activo->value,
            'inactive' => EstadoUsuario::Inactivo->value,
            'blocked' => EstadoUsuario::Bloqueado->value,
            default => $estadoEntrada,
        };

        $carga = [
            'id' => isset($datos['id']) && (int) $datos['id'] > 0 ? (int) $datos['id'] : null,
            'nombre' => trim((string) ($datos['nombre'] ?? $datos['full_name'] ?? '')),
            'cargo' => trim((string) ($datos['cargo'] ?? $datos['job_title'] ?? '')),
            'fecha_ingreso' => trim((string) ($datos['fecha_ingreso'] ?? $datos['hire_date'] ?? '')),
            'estado' => $estadoNormalizado,
            'usuario_id' => isset($datos['usuario_id']) && (int) $datos['usuario_id'] > 0
                ? (int) $datos['usuario_id']
                : (isset($datos['user_id']) && (int) $datos['user_id'] > 0 ? (int) $datos['user_id'] : null),
            'correo' => isset($datos['correo']) || isset($datos['email'])
                ? strtolower(trim((string) ($datos['correo'] ?? $datos['email'] ?? '')))
                : '',
            'clave' => (string) ($datos['clave'] ?? $datos['password'] ?? ''),
            'rol_codigo' => isset($datos['rol_codigo']) || isset($datos['role_code'])
                ? trim((string) ($datos['rol_codigo'] ?? $datos['role_code'] ?? ''))
                : '',
            'rol_id' => isset($datos['rol_id']) && (int) $datos['rol_id'] > 0
                ? (int) $datos['rol_id']
                : (isset($datos['role_id']) && (int) $datos['role_id'] > 0 ? (int) $datos['role_id'] : null),
        ];

        $validado = Validator::make($carga, [
            'id' => ['nullable', 'integer', 'min:1'],
            'nombre' => ['required', 'string', 'min:2', 'max:160'],
            'cargo' => ['required', 'string', 'min:2', 'max:100'],
            'fecha_ingreso' => ['required', 'date_format:Y-m-d'],
            'estado' => ['required', 'string', Rule::in(EstadoUsuario::valores())],
            'usuario_id' => ['nullable', 'integer', 'exists:usuarios,id'],
            'correo' => ['nullable', 'email', 'max:254'],
            'clave' => ['nullable', 'string', 'min:8', 'max:128'],
            'rol_codigo' => ['nullable', 'string', Rule::in(Rol::valores())],
            'rol_id' => ['nullable', 'integer', 'exists:roles,id'],
        ])->validate();

        $empleadoExistente = null;
        if ($validado['id'] !== null) {
            $empleadoExistente = DB::table('empleados')->where('id', $validado['id'])->first();
            if ($empleadoExistente === null) {
                throw ValidationException::withMessages(['id' => 'El colaborador indicado no existe.']);
            }
        }

        $rolSolicitado = $this->resolverRolPersonal($validado['rol_codigo'] ?? '', $validado['rol_id'] ?? null, $actor);

        return DB::transaction(function () use ($actor, $validado, $empleadoExistente, $rolSolicitado): array {
            $ahora = now()->utc();
            $usuarioId = $validado['usuario_id'] ?? ($empleadoExistente?->usuario_id !== null ? (int) $empleadoExistente->usuario_id : null);

            if ($usuarioId !== null) {
                $this->protegerCuentaAdministradorObjetivo($usuarioId, $actor);
            }

            if ($validado['correo'] !== '') {
                $usuarioPorCorreo = DB::table('usuarios')->where('correo', $validado['correo'])->first(['id']);
                if ($usuarioId === null && $usuarioPorCorreo !== null) {
                    throw ValidationException::withMessages([
                        'correo' => 'El correo indicado ya pertenece a otra cuenta de usuario.',
                    ]);
                } elseif ($usuarioId !== null && $usuarioPorCorreo !== null && (int) $usuarioPorCorreo->id !== $usuarioId) {
                    throw ValidationException::withMessages([
                        'correo' => 'El correo indicado ya pertenece a otra cuenta de usuario.',
                    ]);
                } elseif ($usuarioId === null && $usuarioPorCorreo === null) {
                    if (($validado['clave'] ?? '') === '') {
                        throw ValidationException::withMessages([
                            'clave' => 'Debes indicar una contraseña inicial para crear la cuenta de acceso.',
                        ]);
                    }
                    $usuarioId = (int) DB::table('usuarios')->insertGetId([
                        'correo' => $validado['correo'],
                        'clave_hash' => Hash::make((string) $validado['clave']),
                        'estado' => $validado['estado'],
                        'creado_en' => $ahora,
                    ]);
                } elseif ($usuarioId !== null && $usuarioPorCorreo === null) {
                    DB::table('usuarios')->where('id', $usuarioId)->update([
                        'correo' => $validado['correo'],
                    ]);
                }
            }

            if ($usuarioId !== null) {
                $this->protegerCuentaAdministradorObjetivo($usuarioId, $actor);
                if ($validado['estado'] !== EstadoUsuario::Activo->value) {
                    $this->protegerUltimoAdministrador($usuarioId);
                }

                $conflicto = DB::table('empleados')
                    ->where('usuario_id', $usuarioId)
                    ->when($empleadoExistente !== null, static fn ($q) => $q->where('id', '<>', $empleadoExistente->id))
                    ->exists();
                if ($conflicto) {
                    throw ValidationException::withMessages([
                        'usuario_id' => 'La cuenta de usuario seleccionada ya está vinculada a otro colaborador.',
                    ]);
                }

                $cambioClave = ($validado['clave'] ?? '') !== '' && $empleadoExistente !== null;
                if ($cambioClave) {
                    DB::table('usuarios')->where('id', $usuarioId)->update([
                        'clave_hash' => Hash::make((string) $validado['clave']),
                    ]);
                }

                if ($rolSolicitado !== null) {
                    if (! $actor->esAdministrador() && ! $actor->puede(Permiso::RolesAdministrar)) {
                        abort(403, 'No tienes permiso para cambiar roles de acceso.');
                    }
                    DB::table('usuarios_roles')
                        ->where('usuario_id', $usuarioId)
                        ->whereIn('rol_id', function ($sub): void {
                            $sub->select('id')->from('roles')->where('codigo', '<>', Rol::Cliente->value);
                        })
                        ->delete();

                    DB::table('usuarios_roles')->updateOrInsert(
                        ['usuario_id' => $usuarioId, 'rol_id' => $rolSolicitado['id']],
                        ['asignado_en' => $ahora],
                    );
                }

                if ($validado['estado'] !== EstadoUsuario::Activo->value) {
                    DB::table('usuarios')->where('id', $usuarioId)->update(['estado' => $validado['estado']]);
                    $this->identidad->revocarSesionesUsuario($usuarioId);
                } elseif ($cambioClave) {
                    $this->identidad->revocarSesionesUsuario($usuarioId);
                }
            }

            $atributosEmpleado = [
                'usuario_id' => $usuarioId,
                'nombre' => $validado['nombre'],
                'cargo' => $validado['cargo'],
                'fecha_ingreso' => $validado['fecha_ingreso'],
                'estado' => $validado['estado'],
            ];

            if ($empleadoExistente !== null) {
                $empleadoId = (int) $empleadoExistente->id;
                DB::table('empleados')->where('id', $empleadoId)->update($atributosEmpleado);
                $accionAuditoria = 'empleado.actualizado';
                $mensaje = 'Ficha del colaborador actualizada correctamente.';
            } else {
                $empleadoId = (int) DB::table('empleados')->insertGetId($atributosEmpleado);
                $accionAuditoria = 'empleado.creado';
                $mensaje = 'Colaborador registrado correctamente.';
            }

            $this->auditoria->registrar($actor->usuarioId, $accionAuditoria, 'empleados', $empleadoId, [
                'nombre' => $validado['nombre'],
                'cargo' => $validado['cargo'],
                'estado' => $validado['estado'],
                'usuario_id' => $usuarioId,
                'rol' => $rolSolicitado['codigo'] ?? null,
            ]);

            return [
                'id' => $empleadoId,
                'usuario_id' => $usuarioId,
                'message' => $mensaje,
            ];
        });
    }

    /**
     * @return array{id: int, estado: string, message: string}
     */
    public function cambiarEstadoEmpleado(Actor $actor, int $empleadoId, EstadoUsuario $estado): array
    {
        $this->exigirAdministracion($actor);

        $empleado = DB::table('empleados')->where('id', $empleadoId)->first(['id', 'usuario_id', 'estado']);
        if ($empleado === null) {
            throw ValidationException::withMessages(['id' => 'El colaborador indicado no existe.']);
        }

        if ($empleado->usuario_id !== null) {
            $this->protegerCuentaAdministradorObjetivo((int) $empleado->usuario_id, $actor);
            if ($estado !== EstadoUsuario::Activo) {
                $this->protegerUltimoAdministrador((int) $empleado->usuario_id);
            }
        }

        DB::transaction(function () use ($actor, $empleado, $empleadoId, $estado): void {
            DB::table('empleados')->where('id', $empleadoId)->update(['estado' => $estado->value]);

            if ($empleado->usuario_id !== null) {
                $usuarioId = (int) $empleado->usuario_id;
                DB::table('usuarios')->where('id', $usuarioId)->update(['estado' => $estado->value]);
                if ($estado !== EstadoUsuario::Activo) {
                    $this->identidad->revocarSesionesUsuario($usuarioId);
                }
            }

            $this->auditoria->registrar($actor->usuarioId, 'empleado.estado_actualizado', 'empleados', $empleadoId, [
                'estado_anterior' => (string) $empleado->estado,
                'estado_nuevo' => $estado->value,
            ]);
        });

        return [
            'id' => $empleadoId,
            'estado' => $estado->value,
            'message' => 'Estado laboral actualizado.',
        ];
    }

    /**
     * Crea o edita un turno operativo en `turnos`.
     *
     * @param  array<string, mixed>  $datos
     * @return array{id: int, message: string}
     */
    public function guardarTurno(Actor $actor, array $datos): array
    {
        $this->exigirAdministracion($actor);

        $horaInicio = $this->normalizarHora((string) ($datos['hora_inicio'] ?? ''));
        $horaFin = $this->normalizarHora((string) ($datos['hora_fin'] ?? ''));
        $carga = [
            'id' => isset($datos['id']) && (int) $datos['id'] > 0 ? (int) $datos['id'] : null,
            'nombre' => trim((string) ($datos['nombre'] ?? '')),
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'activo' => array_key_exists('activo', $datos) ? (bool) $datos['activo'] : true,
        ];

        $validado = Validator::make($carga, [
            'id' => ['nullable', 'integer', 'min:1'],
            'nombre' => ['required', 'string', 'min:2', 'max:80'],
            'hora_inicio' => ['required', 'date_format:H:i:s'],
            'hora_fin' => ['required', 'date_format:H:i:s'],
            'activo' => ['required', 'boolean'],
        ])->validate();

        if ($validado['hora_fin'] <= $validado['hora_inicio']) {
            throw ValidationException::withMessages([
                'hora_fin' => 'La hora de fin del turno debe ser posterior a la hora de inicio.',
            ]);
        }

        return DB::transaction(function () use ($actor, $validado): array {
            $atributos = [
                'nombre' => $validado['nombre'],
                'hora_inicio' => $validado['hora_inicio'],
                'hora_fin' => $validado['hora_fin'],
                'activo' => $validado['activo'] ? 1 : 0,
            ];

            if ($validado['id'] !== null) {
                $existe = DB::table('turnos')->where('id', $validado['id'])->exists();
                if (! $existe) {
                    throw ValidationException::withMessages(['id' => 'El turno seleccionado no existe.']);
                }
                $turnoId = (int) $validado['id'];
                DB::table('turnos')->where('id', $turnoId)->update($atributos);
                $accion = 'turno.actualizado';
            } else {
                $turnoId = (int) DB::table('turnos')->insertGetId($atributos);
                $accion = 'turno.creado';
            }

            $this->auditoria->registrar($actor->usuarioId, $accion, 'turnos', $turnoId, [
                'nombre' => $validado['nombre'],
                'hora_inicio' => substr($validado['hora_inicio'], 0, 5),
                'hora_fin' => substr($validado['hora_fin'], 0, 5),
                'activo' => $validado['activo'],
            ]);

            return [
                'id' => $turnoId,
                'message' => 'Turno guardado correctamente.',
            ];
        });
    }

    /**
     * Programa o actualiza una asignación de turno verificando unicidad y ausencias aprobadas.
     *
     * @param  array<string, mixed>  $datos
     * @return array{id: int, estado: string, message: string}
     */
    public function asignarTurno(Actor $actor, array $datos): array
    {
        $this->exigirAdministracion($actor);

        $carga = [
            'id' => isset($datos['id']) && (int) $datos['id'] > 0 ? (int) $datos['id'] : null,
            'empleado_id' => (int) ($datos['empleado_id'] ?? 0),
            'turno_id' => (int) ($datos['turno_id'] ?? 0),
            'fecha' => trim((string) ($datos['fecha'] ?? '')),
            'estado' => (string) ($datos['estado'] ?? EstadoAsignacionTurno::Programada->value),
        ];

        $validado = Validator::make($carga, [
            'id' => ['nullable', 'integer', 'min:1'],
            'empleado_id' => ['required', 'integer', 'exists:empleados,id'],
            'turno_id' => ['required', 'integer', 'exists:turnos,id'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'estado' => ['required', 'string', Rule::in(EstadoAsignacionTurno::valores())],
        ])->validate();

        $empleado = DB::table('empleados')->where('id', $validado['empleado_id'])->first(['id', 'estado']);
        if ($empleado === null || $empleado->estado !== EstadoUsuario::Activo->value) {
            throw ValidationException::withMessages([
                'empleado_id' => 'Solo se pueden programar turnos a colaboradores activos.',
            ]);
        }

        $turno = DB::table('turnos')->where('id', $validado['turno_id'])->first(['id', 'activo']);
        if ($turno === null || (int) $turno->activo !== 1) {
            throw ValidationException::withMessages([
                'turno_id' => 'El turno seleccionado se encuentra inactivo.',
            ]);
        }

        $tieneAusenciaAprobada = DB::table('solicitudes_ausencia')
            ->where('empleado_id', $validado['empleado_id'])
            ->where('estado', EstadoSolicitudAusencia::Aprobada->value)
            ->where('fecha_inicio', '<=', $validado['fecha'])
            ->where('fecha_fin', '>=', $validado['fecha'])
            ->exists();
        if ($tieneAusenciaAprobada && $validado['estado'] === EstadoAsignacionTurno::Programada->value) {
            throw ValidationException::withMessages([
                'fecha' => 'El colaborador cuenta con una solicitud de ausencia aprobada en esa fecha.',
            ]);
        }

        return DB::transaction(function () use ($actor, $validado): array {
            $duplicada = DB::table('asignaciones_turno')
                ->where('empleado_id', $validado['empleado_id'])
                ->where('turno_id', $validado['turno_id'])
                ->where('fecha', $validado['fecha'])
                ->when($validado['id'] !== null, static fn ($q) => $q->where('id', '<>', $validado['id']))
                ->lockForUpdate()
                ->exists();
            if ($duplicada) {
                throw ValidationException::withMessages([
                    'turno_id' => 'Ya existe una asignación de ese turno para el colaborador en la fecha indicada.',
                ]);
            }

            $turnoObjetivo = DB::table('turnos')->where('id', $validado['turno_id'])->first(['hora_inicio', 'hora_fin']);
            if ($turnoObjetivo !== null && $validado['estado'] !== EstadoAsignacionTurno::Cancelada->value) {
                $solapada = DB::table('asignaciones_turno')
                    ->join('turnos', 'turnos.id', '=', 'asignaciones_turno.turno_id')
                    ->where('asignaciones_turno.empleado_id', $validado['empleado_id'])
                    ->where('asignaciones_turno.fecha', $validado['fecha'])
                    ->where('asignaciones_turno.estado', '<>', EstadoAsignacionTurno::Cancelada->value)
                    ->when($validado['id'] !== null, static fn ($q) => $q->where('asignaciones_turno.id', '<>', $validado['id']))
                    ->where('turnos.hora_inicio', '<', (string) $turnoObjetivo->hora_fin)
                    ->where('turnos.hora_fin', '>', (string) $turnoObjetivo->hora_inicio)
                    ->exists();
                if ($solapada) {
                    throw ValidationException::withMessages([
                        'turno_id' => 'El colaborador ya tiene un turno asignado en un horario que se solapa en esa fecha.',
                    ]);
                }
            }

            $atributos = [
                'empleado_id' => $validado['empleado_id'],
                'turno_id' => $validado['turno_id'],
                'fecha' => $validado['fecha'],
                'estado' => $validado['estado'],
            ];

            if ($validado['id'] !== null) {
                $asignacionId = (int) $validado['id'];
                $existe = DB::table('asignaciones_turno')->where('id', $asignacionId)->exists();
                if (! $existe) {
                    throw ValidationException::withMessages(['id' => 'La asignación de turno no existe.']);
                }
                DB::table('asignaciones_turno')->where('id', $asignacionId)->update($atributos);
                $accion = 'turno.asignacion_actualizada';
            } else {
                $asignacionId = (int) DB::table('asignaciones_turno')->insertGetId($atributos);
                $accion = 'turno.asignado';
            }

            $this->auditoria->registrar($actor->usuarioId, $accion, 'asignaciones_turno', $asignacionId, [
                'empleado_id' => $validado['empleado_id'],
                'turno_id' => $validado['turno_id'],
                'fecha' => $validado['fecha'],
                'estado' => $validado['estado'],
            ]);

            return [
                'id' => $asignacionId,
                'estado' => $validado['estado'],
                'message' => 'Asignación de turno registrada.',
            ];
        });
    }

    /**
     * @return array{id: int, estado: string, message: string}
     */
    public function actualizarEstadoAsignacion(Actor $actor, int $asignacionId, EstadoAsignacionTurno $estado): array
    {
        $this->exigirAdministracion($actor);

        $asignacion = DB::table('asignaciones_turno')->where('id', $asignacionId)->first(['id', 'estado']);
        if ($asignacion === null) {
            throw ValidationException::withMessages(['id' => 'La asignación de turno no existe.']);
        }

        DB::transaction(function () use ($actor, $asignacion, $asignacionId, $estado): void {
            DB::table('asignaciones_turno')->where('id', $asignacionId)->update(['estado' => $estado->value]);
            $this->auditoria->registrar($actor->usuarioId, 'turno.estado_actualizado', 'asignaciones_turno', $asignacionId, [
                'estado_anterior' => (string) $asignacion->estado,
                'estado_nuevo' => $estado->value,
            ]);
        });

        return [
            'id' => $asignacionId,
            'estado' => $estado->value,
            'message' => 'Estado de asignación actualizado.',
        ];
    }

    /**
     * Registra la marca de entrada en una asignación de turno.
     *
     * @return array{id: int, asignacion_id: int, message: string}
     */
    public function registrarEntradaAsistencia(Actor $actor, int $asignacionId, ?string $entradaEn = null, ?string $observacion = null): array
    {
        return $this->registrarAsistencia($actor, [
            'asignacion_id' => $asignacionId,
            'entrada_en' => $entradaEn ?? now()->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'observacion' => $observacion,
            '_entrada_automatica' => $entradaEn === null,
        ]);
    }

    /**
     * Registra la marca de salida en una asignación de turno, validando estrictamente `ck_asistencias_1`.
     *
     * @return array{id: int, asignacion_id: int, message: string}
     */
    public function registrarSalidaAsistencia(Actor $actor, int $asignacionId, ?string $salidaEn = null, ?string $observacion = null): array
    {
        return $this->registrarAsistencia($actor, [
            'asignacion_id' => $asignacionId,
            'salida_en' => $salidaEn ?? now()->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'observacion' => $observacion,
            '_salida_automatica' => $salidaEn === null,
        ]);
    }

    /**
     * Registra o actualiza la asistencia (`entrada_en`, `salida_en`, `observacion`) garantizando `ck_asistencias_1`.
     *
     * @param  array<string, mixed>  $datos
     * @return array{id: int, asignacion_id: int, message: string}
     */
    public function registrarAsistencia(Actor $actor, array $datos): array
    {
        $this->exigirAdministracion($actor);

        $validado = Validator::make([
            'asignacion_id' => (int) ($datos['asignacion_id'] ?? 0),
            'entrada_en' => isset($datos['entrada_en']) && trim((string) $datos['entrada_en']) !== '' ? trim((string) $datos['entrada_en']) : null,
            'salida_en' => isset($datos['salida_en']) && trim((string) $datos['salida_en']) !== '' ? trim((string) $datos['salida_en']) : null,
            'observacion' => isset($datos['observacion']) && trim((string) $datos['observacion']) !== '' ? trim((string) $datos['observacion']) : null,
        ], [
            'asignacion_id' => ['required', 'integer', 'exists:asignaciones_turno,id'],
            'entrada_en' => ['nullable', 'string', 'max:40'],
            'salida_en' => ['nullable', 'string', 'max:40'],
            'observacion' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $asignacion = DB::table('asignaciones_turno')->where('id', $validado['asignacion_id'])->first(['id', 'empleado_id', 'estado']);
        if ($asignacion === null) {
            throw ValidationException::withMessages(['asignacion_id' => 'La asignación de turno no existe.']);
        }
        if ($asignacion->estado === EstadoAsignacionTurno::Cancelada->value) {
            throw ValidationException::withMessages([
                'asignacion_id' => 'No se puede registrar asistencia sobre un turno cancelado.',
            ]);
        }

        $existente = DB::table('asistencias')->where('asignacion_id', $validado['asignacion_id'])->first();

        $entradaUtc = $validado['entrada_en'] !== null
            ? $this->parsearInstanteUtc($validado['entrada_en'], 'entrada_en')
            : ($existente?->entrada_en !== null ? CarbonImmutable::parse((string) $existente->entrada_en, 'UTC') : null);

        $salidaUtc = $validado['salida_en'] !== null
            ? $this->parsearInstanteUtc($validado['salida_en'], 'salida_en')
            : ($existente?->salida_en !== null
                ? CarbonImmutable::parse((string) $existente->salida_en, 'UTC')
                : null);

        if ($entradaUtc === null && $salidaUtc === null) {
            $entradaUtc = CarbonImmutable::now('UTC');
        }

        if ($salidaUtc !== null) {
            if ($entradaUtc === null) {
                throw ValidationException::withMessages([
                    'salida_en' => 'No se puede registrar salida sin contar con una hora de entrada previa.',
                ]);
            }
            if (! empty($datos['_salida_automatica']) && $salidaUtc->lessThanOrEqualTo($entradaUtc)) {
                $salidaUtc = $entradaUtc->addSecond();
            }
            if ($salidaUtc->lessThanOrEqualTo($entradaUtc)) {
                throw ValidationException::withMessages([
                    'salida_en' => 'La hora de salida debe ser estrictamente posterior a la hora de entrada.',
                ]);
            }
        }

        return DB::transaction(function () use ($actor, $validado, $existente, $entradaUtc, $salidaUtc, $asignacion): array {
            $atributos = [
                'entrada_en' => $entradaUtc?->format('Y-m-d H:i:s.u'),
                'salida_en' => $salidaUtc?->format('Y-m-d H:i:s.u'),
                'observacion' => $validado['observacion'] ?? ($existente?->observacion ?? null),
                'registrada_por' => $actor->usuarioId,
            ];

            if ($existente !== null) {
                $asistenciaId = (int) $existente->id;
                DB::table('asistencias')->where('id', $asistenciaId)->update($atributos);
            } else {
                $asistenciaId = (int) DB::table('asistencias')->insertGetId([
                    'asignacion_id' => $validado['asignacion_id'],
                    ...$atributos,
                ]);
            }

            if ($salidaUtc !== null && $asignacion->estado === EstadoAsignacionTurno::Programada->value) {
                DB::table('asignaciones_turno')
                    ->where('id', $validado['asignacion_id'])
                    ->update(['estado' => EstadoAsignacionTurno::Cumplida->value]);
            }

            $accion = $salidaUtc !== null ? 'asistencia.salida_registrada' : 'asistencia.entrada_registrada';
            $this->auditoria->registrar($actor->usuarioId, $accion, 'asistencias', $asistenciaId, [
                'asignacion_id' => $validado['asignacion_id'],
                'empleado_id' => (int) $asignacion->empleado_id,
                'entrada_en' => $entradaUtc?->toIso8601String(),
                'salida_en' => $salidaUtc?->toIso8601String(),
            ]);

            return [
                'id' => $asistenciaId,
                'asignacion_id' => (int) $validado['asignacion_id'],
                'message' => $salidaUtc !== null ? 'Salida de turno registrada.' : 'Entrada de turno registrada.',
            ];
        });
    }

    /**
     * Registra una solicitud de ausencia validando `ck_solicitudes_ausencia_1` (`fecha_inicio <= fecha_fin`).
     *
     * @param  array<string, mixed>  $datos
     * @return array{id: int, estado: string, message: string}
     */
    public function solicitarAusencia(Actor $actor, array $datos): array
    {
        $this->exigirAdministracion($actor);

        $carga = [
            'empleado_id' => (int) ($datos['empleado_id'] ?? 0),
            'tipo' => trim((string) ($datos['tipo'] ?? '')),
            'fecha_inicio' => trim((string) ($datos['fecha_inicio'] ?? '')),
            'fecha_fin' => trim((string) ($datos['fecha_fin'] ?? '')),
        ];

        $validado = Validator::make($carga, [
            'empleado_id' => ['required', 'integer', 'exists:empleados,id'],
            'tipo' => ['required', 'string', Rule::in(TipoAusencia::valores())],
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['required', 'date_format:Y-m-d'],
        ])->validate();

        if ($validado['fecha_fin'] < $validado['fecha_inicio']) {
            throw ValidationException::withMessages([
                'fecha_fin' => 'La fecha de fin de la ausencia no puede ser anterior a la fecha de inicio.',
            ]);
        }

        return DB::transaction(function () use ($actor, $validado): array {
            $solicitudId = (int) DB::table('solicitudes_ausencia')->insertGetId([
                'empleado_id' => $validado['empleado_id'],
                'tipo' => $validado['tipo'],
                'fecha_inicio' => $validado['fecha_inicio'],
                'fecha_fin' => $validado['fecha_fin'],
                'estado' => EstadoSolicitudAusencia::Pendiente->value,
                'aprobada_por' => null,
            ]);

            $this->auditoria->registrar($actor->usuarioId, 'ausencia.solicitada', 'solicitudes_ausencia', $solicitudId, [
                'empleado_id' => $validado['empleado_id'],
                'tipo' => $validado['tipo'],
                'fecha_inicio' => $validado['fecha_inicio'],
                'fecha_fin' => $validado['fecha_fin'],
            ]);

            return [
                'id' => $solicitudId,
                'estado' => EstadoSolicitudAusencia::Pendiente->value,
                'message' => 'Solicitud de ausencia registrada.',
            ];
        });
    }

    /**
     * Aprueba o rechaza una solicitud de ausencia pendiente y cancela turnos programados superpuestos si se aprueba.
     *
     * @return array{id: int, estado: string, message: string}
     */
    public function resolverAusencia(Actor $actor, int $solicitudId, EstadoSolicitudAusencia $decision): array
    {
        $this->exigirAdministracion($actor);

        if (! in_array($decision, [EstadoSolicitudAusencia::Aprobada, EstadoSolicitudAusencia::Rechazada], true)) {
            throw ValidationException::withMessages([
                'estado' => 'La resolución debe ser aprobada o rechazada.',
            ]);
        }

        $solicitud = DB::table('solicitudes_ausencia')->where('id', $solicitudId)->first();
        if ($solicitud === null) {
            throw ValidationException::withMessages([
                'id' => 'La solicitud de ausencia no existe.',
            ]);
        }
        if ($solicitud->estado !== EstadoSolicitudAusencia::Pendiente->value) {
            throw ValidationException::withMessages([
                'estado' => 'Solo se pueden resolver solicitudes de ausencia en estado pendiente.',
            ]);
        }

        DB::transaction(function () use ($actor, $solicitud, $solicitudId, $decision): void {
            DB::table('solicitudes_ausencia')->where('id', $solicitudId)->update([
                'estado' => $decision->value,
                'aprobada_por' => $actor->usuarioId,
            ]);

            $turnosCancelados = 0;
            if ($decision === EstadoSolicitudAusencia::Aprobada) {
                $turnosCancelados = DB::table('asignaciones_turno')
                    ->where('empleado_id', (int) $solicitud->empleado_id)
                    ->where('estado', EstadoAsignacionTurno::Programada->value)
                    ->whereBetween('fecha', [(string) $solicitud->fecha_inicio, (string) $solicitud->fecha_fin])
                    ->update(['estado' => EstadoAsignacionTurno::Cancelada->value]);
            }

            $accion = $decision === EstadoSolicitudAusencia::Aprobada ? 'ausencia.aprobada' : 'ausencia.rechazada';
            $this->auditoria->registrar($actor->usuarioId, $accion, 'solicitudes_ausencia', $solicitudId, [
                'empleado_id' => (int) $solicitud->empleado_id,
                'estado' => $decision->value,
                'turnos_cancelados' => $turnosCancelados,
            ]);
        });

        return [
            'id' => $solicitudId,
            'estado' => $decision->value,
            'message' => $decision === EstadoSolicitudAusencia::Aprobada
                ? 'Solicitud de ausencia aprobada.'
                : 'Solicitud de ausencia rechazada.',
        ];
    }

    private function exigirConsulta(Actor $actor): void
    {
        abort_unless($actor->puede(Permiso::PersonalConsultar), 403);
    }

    private function exigirAdministracion(Actor $actor): void
    {
        abort_unless($actor->puede(Permiso::PersonalAdministrar), 403);
    }

    /**
     * @return ?array{id: int, codigo: string}
     */
    private function resolverRolPersonal(string $rolCodigo, ?int $rolId, Actor $actor): ?array
    {
        if ($rolCodigo === '' && $rolId === null) {
            return null;
        }

        $consulta = DB::table('roles')->where('activo', 1);
        if ($rolId !== null) {
            $consulta->where('id', $rolId);
        } else {
            $consulta->where('codigo', $rolCodigo);
        }
        $rol = $consulta->first(['id', 'codigo']);
        if ($rol === null) {
            throw ValidationException::withMessages(['rol_codigo' => 'El rol seleccionado no está disponible.']);
        }
        if ($rol->codigo === Rol::Cliente->value) {
            throw ValidationException::withMessages(['rol_codigo' => 'El rol cliente no corresponde a personal operativo.']);
        }
        if ($rol->codigo === Rol::Administrador->value && ! $actor->esAdministrador()) {
            abort(403, 'Solo un administrador puede asignar el rol de administrador.');
        }
        if (! $actor->esAdministrador()) {
            $permisosRol = DB::table('roles_permisos')
                ->join('permisos', 'permisos.id', '=', 'roles_permisos.permiso_id')
                ->where('roles_permisos.rol_id', $rol->id)
                ->pluck('permisos.codigo')
                ->map(static fn (mixed $c): string => (string) $c)
                ->all();
            if (array_diff($permisosRol, $actor->permisos) !== []) {
                abort(403, 'No puedes asignar un rol con permisos superiores a los tuyos.');
            }
        }

        return ['id' => (int) $rol->id, 'codigo' => (string) $rol->codigo];
    }

    private function protegerCuentaAdministradorObjetivo(int $usuarioId, Actor $actor): void
    {
        if ($actor->esAdministrador()) {
            return;
        }
        $esAdminObjetivo = DB::table('usuarios_roles')
            ->join('roles', 'roles.id', '=', 'usuarios_roles.rol_id')
            ->where('usuarios_roles.usuario_id', $usuarioId)
            ->where('roles.codigo', Rol::Administrador->value)
            ->exists();
        if ($esAdminObjetivo) {
            abort(403, 'Solo un administrador puede modificar la cuenta de otro administrador.');
        }
    }

    private function protegerUltimoAdministrador(int $usuarioId): void
    {
        $esAdmin = DB::table('usuarios_roles')
            ->join('roles', 'roles.id', '=', 'usuarios_roles.rol_id')
            ->where('usuarios_roles.usuario_id', $usuarioId)
            ->where('roles.codigo', Rol::Administrador->value)
            ->exists();
        if (! $esAdmin) {
            return;
        }
        $otrosAdminsActivos = DB::table('usuarios')
            ->join('usuarios_roles', 'usuarios_roles.usuario_id', '=', 'usuarios.id')
            ->join('roles', 'roles.id', '=', 'usuarios_roles.rol_id')
            ->leftJoin('empleados', 'empleados.usuario_id', '=', 'usuarios.id')
            ->where('roles.codigo', Rol::Administrador->value)
            ->where('usuarios.estado', EstadoUsuario::Activo->value)
            ->where('usuarios.id', '<>', $usuarioId)
            ->where(static function ($q): void {
                $q->whereNull('empleados.id')->orWhere('empleados.estado', EstadoUsuario::Activo->value);
            })
            ->count();
        if ($otrosAdminsActivos === 0) {
            throw ValidationException::withMessages([
                'estado' => 'Debe permanecer al menos un administrador activo en el sistema.',
            ]);
        }
    }

    private function normalizarHora(string $hora): string
    {
        $limpia = trim($hora);
        if (preg_match('/^\d{2}:\d{2}$/', $limpia) === 1) {
            return $limpia.':00';
        }

        return $limpia;
    }

    private function parsearInstanteUtc(string $valor, string $campo): CarbonImmutable
    {
        $texto = trim($valor);
        try {
            if (preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', $texto) === 1) {
                return CarbonImmutable::parse($texto)->setTimezone('UTC');
            }

            return CarbonImmutable::parse($texto, 'America/Lima')->setTimezone('UTC');
        } catch (Throwable) {
            throw ValidationException::withMessages([$campo => 'Formato de fecha y hora no válido.']);
        }
    }

    private function formatearUtcIso(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return CarbonImmutable::parse((string) $valor, 'UTC')->toIso8601String();
    }
}
