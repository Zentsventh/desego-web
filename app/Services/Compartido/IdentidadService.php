<?php

namespace App\Services\Compartido;

use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\Rol;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Resuelve el {@see Actor} de la petición actual: sesión web (clave `usuario_id`) o token opaco
 * `Authorization: Bearer` verificado contra `sesiones_acceso.token_hash`. Roles y permisos se leen
 * siempre del servidor; el cliente nunca los declara.
 */
class IdentidadService
{
    public const CLAVE_SESION = 'usuario_id';

    private ?Actor $actorEnCache = null;

    private bool $resuelto = false;

    private ?Request $peticionEnCache = null;

    public function actor(?Request $peticion = null): ?Actor
    {
        $peticionActual = $peticion ?? request();
        if ($this->resuelto && $this->peticionEnCache === $peticionActual) {
            return $this->actorEnCache;
        }

        $usuarioId = $peticionActual->bearerToken() !== null
            ? $this->usuarioIdDesdeToken($peticionActual)
            : $this->usuarioIdDesdeSesion($peticionActual);
        $actor = $usuarioId !== null ? $this->cargarActor($usuarioId) : null;

        if ($peticion === null || $peticionActual === request()) {
            $this->actorEnCache = $actor;
            $this->resuelto = true;
            $this->peticionEnCache = $peticionActual;
        }

        return $actor;
    }

    /**
     * Descarta el actor en caché (por ejemplo tras iniciar o cerrar sesión, o cambiar permisos).
     */
    public function olvidar(): void
    {
        $this->actorEnCache = null;
        $this->resuelto = false;
        $this->peticionEnCache = null;
    }

    public function cargarActor(int $usuarioId): ?Actor
    {
        if (! Schema::hasTable('usuarios')) {
            return null;
        }

        $usuario = DB::table('usuarios')
            ->where('id', $usuarioId)
            ->where('estado', EstadoUsuario::Activo->value)
            ->first(['id', 'correo']);
        if ($usuario === null) {
            return null;
        }

        $roles = DB::table('usuarios_roles')
            ->join('roles', 'roles.id', '=', 'usuarios_roles.rol_id')
            ->where('usuarios_roles.usuario_id', $usuarioId)
            ->where('roles.activo', 1)
            ->pluck('roles.codigo')
            ->all();

        $permisos = DB::table('usuarios_roles')
            ->join('roles', 'roles.id', '=', 'usuarios_roles.rol_id')
            ->join('roles_permisos', 'roles_permisos.rol_id', '=', 'roles.id')
            ->join('permisos', 'permisos.id', '=', 'roles_permisos.permiso_id')
            ->where('usuarios_roles.usuario_id', $usuarioId)
            ->where('roles.activo', 1)
            ->distinct()
            ->pluck('permisos.codigo')
            ->all();

        $cliente = DB::table('clientes')
            ->where('usuario_id', $usuarioId)
            ->where('estado', EstadoUsuario::Activo->value)
            ->first(['id', 'nombre']);

        $empleado = DB::table('empleados')
            ->where('usuario_id', $usuarioId)
            ->where('estado', EstadoUsuario::Activo->value)
            ->first(['id', 'nombre']);

        return new Actor(
            usuarioId: (int) $usuario->id,
            correo: (string) $usuario->correo,
            nombre: (string) ($empleado->nombre ?? $cliente->nombre ?? $usuario->correo),
            roles: array_values($roles),
            permisos: array_values($permisos),
            clienteId: $cliente !== null ? (int) $cliente->id : null,
            empleadoId: $empleado !== null ? (int) $empleado->id : null,
        );
    }

    /**
     * Establece una sesión web autenticada regenerando el identificador de sesión.
     */
    public function establecerSesionWeb(Request $peticion, int $usuarioId): ?Actor
    {
        if ($peticion->hasSession()) {
            $hash = DB::table('usuarios')->where('id', $usuarioId)->value('clave_hash');
            abort_unless(is_string($hash), 401);
            $peticion->session()->regenerate();
            $peticion->session()->put(self::CLAVE_SESION, $usuarioId);
            $peticion->session()->put('credencial_firma', hash_hmac('sha256', $hash, (string) config('app.key')));
        }

        $this->olvidar();

        return $this->actor($peticion);
    }

    /**
     * Cierra e invalida la sesión web actual y regenera el token CSRF.
     */
    public function cerrarSesionWeb(Request $peticion): void
    {
        if ($peticion->hasSession()) {
            $peticion->session()->forget(self::CLAVE_SESION);
            $peticion->session()->invalidate();
            $peticion->session()->regenerateToken();
        }

        $this->olvidar();
    }

