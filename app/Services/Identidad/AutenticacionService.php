<?php

namespace App\Services\Identidad;

use App\Services\Compartido\Auditoria;
use App\Services\Compartido\IdentidadService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Canal;
use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\Rol;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Casos de uso de autenticación web y API móvil (`/api/v1/auth/*`), registro de clientes,
 * segregación de superficies por rol y bloqueo proporcional frente a fuerza bruta en caché.
 */
class AutenticacionService
{
    public const UMBRAL_BLOQUEO = 5;

    public const BASE_BLOQUEO_SEGUNDOS = 60;

    public const MAX_BLOQUEO_SEGUNDOS = 1800;

    private const VENTANA_FALLOS_SEGUNDOS = 1800;

    private const VIGENCIA_TOKEN_DIAS = 14;

    /**
     * Hash bcrypt constante para mitigar enumeración temporal cuando el correo no existe.
     */
    private const HASH_TIEMPO_CONSTANTE = '$2y$12$8uV5Z3M1j7t9w6q4K2m8OeL0xH4yR9pB2nD6vF1cT8sW3gJ5kL7aC';

    public function __construct(
        private IdentidadService $identidad,
        private Auditoria $auditoria,
    ) {}

    public function intentosFallidos(string $correo, string $ip): int
    {
        return (int) Cache::get($this->claveFallos($correo, $ip), 0);
    }

    public function segundosBloqueoRestantes(string $correo, string $ip): int
    {
        $bloqueadoHasta = Cache::get($this->claveBloqueo($correo, $ip));
        if (! is_numeric($bloqueadoHasta)) {
            return 0;
        }

        return max(0, (int) $bloqueadoHasta - now()->utc()->getTimestamp());
    }

    /**
     * Inicia sesión en la web separando estrictamente el acceso de clientes (`/ingresar`) y el del personal (`/admin`).
     */
    public function iniciarSesionWeb(Request $peticion, string $correo, string $clave, bool $accesoPersonal): Actor
    {
        $ip = (string) ($peticion->ip() ?? '127.0.0.1');
        try {
            $usuarioId = $this->verificarCredenciales($correo, $clave, $ip);
        } catch (HttpException $excepcion) {
            throw ValidationException::withMessages([
                'email' => $excepcion->getMessage(),
            ]);
        }

        $actor = $this->identidad->cargarActor($usuarioId);

        if ($actor === null) {
            throw ValidationException::withMessages([
                'email' => 'La cuenta no dispone de un perfil activo.',
            ]);
        }

        if ($accesoPersonal && (! $actor->esPersonal() || $actor->permisos === [])) {
            $this->auditoria->registrar($usuarioId, 'auth.login_canal_denegado', 'usuarios', $usuarioId, [
                'canal' => 'web_personal',
                'roles' => $actor->roles,
            ]);

            throw ValidationException::withMessages([
                'email' => 'Esta cuenta no tiene acceso al panel del equipo. Ingresa desde el acceso de clientes.',
            ]);
        }

        if (! $accesoPersonal && $actor->esPersonal() && ! $actor->tieneRol(Rol::Cliente)) {
            $this->auditoria->registrar($usuarioId, 'auth.login_canal_denegado', 'usuarios', $usuarioId, [
                'canal' => 'web_cliente',
                'roles' => $actor->roles,
            ]);

            throw ValidationException::withMessages([
                'email' => 'Esta cuenta pertenece al equipo DESEGO. Ingresa desde el acceso del personal.',
            ]);
        }

        DB::table('usuarios')->where('id', $usuarioId)->update([
            'ultimo_acceso_en' => now()->utc(),
        ]);

        $actorSesion = $this->identidad->establecerSesionWeb($peticion, $usuarioId) ?? $actor;

        $this->auditoria->registrar($usuarioId, 'auth.login_web', 'usuarios', $usuarioId, [
            'perfil' => $accesoPersonal ? 'personal' : 'cliente',
        ]);

        return $actorSesion;
    }

