<?php

namespace App\Services\Identidad;

use App\Services\Compartido\Auditoria;
use App\Services\Compartido\IdentidadService;
use App\Support\Desego\Domain\Canal;
use App\Support\Desego\Domain\EstadoNotificacion;
use App\Support\Desego\Domain\EstadoUsuario;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Recuperación de contraseñas sin tablas auxiliares fuera del esquema oficial: almacena únicamente
 * el hash SHA-256 del token temporal en caché y revoca sesiones activas al restablecer la clave.
 */
class RecuperacionClaveService
{
    private const VIGENCIA_MINUTOS = 30;

    public function __construct(
        private IdentidadService $identidad,
        private Auditoria $auditoria,
    ) {}

    /**
     * Procesa la solicitud de recuperación sin revelar si el correo existe.
     */
    public function solicitarEnlace(string $correo): string
    {
        $correoNormalizado = mb_strtolower(trim($correo));
        $mensajeNeutral = 'Si el correo está registrado, enviaremos un enlace temporal para restablecer tu contraseña.';

        $usuario = DB::table('usuarios')
            ->where('correo', $correoNormalizado)
            ->where('estado', EstadoUsuario::Activo->value)
            ->first(['id', 'correo']);

        if ($usuario === null) {
            return $mensajeNeutral;
        }

        $tokenPlano = $this->emitirTokenParaUsuario((int) $usuario->id, (string) $usuario->correo);
        $clienteId = DB::table('clientes')->where('usuario_id', $usuario->id)->value('id');
        $ahora = now()->utc();

        $notificacionId = (int) DB::table('notificaciones')->insertGetId([
            'cliente_id' => $clienteId !== null ? (int) $clienteId : null,
            'reserva_id' => null,
            'pedido_id' => null,
            'canal' => Canal::Web->value,
            'tipo' => 'recuperacion_clave',
            'estado' => EstadoNotificacion::Pendiente->value,
            'programada_en' => $ahora,
            'destinatario' => (string) $usuario->correo,
            'referencia_proveedor' => null,
            'ultimo_error' => null,
            'enviada_en' => null,
        ]);

        try {
            $enlace = url('/restablecer-contrasena?token='.$tokenPlano);
            Mail::raw(
                "Hola,\n\nUsa el siguiente enlace válido por 30 minutos para restablecer tu contraseña en DESEGO:\n{$enlace}\n\nSi no solicitaste este cambio, ignora este correo.",
                static function ($mensaje) use ($usuario): void {
                    $mensaje->to((string) $usuario->correo)->subject('DESEGO · Restablecimiento de contraseña');
                },
            );
            DB::table('notificaciones')->where('id', $notificacionId)->update([
                'estado' => EstadoNotificacion::Enviada->value,
                'enviada_en' => now()->utc(),
            ]);
        } catch (\Throwable $excepcion) {
            DB::table('notificaciones')->where('id', $notificacionId)->update([
                'estado' => EstadoNotificacion::Fallida->value,
                'ultimo_error' => mb_substr($excepcion->getMessage(), 0, 300),
            ]);
        }

        $this->auditoria->registrar((int) $usuario->id, 'auth.recuperacion_solicitada', 'usuarios', (int) $usuario->id);

        return $mensajeNeutral;
    }

    /**
     * Emite un token hexadecimal de 64 caracteres almacenando solo su hash SHA-256 en caché.
     */
    public function emitirTokenParaUsuario(int $usuarioId, string $correo): string
    {
        $clavePrevio = "desego:identidad:reset_usuario:{$usuarioId}";
        $hashPrevio = Cache::pull($clavePrevio);
        if (is_string($hashPrevio) && $hashPrevio !== '') {
            Cache::forget("desego:identidad:reset_token:{$hashPrevio}");
        }

        $tokenPlano = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $tokenPlano);
        $expiraEn = now()->addMinutes(self::VIGENCIA_MINUTOS);

        Cache::put("desego:identidad:reset_token:{$tokenHash}", [
            'usuario_id' => $usuarioId,
            'correo' => mb_strtolower(trim($correo)),
        ], $expiraEn);
        Cache::put($clavePrevio, $tokenHash, $expiraEn);

        return $tokenPlano;
    }

    /**
     * Consume el token temporal, actualiza `usuarios.clave_hash` y revoca sesiones activas.
     */
    public function restablecerClave(string $tokenPlano, string $nuevaClave): void
    {
        $tokenLimpio = strtolower(trim($tokenPlano));
        if (preg_match('/\A[a-f0-9]{64}\z/', $tokenLimpio) !== 1) {
            throw ValidationException::withMessages([
                'token' => 'El enlace de recuperación no es válido o ha expirado.',
            ]);
        }

        $tokenHash = hash('sha256', $tokenLimpio);
        $datos = Cache::pull("desego:identidad:reset_token:{$tokenHash}");

        if (! is_array($datos) || empty($datos['usuario_id'])) {
            throw ValidationException::withMessages([
                'token' => 'El enlace de recuperación no es válido o ha expirado.',
            ]);
        }

        $usuarioId = (int) $datos['usuario_id'];
        Cache::forget("desego:identidad:reset_usuario:{$usuarioId}");

        $usuario = DB::table('usuarios')
            ->where('id', $usuarioId)
            ->where('estado', EstadoUsuario::Activo->value)
            ->first(['id']);

        if ($usuario === null) {
            throw ValidationException::withMessages([
                'token' => 'La cuenta asociada no se encuentra disponible.',
            ]);
        }

        DB::transaction(function () use ($usuarioId, $nuevaClave): void {
            DB::table('usuarios')->where('id', $usuarioId)->update([
                'clave_hash' => Hash::make($nuevaClave),
            ]);

            $this->identidad->revocarSesionesUsuario($usuarioId);
            $this->auditoria->registrar($usuarioId, 'auth.recuperacion_completada', 'usuarios', $usuarioId);
        });
    }
}