    /**
     * Revoca todas las sesiones con token opaco vigentes de un usuario respetando `ck_sesiones_acceso_2`.
     */
    public function revocarSesionesUsuario(int $usuarioId): int
    {
        $ahora = now()->utc();
        $sesiones = DB::table('sesiones_acceso')
            ->where('usuario_id', $usuarioId)
            ->whereNull('revocada_en')
            ->get(['id', 'inicia_en']);

        $revocadas = 0;
        foreach ($sesiones as $sesion) {
            $iniciaEn = CarbonImmutable::parse((string) $sesion->inicia_en, 'UTC');
            $instanteRevocacion = $ahora->greaterThanOrEqualTo($iniciaEn) ? $ahora : $iniciaEn;
            $revocadas += DB::table('sesiones_acceso')
                ->where('id', $sesion->id)
                ->whereNull('revocada_en')
                ->update(['revocada_en' => $instanteRevocacion]);
        }

        $this->olvidar();

        return $revocadas;
    }

    /**
     * Revoca únicamente la sesión asociada al token opaco enviado.
     */
    public function revocarTokenBearer(string $tokenPlano): ?int
    {
        if ($tokenPlano === '') {
            return null;
        }

        $ahora = now()->utc();
        $sesion = DB::table('sesiones_acceso')
            ->where('token_hash', hash('sha256', $tokenPlano))
            ->whereNull('revocada_en')
            ->first(['id', 'inicia_en']);

        if ($sesion === null) {
            return null;
        }

        $iniciaEn = CarbonImmutable::parse((string) $sesion->inicia_en, 'UTC');
        $instanteRevocacion = $ahora->greaterThanOrEqualTo($iniciaEn) ? $ahora : $iniciaEn;

        DB::table('sesiones_acceso')
            ->where('id', $sesion->id)
            ->update(['revocada_en' => $instanteRevocacion]);

        $this->olvidar();

        return (int) $sesion->id;
    }

    /**
     * Construye el arreglo compartido en `auth.user` para páginas Inertia, manteniendo los atributos
     * canónicos del dominio junto con los alias compatibles de las vistas React.
     *
     * @return array{
     *     id: int,
     *     correo: string,
     *     nombre: string,
     *     roles: list<string>,
     *     permisos: list<string>,
     *     cliente_id: ?int,
     *     empleado_id: ?int,
     *     name: string,
     *     email: string,
     *     role_code: string,
     *     role_name: string,
     *     permissions: list<string>
     * }
     */
    public function formatearUsuarioInertia(Actor $actor): array
    {
        if (in_array(Rol::Administrador->value, $actor->roles, true)) {
            $roleCode = 'admin';
            $codigoPrincipal = Rol::Administrador->value;
        } elseif ($actor->roles === [Rol::Cliente->value]) {
            $roleCode = 'customer';
            $codigoPrincipal = Rol::Cliente->value;
        } else {
            $roleCode = $actor->roles[0] ?? 'customer';
            $codigoPrincipal = $actor->roles[0] ?? Rol::Cliente->value;
        }

        return [
            ...$actor->aArreglo(),
            'name' => $actor->nombre,
            'email' => $actor->correo,
            'role_code' => $roleCode,
            'role_name' => self::nombreRol($codigoPrincipal),
            'permissions' => $actor->permisos,
        ];
    }

    public static function nombreRol(string $codigo): string
    {
        return match ($codigo) {
            Rol::Administrador->value, 'admin' => 'Administrador',
            Rol::Cliente->value, 'customer' => 'Cliente',
            Rol::Mozo->value => 'Mozo',
            Rol::Recepcion->value => 'Recepción',
            Rol::CocinaBarra->value => 'Cocina y barra',
            Rol::Caja->value => 'Caja',
            Rol::Despacho->value => 'Despacho',
            Rol::Limpieza->value => 'Limpieza',
            Rol::AgenteAtencion->value => 'Agente de atención',
            Rol::ResponsablePersonal->value => 'Responsable de personal',
            default => ucfirst(str_replace('_', ' ', $codigo)),
        };
    }

    private function usuarioIdDesdeSesion(Request $peticion): ?int
    {
        if (! $peticion->hasSession()) {
            return null;
        }
        $valor = filter_var($peticion->session()->get(self::CLAVE_SESION), FILTER_VALIDATE_INT);
        if ($valor === false || $valor <= 0) {
            return null;
        }
        $hash = DB::table('usuarios')->where('id', $valor)->value('clave_hash');
        $firma = $peticion->session()->get('credencial_firma');
        if (! is_string($hash) || ! is_string($firma) || ! hash_equals(hash_hmac('sha256', $hash, (string) config('app.key')), $firma)) {
            $peticion->session()->forget([self::CLAVE_SESION, 'credencial_firma']);

            return null;
        }

        return (int) $valor;
    }

    private function usuarioIdDesdeToken(Request $peticion): ?int
    {
        $token = $peticion->bearerToken();
        if ($token === null || $token === '') {
            return null;
        }
        $ahora = now()->utc();
        $usuarioId = DB::table('sesiones_acceso')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('revocada_en')
            ->where('inicia_en', '<=', $ahora)
            ->where('expira_en', '>', $ahora)
            ->value('usuario_id');

        return $usuarioId !== null ? (int) $usuarioId : null;
    }
}