    /**
     * Registra una nueva cuenta de cliente en `usuarios`, `usuarios_roles` y `clientes`.
     *
     * @param  array<string, mixed>  $datos
     */
    public function registrarCliente(Request $peticion, array $datos): Actor
    {
        $normalizados = [
            'nombre' => trim((string) ($datos['nombre'] ?? $datos['name'] ?? '')),
            'correo' => mb_strtolower(trim((string) ($datos['correo'] ?? $datos['email'] ?? ''))),
            'clave' => (string) ($datos['clave'] ?? $datos['password'] ?? ''),
            'clave_confirmation' => (string) ($datos['clave_confirmation'] ?? $datos['password_confirmation'] ?? $datos['clave'] ?? $datos['password'] ?? ''),
            'telefono' => isset($datos['telefono']) || isset($datos['phone'])
                ? trim((string) ($datos['telefono'] ?? $datos['phone'] ?? ''))
                : null,
        ];

        $validador = Validator::make($normalizados, [
            'nombre' => ['required', 'string', 'min:3', 'max:160'],
            'correo' => ['required', 'email', 'max:254'],
            'clave' => ['required', 'string', 'min:10', 'max:4096', 'confirmed'],
            'telefono' => ['nullable', 'string', 'max:30'],
        ], [
            'correo.email' => 'Ingresa un correo electrónico válido.',
            'clave.min' => 'La contraseña debe tener al menos 10 caracteres.',
            'clave.confirmed' => 'La confirmación de la contraseña no coincide.',
        ]);

        $validados = $validador->validate();

        if (DB::table('usuarios')->where('correo', $validados['correo'])->exists()) {
            throw ValidationException::withMessages([
                'email' => 'Ya existe una cuenta registrada con este correo electrónico.',
                'correo' => 'Ya existe una cuenta registrada con este correo electrónico.',
            ]);
        }

        $usuarioId = DB::transaction(function () use ($validados): int {
            $ahora = now()->utc();
            $rolClienteId = DB::table('roles')->where('codigo', Rol::Cliente->value)->value('id');
            if ($rolClienteId === null) {
                $rolClienteId = DB::table('roles')->insertGetId([
                    'codigo' => Rol::Cliente->value,
                    'descripcion' => 'Cliente de la tienda virtual, la aplicación y el QR de mesa.',
                    'activo' => 1,
                ]);
            }

            $nuevoUsuarioId = (int) DB::table('usuarios')->insertGetId([
                'correo' => $validados['correo'],
                'clave_hash' => Hash::make($validados['clave']),
                'estado' => EstadoUsuario::Activo->value,
                'creado_en' => $ahora,
                'ultimo_acceso_en' => $ahora,
            ]);

            DB::table('usuarios_roles')->insert([
                'usuario_id' => $nuevoUsuarioId,
                'rol_id' => (int) $rolClienteId,
                'asignado_en' => $ahora,
            ]);

            $telefono = ($validados['telefono'] ?? '') !== '' ? $validados['telefono'] : null;
            $fichaExistente = DB::table('clientes')
                ->whereNull('usuario_id')
                ->where('correo', $validados['correo'])
                ->first(['id']);

            if ($fichaExistente !== null) {
                DB::table('clientes')->where('id', $fichaExistente->id)->update([
                    'usuario_id' => $nuevoUsuarioId,
                    'nombre' => $validados['nombre'],
                    'telefono' => $telefono ?? DB::table('clientes')->where('id', $fichaExistente->id)->value('telefono'),
                    'estado' => EstadoUsuario::Activo->value,
                ]);
            } else {
                DB::table('clientes')->insert([
                    'usuario_id' => $nuevoUsuarioId,
                    'nombre' => $validados['nombre'],
                    'telefono' => $telefono,
                    'correo' => $validados['correo'],
                    'creado_en' => $ahora,
                    'canal_contacto_preferido' => Canal::Web->value,
                    'preferencias_declaradas' => null,
                    'estado' => EstadoUsuario::Activo->value,
                ]);
            }

            $this->auditoria->registrar($nuevoUsuarioId, 'auth.registro_cliente', 'usuarios', $nuevoUsuarioId, [
                'correo' => $validados['correo'],
            ]);

            return $nuevoUsuarioId;
        });

        $actor = $this->identidad->establecerSesionWeb($peticion, $usuarioId) ?? $this->identidad->cargarActor($usuarioId);
        abort_if($actor === null, 500, 'No se pudo inicializar la cuenta registrada.');

        return $actor;
    }

