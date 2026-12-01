<?php

namespace App\Services\Identidad;

use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Auditoria;
use App\Services\Compartido\IdentidadService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\Rol;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Administración de usuarios, asignación de roles, matriz RBAC y fichas operativas (`empleados` / `clientes`).
 */
class UsuariosAdminService
{
    public function __construct(
        private IdentidadService $identidad,
        private Auditoria $auditoria,
    ) {}

    /**
     * @return array{
     *     users: list<array<string, mixed>>,
     *     usuarios: list<array<string, mixed>>,
     *     roles: list<array<string, mixed>>,
     *     summary: array<string, int>
     * }
     */
    public function listarUsuarios(Actor $actor): array
    {
        $this->exigirPermiso($actor);

        $roles = DB::table('roles')
            ->orderBy('id')
            ->get(['id', 'codigo', 'descripcion', 'activo'])
            ->map(static fn (object $rol): array => [
                'id' => (int) $rol->id,
                'codigo' => (string) $rol->codigo,
                'code' => (string) $rol->codigo,
                'nombre' => IdentidadService::nombreRol((string) $rol->codigo),
                'name' => IdentidadService::nombreRol((string) $rol->codigo),
                'descripcion' => $rol->descripcion,
                'description' => $rol->descripcion,
                'activo' => (bool) $rol->activo,
            ])
            ->values()
            ->all();

        $rolesPorUsuario = [];
        $asignaciones = DB::table('usuarios_roles')
            ->join('roles', 'roles.id', '=', 'usuarios_roles.rol_id')
            ->orderBy('roles.id')
            ->get(['usuarios_roles.usuario_id', 'roles.id as rol_id', 'roles.codigo']);

        foreach ($asignaciones as $fila) {
            $rolesPorUsuario[(int) $fila->usuario_id][] = [
                'id' => (int) $fila->rol_id,
                'codigo' => (string) $fila->codigo,
            ];
        }

        $empleados = DB::table('empleados')->get()->keyBy('usuario_id');
        $clientes = DB::table('clientes')->get()->keyBy('usuario_id');

        $usuarios = DB::table('usuarios')
            ->orderByDesc('id')
            ->get(['id', 'correo', 'estado', 'creado_en', 'ultimo_acceso_en'])
            ->map(function (object $usuario) use ($rolesPorUsuario, $empleados, $clientes, $actor): array {
                $uid = (int) $usuario->id;
                $listaRoles = $rolesPorUsuario[$uid] ?? [];
                $codigosRoles = array_map(static fn (array $r): string => $r['codigo'], $listaRoles);
                $primerRol = $listaRoles[0] ?? null;
                $empleado = $empleados->get($uid);
                $cliente = $clientes->get($uid);
                $nombre = (string) ($empleado->nombre ?? $cliente->nombre ?? $usuario->correo);
                $estado = (string) $usuario->estado;
                $estadoUi = match ($estado) {
                    EstadoUsuario::Activo->value => 'active',
                    EstadoUsuario::Bloqueado->value => 'blocked',
                    default => 'inactive',
                };

                return [
                    'id' => $uid,
                    'correo' => (string) $usuario->correo,
                    'email' => (string) $usuario->correo,
                    'nombre' => $nombre,
                    'name' => $nombre,
                    'estado' => $estado,
                    'status' => $estadoUi,
                    'roles' => $codigosRoles,
                    'role_id' => $primerRol['id'] ?? null,
                    'role_code' => $primerRol['codigo'] ?? null,
                    'role_name' => $primerRol !== null ? IdentidadService::nombreRol($primerRol['codigo']) : 'Sin rol',
                    'cargo' => $empleado->cargo ?? null,
                    'es_personal' => $empleado !== null,
                    'is_self' => $uid === $actor->usuarioId,
                    'creado_en' => ApiRespuesta::fechaIso($usuario->creado_en),
                    'created_at' => ApiRespuesta::fechaIso($usuario->creado_en),
                    'ultimo_acceso_en' => ApiRespuesta::fechaIso($usuario->ultimo_acceso_en),
                    'last_login_at' => ApiRespuesta::fechaIso($usuario->ultimo_acceso_en),
                ];
            })
            ->values()
            ->all();

        return [
            'users' => $usuarios,
            'usuarios' => $usuarios,
            'roles' => array_values(array_filter($roles, static fn (array $r): bool => $r['activo'])),
            'summary' => [
                'total_usuarios' => count($usuarios),
                'usuarios_activos' => count(array_filter($usuarios, static fn (array $u): bool => $u['estado'] === EstadoUsuario::Activo->value)),
                'personal_activo' => count(array_filter($usuarios, static fn (array $u): bool => $u['es_personal'] && $u['estado'] === EstadoUsuario::Activo->value)),
                'bloqueados' => count(array_filter($usuarios, static fn (array $u): bool => $u['estado'] === EstadoUsuario::Bloqueado->value)),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function crearUsuario(Actor $actor, array $datos): int
    {
        $this->exigirPermiso($actor);

        $estadoEntrada = $this->normalizarEstadoUsuario((string) ($datos['estado'] ?? $datos['status'] ?? EstadoUsuario::Activo->value));
        $rolesIds = $this->resolverRolesIds($datos);

        $normalizados = [
            'nombre' => trim((string) ($datos['nombre'] ?? $datos['name'] ?? '')),
            'correo' => mb_strtolower(trim((string) ($datos['correo'] ?? $datos['email'] ?? ''))),
            'clave' => (string) ($datos['clave'] ?? $datos['password'] ?? ''),
            'cargo' => trim((string) ($datos['cargo'] ?? '')),
            'estado' => $estadoEntrada,
            'roles_ids' => $rolesIds,
        ];

        $validados = Validator::make($normalizados, [
            'nombre' => ['required', 'string', 'min:2', 'max:160'],
            'correo' => ['required', 'email', 'max:254'],
            'clave' => ['required', 'string', 'min:10', 'max:4096'],
            'cargo' => ['nullable', 'string', 'max:100'],
            'estado' => ['required', 'string', 'in:'.implode(',', EstadoUsuario::valores())],
            'roles_ids' => ['required', 'array', 'min:1'],
            'roles_ids.*' => ['integer', 'min:1'],
        ])->validate();

        if (DB::table('usuarios')->where('correo', $validados['correo'])->exists()) {
            throw ValidationException::withMessages([
                'email' => 'Ya existe un usuario con este correo electrónico.',
                'correo' => 'Ya existe un usuario con este correo electrónico.',
            ]);
        }

        $rolesFilas = DB::table('roles')
            ->whereIn('id', $validados['roles_ids'])
            ->where('activo', 1)
            ->get(['id', 'codigo']);

        if ($rolesFilas->count() !== count($validados['roles_ids'])) {
            throw ValidationException::withMessages([
                'role_id' => 'Selecciona al menos un rol válido y activo.',
            ]);
        }

        $codigosRoles = $rolesFilas->pluck('codigo')->map(static fn (mixed $c): string => (string) $c)->values()->all();
        if (in_array(Rol::Administrador->value, $codigosRoles, true) && ! $actor->esAdministrador()) {
            abort(403, 'Solo un administrador puede asignar el rol de administrador.');
        }

        return DB::transaction(function () use ($actor, $validados, $rolesFilas, $codigosRoles): int {
            $ahora = now()->utc();
            $usuarioId = (int) DB::table('usuarios')->insertGetId([
                'correo' => $validados['correo'],
                'clave_hash' => Hash::make($validados['clave']),
                'estado' => $validados['estado'],
                'creado_en' => $ahora,
                'ultimo_acceso_en' => null,
            ]);

            foreach ($rolesFilas as $rol) {
                DB::table('usuarios_roles')->insert([
                    'usuario_id' => $usuarioId,
                    'rol_id' => (int) $rol->id,
                    'asignado_en' => $ahora,
                ]);
            }

            $soloCliente = $codigosRoles === [Rol::Cliente->value];
            if ($soloCliente) {
                DB::table('clientes')->insert([
                    'usuario_id' => $usuarioId,
                    'nombre' => $validados['nombre'],
                    'correo' => $validados['correo'],
                    'creado_en' => $ahora,
                    'estado' => $validados['estado'],
                ]);
            } else {
                $cargo = $validados['cargo'] !== '' ? $validados['cargo'] : IdentidadService::nombreRol($codigosRoles[0]);
                DB::table('empleados')->insert([
                    'usuario_id' => $usuarioId,
                    'nombre' => $validados['nombre'],
                    'cargo' => $cargo,
                    'fecha_ingreso' => $ahora->toDateString(),
                    'estado' => $validados['estado'],
                ]);
            }

            $this->auditoria->registrar($actor->usuarioId, 'usuario.creado', 'usuarios', $usuarioId, [
                'correo' => $validados['correo'],
                'roles' => $codigosRoles,
                'estado' => $validados['estado'],
            ]);

            return $usuarioId;
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizarUsuario(Actor $actor, array $datos): void
    {
        $this->exigirPermiso($actor);

        $usuarioId = (int) ($datos['id'] ?? 0);
        $existente = DB::table('usuarios')->where('id', $usuarioId)->first(['id', 'correo', 'estado']);
        abort_if($existente === null, 404, 'El usuario indicado no existe.');

        $estadoEntrada = $this->normalizarEstadoUsuario((string) ($datos['estado'] ?? $datos['status'] ?? $existente->estado));
        $rolesIds = $this->resolverRolesIds($datos);
        if ($rolesIds === []) {
            $rolesIds = DB::table('usuarios_roles')
                ->where('usuario_id', $usuarioId)
                ->pluck('rol_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();
        }

        $normalizados = [
            'nombre' => trim((string) ($datos['nombre'] ?? $datos['name'] ?? '')),
            'correo' => mb_strtolower(trim((string) ($datos['correo'] ?? $datos['email'] ?? $existente->correo))),
            'clave' => (string) ($datos['clave'] ?? $datos['password'] ?? ''),
            'cargo' => trim((string) ($datos['cargo'] ?? '')),
            'estado' => $estadoEntrada,
            'roles_ids' => $rolesIds,
        ];

        $validados = Validator::make($normalizados, [
            'nombre' => ['required', 'string', 'min:2', 'max:160'],
            'correo' => ['required', 'email', 'max:254'],
            'clave' => ['nullable', 'string', 'min:10', 'max:4096'],
            'cargo' => ['nullable', 'string', 'max:100'],
            'estado' => ['required', 'string', 'in:'.implode(',', EstadoUsuario::valores())],
            'roles_ids' => ['required', 'array', 'min:1'],
            'roles_ids.*' => ['integer', 'min:1'],
        ])->validate();

        if (DB::table('usuarios')->where('correo', $validados['correo'])->where('id', '<>', $usuarioId)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'El correo electrónico ya pertenece a otro usuario.',
                'correo' => 'El correo electrónico ya pertenece a otro usuario.',
            ]);
        }

        if ($usuarioId === $actor->usuarioId && $validados['estado'] !== EstadoUsuario::Activo->value) {
            throw ValidationException::withMessages([
                'estado' => 'No puedes desactivar ni bloquear tu propia cuenta.',
            ]);
        }

        $rolesFilas = DB::table('roles')
            ->whereIn('id', $validados['roles_ids'])
            ->where('activo', 1)
            ->get(['id', 'codigo']);

        if ($rolesFilas->count() !== count($validados['roles_ids'])) {
            throw ValidationException::withMessages([
                'role_id' => 'Selecciona roles válidos y activos.',
            ]);
        }

        $codigosActualesObjetivo = DB::table('usuarios_roles')
            ->join('roles', 'roles.id', '=', 'usuarios_roles.rol_id')
            ->where('usuarios_roles.usuario_id', $usuarioId)
            ->pluck('roles.codigo')
            ->map(static fn (mixed $c): string => (string) $c)
            ->all();

        if (in_array(Rol::Administrador->value, $codigosActualesObjetivo, true) && ! $actor->esAdministrador()) {
            abort(403, 'Solo un administrador puede modificar una cuenta de administrador.');
        }

        $codigosRoles = $rolesFilas->pluck('codigo')->map(static fn (mixed $c): string => (string) $c)->values()->all();
        if (in_array(Rol::Administrador->value, $codigosRoles, true) && ! $actor->esAdministrador()) {
            abort(403, 'Solo un administrador puede asignar el rol de administrador.');
        }

        $this->protegerUltimoAdministrador($usuarioId, $validados['estado'], $codigosRoles);

        DB::transaction(function () use ($actor, $usuarioId, $validados, $rolesFilas, $codigosRoles): void {
            $ahora = now()->utc();
            $camposUsuario = [
                'correo' => $validados['correo'],
                'estado' => $validados['estado'],
            ];
            if ($validados['clave'] !== '') {
                $camposUsuario['clave_hash'] = Hash::make($validados['clave']);
            }
            DB::table('usuarios')->where('id', $usuarioId)->update($camposUsuario);

            $rolesActuales = DB::table('usuarios_roles')
                ->where('usuario_id', $usuarioId)
                ->pluck('rol_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $nuevosIds = $rolesFilas->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
            $paraEliminar = array_diff($rolesActuales, $nuevosIds);
            if ($paraEliminar !== []) {
                DB::table('usuarios_roles')
                    ->where('usuario_id', $usuarioId)
                    ->whereIn('rol_id', $paraEliminar)
                    ->delete();
            }
            foreach (array_diff($nuevosIds, $rolesActuales) as $rolNuevoId) {
                DB::table('usuarios_roles')->insert([
                    'usuario_id' => $usuarioId,
                    'rol_id' => $rolNuevoId,
                    'asignado_en' => $ahora,
                ]);
            }

            $soloCliente = $codigosRoles === [Rol::Cliente->value];
            if ($soloCliente) {
                DB::table('empleados')->where('usuario_id', $usuarioId)->update([
                    'estado' => EstadoUsuario::Inactivo->value,
                ]);
                $fichaCliente = DB::table('clientes')->where('usuario_id', $usuarioId)->first(['id']);
                if ($fichaCliente !== null) {
                    DB::table('clientes')->where('id', $fichaCliente->id)->update([
                        'nombre' => $validados['nombre'],
                        'correo' => $validados['correo'],
                        'estado' => $validados['estado'],
                    ]);
                } else {
                    DB::table('clientes')->insert([
                        'usuario_id' => $usuarioId,
                        'nombre' => $validados['nombre'],
                        'correo' => $validados['correo'],
                        'creado_en' => $ahora,
                        'estado' => $validados['estado'],
                    ]);
                }
            } else {
                $cargo = $validados['cargo'] !== '' ? $validados['cargo'] : IdentidadService::nombreRol($codigosRoles[0]);
                $fichaEmpleado = DB::table('empleados')->where('usuario_id', $usuarioId)->first(['id']);
                if ($fichaEmpleado !== null) {
                    DB::table('empleados')->where('id', $fichaEmpleado->id)->update([
                        'nombre' => $validados['nombre'],
                        'cargo' => $cargo,
                        'estado' => $validados['estado'],
                    ]);
                } else {
                    DB::table('empleados')->insert([
                        'usuario_id' => $usuarioId,
                        'nombre' => $validados['nombre'],
                        'cargo' => $cargo,
                        'fecha_ingreso' => $ahora->toDateString(),
                        'estado' => $validados['estado'],
                    ]);
                }
            }

            if ($validados['estado'] !== EstadoUsuario::Activo->value || $validados['clave'] !== '' || $paraEliminar !== []) {
                $this->identidad->revocarSesionesUsuario($usuarioId);
            }

            $this->auditoria->registrar($actor->usuarioId, 'usuario.actualizado', 'usuarios', $usuarioId, [
                'roles' => $codigosRoles,
                'estado' => $validados['estado'],
            ]);
        });
    }

    public function cambiarEstadoUsuario(Actor $actor, int $usuarioId, string $estadoEntrada): void
    {
        $this->exigirPermiso($actor);

        $existente = DB::table('usuarios')->where('id', $usuarioId)->first(['id', 'estado']);
        abort_if($existente === null, 404, 'El usuario indicado no existe.');

        $estado = $this->normalizarEstadoUsuario($estadoEntrada);
        if (! in_array($estado, EstadoUsuario::valores(), true)) {
            throw ValidationException::withMessages([
                'estado' => 'El estado solicitado no es válido.',
            ]);
        }

        if ($usuarioId === $actor->usuarioId && $estado !== EstadoUsuario::Activo->value) {
            throw ValidationException::withMessages([
                'estado' => 'No puedes desactivar ni bloquear tu propia cuenta.',
            ]);
        }

        $codigosActuales = DB::table('usuarios_roles')
            ->join('roles', 'roles.id', '=', 'usuarios_roles.rol_id')
            ->where('usuarios_roles.usuario_id', $usuarioId)
            ->pluck('roles.codigo')
            ->map(static fn (mixed $c): string => (string) $c)
            ->all();

        if (in_array(Rol::Administrador->value, $codigosActuales, true) && ! $actor->esAdministrador()) {
            abort(403, 'Solo un administrador puede cambiar el estado de otro administrador.');
        }

        $this->protegerUltimoAdministrador($usuarioId, $estado, $codigosActuales);

        DB::transaction(function () use ($actor, $usuarioId, $estado): void {
            DB::table('usuarios')->where('id', $usuarioId)->update(['estado' => $estado]);
            DB::table('empleados')->where('usuario_id', $usuarioId)->update(['estado' => $estado]);
            DB::table('clientes')->where('usuario_id', $usuarioId)->update(['estado' => $estado]);

            if ($estado !== EstadoUsuario::Activo->value) {
                $this->identidad->revocarSesionesUsuario($usuarioId);
            }

            $this->auditoria->registrar($actor->usuarioId, 'usuario.estado_actualizado', 'usuarios', $usuarioId, [
                'estado' => $estado,
            ]);
        });
    }

    /**
     * @return array{
     *     roles: list<array<string, mixed>>,
     *     permissions: list<array<string, mixed>>,
     *     permisos: list<array<string, mixed>>,
     *     history: list<array<string, mixed>>,
     *     historial: list<array<string, mixed>>
     * }
     */
    public function listarRolesYPermisos(Actor $actor): array
    {
        $this->exigirPermiso($actor);

        $permisosFilas = DB::table('permisos')->orderBy('codigo')->get(['id', 'codigo', 'descripcion']);
        $permisos = $permisosFilas->map(fn (object $permiso): array => [
            'id' => (int) $permiso->id,
            'codigo' => (string) $permiso->codigo,
            'code' => (string) $permiso->codigo,
            'descripcion' => (string) ($permiso->descripcion ?? ''),
            'name' => (string) ($permiso->descripcion ?: $permiso->codigo),
            'modulo' => $this->moduloPermiso((string) $permiso->codigo),
            'module' => $this->moduloPermiso((string) $permiso->codigo),
        ])->values()->all();

        $permisosPorRol = [];
        $codigosPorRol = [];
        $relaciones = DB::table('roles_permisos')
            ->join('permisos', 'permisos.id', '=', 'roles_permisos.permiso_id')
            ->get(['roles_permisos.rol_id', 'permisos.id as permiso_id', 'permisos.codigo']);

        foreach ($relaciones as $rel) {
            $permisosPorRol[(int) $rel->rol_id][] = (int) $rel->permiso_id;
            $codigosPorRol[(int) $rel->rol_id][] = (string) $rel->codigo;
        }

        $conteoUsuarios = DB::table('usuarios_roles')
            ->selectRaw('rol_id, COUNT(*) as total')
            ->groupBy('rol_id')
            ->pluck('total', 'rol_id');

        $roles = DB::table('roles')
            ->orderBy('id')
            ->get(['id', 'codigo', 'descripcion', 'activo'])
            ->map(static function (object $rol) use ($permisosPorRol, $codigosPorRol, $conteoUsuarios): array {
                $rid = (int) $rol->id;
                $codigo = (string) $rol->codigo;

                return [
                    'id' => $rid,
                    'codigo' => $codigo,
                    'code' => $codigo,
                    'nombre' => IdentidadService::nombreRol($codigo),
                    'name' => IdentidadService::nombreRol($codigo),
                    'descripcion' => $rol->descripcion,
                    'description' => $rol->descripcion,
                    'activo' => (bool) $rol->activo,
                    'es_sistema' => Rol::tryFrom($codigo) !== null,
                    'es_protegido' => $codigo === Rol::Administrador->value,
                    'usuarios_count' => (int) ($conteoUsuarios[$rid] ?? 0),
                    'permission_ids' => array_values($permisosPorRol[$rid] ?? []),
                    'permiso_codigos' => array_values($codigosPorRol[$rid] ?? []),
                ];
            })
            ->values()
            ->all();

        $historial = DB::table('auditoria_eventos')
            ->leftJoin('empleados', 'empleados.usuario_id', '=', 'auditoria_eventos.usuario_id')
            ->leftJoin('usuarios', 'usuarios.id', '=', 'auditoria_eventos.usuario_id')
            ->where('auditoria_eventos.entidad', 'roles')
            ->orderByDesc('auditoria_eventos.registrado_en')
            ->limit(30)
            ->get([
                'auditoria_eventos.id',
                'auditoria_eventos.accion',
                'auditoria_eventos.registro_id',
                'auditoria_eventos.datos_resumen',
                'auditoria_eventos.registrado_en',
                'empleados.nombre as empleado_nombre',
                'usuarios.correo as usuario_correo',
            ])
            ->map(static function (object $evento): array {
                $resumen = is_string($evento->datos_resumen) ? json_decode($evento->datos_resumen, true) : null;
                $resumenArr = is_array($resumen) ? $resumen : [];

                return [
                    'id' => (int) $evento->id,
                    'event_code' => (string) $evento->accion,
                    'accion' => (string) $evento->accion,
                    'details' => [
                        'role_id' => $evento->registro_id !== null ? (int) $evento->registro_id : null,
                        'role_name' => isset($resumenArr['codigo']) ? IdentidadService::nombreRol((string) $resumenArr['codigo']) : null,
                        'permissions_before' => $resumenArr['permisos_antes'] ?? null,
                        'permissions_after' => $resumenArr['permisos_despues'] ?? null,
                    ],
                    'created_at' => ApiRespuesta::fechaIso($evento->registrado_en),
                    'actor_name' => (string) ($evento->empleado_nombre ?? $evento->usuario_correo ?? 'Sistema'),
                ];
            })
            ->values()
            ->all();

        return [
            'roles' => $roles,
            'permissions' => $permisos,
            'permisos' => $permisos,
            'history' => $historial,
            'historial' => $historial,
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function crearRol(Actor $actor, array $datos): int
    {
        $this->exigirPermiso($actor);

        $codigoBruto = trim((string) ($datos['codigo'] ?? $datos['code'] ?? $datos['name'] ?? ''));
        $codigo = Str::slug(mb_strtolower($codigoBruto), '_');

        $normalizados = [
            'codigo' => $codigo,
            'descripcion' => isset($datos['descripcion']) || isset($datos['description'])
                ? trim((string) ($datos['descripcion'] ?? $datos['description'] ?? ''))
                : null,
            'permisos' => array_values(array_unique(array_map('strval', (array) ($datos['permisos'] ?? $datos['permissions'] ?? [])))),
        ];

        $validados = Validator::make($normalizados, [
            'codigo' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9_]+$/'],
            'descripcion' => ['nullable', 'string', 'max:200'],
            'permisos' => ['present', 'array'],
            'permisos.*' => ['string', 'max:100'],
        ])->validate();

        if (DB::table('roles')->where('codigo', $validados['codigo'])->exists()) {
            throw ValidationException::withMessages([
                'codigo' => 'Ya existe un rol registrado con ese código.',
                'name' => 'Ya existe un rol registrado con ese código.',
            ]);
        }

        $mapaPermisos = DB::table('permisos')
            ->whereIn('codigo', $validados['permisos'])
            ->pluck('id', 'codigo');

        if ($mapaPermisos->count() !== count($validados['permisos'])) {
            throw ValidationException::withMessages([
                'permissions' => 'Uno o más permisos seleccionados no existen en la matriz oficial.',
            ]);
        }

        if (! $actor->esAdministrador()) {
            $noAutorizados = array_diff($validados['permisos'], $actor->permisos);
            if ($noAutorizados !== []) {
                abort(403, 'No puedes asignar permisos que no posees.');
            }
        }

        return DB::transaction(function () use ($actor, $validados, $mapaPermisos): int {
            $rolId = (int) DB::table('roles')->insertGetId([
                'codigo' => $validados['codigo'],
                'descripcion' => $validados['descripcion'] !== '' ? $validados['descripcion'] : null,
                'activo' => 1,
            ]);

            foreach ($mapaPermisos as $permisoId) {
                DB::table('roles_permisos')->insert([
                    'rol_id' => $rolId,
                    'permiso_id' => (int) $permisoId,
                ]);
            }

            $this->auditoria->registrar($actor->usuarioId, 'rol.creado', 'roles', $rolId, [
                'codigo' => $validados['codigo'],
                'permisos_despues' => array_values($validados['permisos']),
            ]);

            return $rolId;
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizarRol(Actor $actor, array $datos): void
    {
        $this->exigirPermiso($actor);

        $rolId = (int) ($datos['id'] ?? 0);
        $rol = DB::table('roles')->where('id', $rolId)->first(['id', 'codigo', 'descripcion', 'activo']);
        abort_if($rol === null, 404, 'El rol indicado no existe.');

        if ($rol->codigo === Rol::Administrador->value) {
            throw ValidationException::withMessages([
                'id' => 'El rol administrador está protegido y conserva la totalidad de permisos.',
            ]);
        }

        $normalizados = [
            'descripcion' => isset($datos['descripcion']) || isset($datos['description'])
                ? trim((string) ($datos['descripcion'] ?? $datos['description'] ?? ''))
                : (string) ($rol->descripcion ?? ''),
            'activo' => array_key_exists('activo', $datos) ? (bool) $datos['activo'] : (bool) $rol->activo,
            'permisos' => array_values(array_unique(array_map('strval', (array) ($datos['permisos'] ?? $datos['permissions'] ?? [])))),
        ];

        $validados = Validator::make($normalizados, [
            'descripcion' => ['nullable', 'string', 'max:200'],
            'activo' => ['required', 'boolean'],
            'permisos' => ['present', 'array'],
            'permisos.*' => ['string', 'max:100'],
        ])->validate();

        if (! $validados['activo'] && $rol->codigo === Rol::Cliente->value) {
            throw ValidationException::withMessages([
                'activo' => 'El rol de cliente del portal no puede desactivarse.',
            ]);
        }

        $mapaPermisos = DB::table('permisos')
            ->whereIn('codigo', $validados['permisos'])
            ->pluck('id', 'codigo');

        if ($mapaPermisos->count() !== count($validados['permisos'])) {
            throw ValidationException::withMessages([
                'permissions' => 'Uno o más permisos seleccionados no existen en la matriz oficial.',
            ]);
        }

        if (! $actor->esAdministrador()) {
            $noAutorizados = array_diff($validados['permisos'], $actor->permisos);
            if ($noAutorizados !== []) {
                abort(403, 'No puedes asignar permisos que no posees.');
            }
        }

        DB::transaction(function () use ($actor, $rolId, $rol, $validados, $mapaPermisos): void {
            $permisosAntes = DB::table('roles_permisos')
                ->join('permisos', 'permisos.id', '=', 'roles_permisos.permiso_id')
                ->where('roles_permisos.rol_id', $rolId)
                ->orderBy('permisos.codigo')
                ->pluck('permisos.codigo')
                ->map(static fn (mixed $c): string => (string) $c)
                ->values()
                ->all();

            DB::table('roles')->where('id', $rolId)->update([
                'descripcion' => $validados['descripcion'] !== '' ? $validados['descripcion'] : null,
                'activo' => $validados['activo'] ? 1 : 0,
            ]);

            DB::table('roles_permisos')->where('rol_id', $rolId)->delete();
            foreach ($mapaPermisos as $permisoId) {
                DB::table('roles_permisos')->insert([
                    'rol_id' => $rolId,
                    'permiso_id' => (int) $permisoId,
                ]);
            }

            $this->identidad->olvidar();

            $this->auditoria->registrar($actor->usuarioId, 'rol.actualizado', 'roles', $rolId, [
                'codigo' => (string) $rol->codigo,
                'activo' => $validados['activo'],
                'permisos_antes' => $permisosAntes,
                'permisos_despues' => array_values($validados['permisos']),
            ]);
        });
    }

    private function exigirPermiso(Actor $actor): void
    {
        abort_unless($actor->puede(Permiso::RolesAdministrar), 403, 'No tienes permiso para administrar usuarios y roles.');
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return list<int>
     */
    private function resolverRolesIds(array $datos): array
    {
        if (! empty($datos['roles_ids']) && is_array($datos['roles_ids'])) {
            return array_values(array_unique(array_map('intval', $datos['roles_ids'])));
        }

        if (! empty($datos['rol_id']) || ! empty($datos['role_id'])) {
            return [(int) ($datos['rol_id'] ?? $datos['role_id'])];
        }

        $codigos = [];
        if (! empty($datos['roles']) && is_array($datos['roles'])) {
            $codigos = array_map('strval', $datos['roles']);
        } elseif (! empty($datos['rol']) || ! empty($datos['role_code'])) {
            $codigos = [(string) ($datos['rol'] ?? $datos['role_code'])];
        }

        if ($codigos === []) {
            return [];
        }

        return DB::table('roles')
            ->whereIn('codigo', $codigos)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    private function normalizarEstadoUsuario(string $valor): string
    {
        return match (mb_strtolower(trim($valor))) {
            'active', EstadoUsuario::Activo->value => EstadoUsuario::Activo->value,
            'blocked', EstadoUsuario::Bloqueado->value => EstadoUsuario::Bloqueado->value,
            'inactive', 'deleted', EstadoUsuario::Inactivo->value => EstadoUsuario::Inactivo->value,
            default => mb_strtolower(trim($valor)),
        };
    }

    /**
     * @param  list<string>  $codigosRolesDestino
     */
    private function protegerUltimoAdministrador(int $usuarioId, string $estadoDestino, array $codigosRolesDestino): void
    {
        $seguiraSiendoAdminActivo = $estadoDestino === EstadoUsuario::Activo->value
            && in_array(Rol::Administrador->value, $codigosRolesDestino, true);

        if ($seguiraSiendoAdminActivo) {
            return;
        }

        $eraAdmin = DB::table('usuarios_roles')
            ->join('roles', 'roles.id', '=', 'usuarios_roles.rol_id')
            ->where('usuarios_roles.usuario_id', $usuarioId)
            ->where('roles.codigo', Rol::Administrador->value)
            ->exists();

        if (! $eraAdmin) {
            return;
        }

        $otrosAdminsActivos = DB::table('usuarios')
            ->join('usuarios_roles', 'usuarios_roles.usuario_id', '=', 'usuarios.id')
            ->join('roles', 'roles.id', '=', 'usuarios_roles.rol_id')
            ->where('usuarios.id', '<>', $usuarioId)
            ->where('usuarios.estado', EstadoUsuario::Activo->value)
            ->where('roles.codigo', Rol::Administrador->value)
            ->where('roles.activo', 1)
            ->count();

        if ($otrosAdminsActivos === 0) {
            throw ValidationException::withMessages([
                'estado' => 'Debe permanecer al menos un administrador activo en el sistema.',
            ]);
        }
    }

    private function moduloPermiso(string $codigo): string
    {
        $prefijo = explode('.', $codigo)[0] ?? '';

        return match ($prefijo) {
            'catalogo' => 'Catálogo comercial',
            'pedido' => 'Pedidos',
            'reserva' => 'Reservas',
            'mesa', 'comanda' => 'Salón y mesas',
            'preparacion' => 'Cocina y barra (KDS)',
            'despacho' => 'Despacho y reparto',
            'caja' => 'Caja y conciliación',
            'atencion' => 'Atención y chatbot',
            'cliente' => 'Clientes (CRM)',
            'personal' => 'Personal y turnos',
            'reporte' => 'Indicadores e informes',
            default => 'Seguridad y configuración',
        };
    }
}