    /**
     * Inicia sesión mediante `/api/v1/auth/login` emitiendo un token opaco en `sesiones_acceso`.
     * Según especificación §52.1, Flutter solo habilita los perfiles `cliente` y `mozo`.
     *
     * @param  array<string, mixed>  $datos
     * @return array{token: string, sesion_id: int, expira_en: CarbonImmutable, actor: Actor}
     */
    public function iniciarSesionApi(Request $peticion, array $datos): array
    {
        $normalizados = [
            'correo' => mb_strtolower(trim((string) ($datos['correo'] ?? $datos['email'] ?? ''))),
            'clave' => (string) ($datos['clave'] ?? $datos['password'] ?? ''),
        ];

        $validados = Validator::make($normalizados, [
            'correo' => ['required', 'email', 'max:254'],
            'clave' => ['required', 'string', 'max:4096'],
        ])->validate();

        $ip = (string) ($peticion->ip() ?? '127.0.0.1');
        $usuarioId = $this->verificarCredenciales($validados['correo'], $validados['clave'], $ip);
        $actor = $this->identidad->cargarActor($usuarioId);

        if ($actor === null) {
            throw new HttpException(403, 'La cuenta no dispone de un perfil activo.');
        }

        $esPerfilMovilPermitido = ($actor->tieneRol(Rol::Cliente) || $actor->tieneRol(Rol::Mozo))
            && ! $actor->tieneRol(Rol::Administrador);

        if (! $esPerfilMovilPermitido) {
            $this->auditoria->registrar($usuarioId, 'auth.login_api_rol_denegado', 'usuarios', $usuarioId, [
                'roles' => $actor->roles,
            ]);

            throw new HttpException(403, 'La aplicación móvil está habilitada únicamente para perfiles de cliente y mozo.');
        }

        $tokenPlano = bin2hex(random_bytes(32));
        $ahora = CarbonImmutable::now('UTC');
        $expiraEn = $ahora->addDays(self::VIGENCIA_TOKEN_DIAS);

        $sesionId = DB::transaction(function () use ($usuarioId, $tokenPlano, $ahora, $expiraEn, $actor): int {
            $id = (int) DB::table('sesiones_acceso')->insertGetId([
                'usuario_id' => $usuarioId,
                'token_hash' => hash('sha256', $tokenPlano),
                'inicia_en' => $ahora,
                'expira_en' => $expiraEn,
                'revocada_en' => null,
            ]);

            DB::table('usuarios')->where('id', $usuarioId)->update([
                'ultimo_acceso_en' => $ahora,
            ]);

            $this->auditoria->registrar($usuarioId, 'auth.login_api', 'sesiones_acceso', $id, [
                'roles' => $actor->roles,
            ]);

            return $id;
        });

        return [
            'token' => $tokenPlano,
            'sesion_id' => $sesionId,
            'expira_en' => $expiraEn,
            'actor' => $actor,
        ];
    }

    /**
     * Revoca el token opaco actual en `sesiones_acceso`.
     */
    public function cerrarSesionApi(Request $peticion): void
    {
        $actor = $this->identidad->actor($peticion);
        $token = (string) ($peticion->bearerToken() ?? '');

        if ($actor === null || $token === '') {
            throw new HttpException(401, 'Debes iniciar sesión para continuar.');
        }

        $sesionId = $this->identidad->revocarTokenBearer($token);
        if ($sesionId === null) {
            throw new HttpException(401, 'La sesión indicada ya no se encuentra vigente.');
        }

        $this->auditoria->registrar($actor->usuarioId, 'auth.logout_api', 'sesiones_acceso', $sesionId, [
            'usuario_id' => $actor->usuarioId,
        ]);
    }

    public function cerrarSesionWeb(Request $peticion): ?Actor
    {
        $actor = $this->identidad->actor($peticion);
        $this->identidad->cerrarSesionWeb($peticion);

        if ($actor !== null) {
            $this->auditoria->registrar($actor->usuarioId, 'auth.logout_web', 'usuarios', $actor->usuarioId);
        }

        return $actor;
    }

    /**
     * Verifica correo y contraseña aplicando bloqueo proporcional exponencial en Cache por cuenta + IP.
     */
    public function verificarCredenciales(string $correo, string $clave, string $ip): int
    {
        if (! Schema::hasTable('usuarios')) {
            throw ValidationException::withMessages([
                'email' => 'La base de datos de Desego aún no está inicializada. Configura MySQL 8.4 y aplica las migraciones del proyecto.',
            ]);
        }

        $correoNormalizado = mb_strtolower(trim($correo));
        $restante = $this->segundosBloqueoRestantes($correoNormalizado, $ip);

        if ($restante > 0) {
            $usuarioBloqueadoId = DB::table('usuarios')->where('correo', $correoNormalizado)->value('id');
            $this->auditoria->registrar(
                $usuarioBloqueadoId !== null ? (int) $usuarioBloqueadoId : null,
                'auth.login_bloqueado',
                'usuarios',
                $usuarioBloqueadoId !== null ? (int) $usuarioBloqueadoId : null,
                ['reintentar_en_segundos' => $restante],
            );

            throw new HttpException(
                429,
                "Demasiados intentos fallidos. Intenta nuevamente en {$restante} segundos.",
                headers: ['Retry-After' => (string) $restante],
            );
        }

        $usuario = DB::table('usuarios')
            ->where('correo', $correoNormalizado)
            ->first(['id', 'clave_hash', 'estado']);

        $hashObjetivo = $usuario !== null ? (string) $usuario->clave_hash : self::HASH_TIEMPO_CONSTANTE;
        $claveValida = Hash::check($clave, $hashObjetivo);

        if ($usuario === null || ! $claveValida) {
            $fallos = $this->registrarIntentoFallido($correoNormalizado, $ip);
            $this->auditoria->registrar(
                $usuario !== null ? (int) $usuario->id : null,
                'auth.login_fallido',
                'usuarios',
                $usuario !== null ? (int) $usuario->id : null,
                ['intentos_fallidos' => $fallos],
            );

            throw new HttpException(401, 'Las credenciales proporcionadas no son válidas.');
        }

        if ($usuario->estado !== EstadoUsuario::Activo->value) {
            $this->auditoria->registrar((int) $usuario->id, 'auth.login_estado_denegado', 'usuarios', (int) $usuario->id, [
                'estado' => (string) $usuario->estado,
            ]);

            throw new HttpException(403, 'La cuenta de usuario no se encuentra activa.');
        }

        $this->limpiarIntentosFallidos($correoNormalizado, $ip);

        return (int) $usuario->id;
    }

    private function registrarIntentoFallido(string $correo, string $ip): int
    {
        $claveFallos = $this->claveFallos($correo, $ip);
        $fallos = ((int) Cache::get($claveFallos, 0)) + 1;
        Cache::put($claveFallos, $fallos, self::VENTANA_FALLOS_SEGUNDOS);

        if ($fallos >= self::UMBRAL_BLOQUEO) {
            $exponente = min(6, $fallos - self::UMBRAL_BLOQUEO);
            $duracionSegundos = min(self::MAX_BLOQUEO_SEGUNDOS, self::BASE_BLOQUEO_SEGUNDOS * (2 ** $exponente));
            $bloqueadoHasta = now()->utc()->getTimestamp() + $duracionSegundos;
            Cache::put($this->claveBloqueo($correo, $ip), $bloqueadoHasta, $duracionSegundos);
        }

        return $fallos;
    }

    private function limpiarIntentosFallidos(string $correo, string $ip): void
    {
        Cache::forget($this->claveFallos($correo, $ip));
        Cache::forget($this->claveBloqueo($correo, $ip));
    }

    private function claveFallos(string $correo, string $ip): string
    {
        return 'desego:identidad:fallos:'.hash('sha256', mb_strtolower(trim($correo)).'|'.$ip);
    }

    private function claveBloqueo(string $correo, string $ip): string
    {
        return 'desego:identidad:bloqueo:'.hash('sha256', mb_strtolower(trim($correo)).'|'.$ip);
    }
}
