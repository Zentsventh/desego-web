<?php

namespace App\Services\Integraciones;

use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Auditoria;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Canal;
use App\Support\Desego\Domain\EstadoNotificacion;
use App\Support\Desego\Domain\Permiso;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Cola persistente de notificaciones transaccionales y operativas sobre la tabla `notificaciones` (M14).
 */
class NotificacionColaService
{
    public function __construct(private Auditoria $auditoria) {}

    /**
     * Encola una notificación pendiente en la tabla `notificaciones`.
     *
     * @param  array{
     *     cliente_id?: ?int,
     *     reserva_id?: ?int,
     *     pedido_id?: ?int,
     *     canal?: string,
     *     tipo: string,
     *     programada_en?: DateTimeInterface|string|null,
     *     destinatario?: ?string
     * }  $datos
     */
    public function encolar(array $datos, ?string $mensaje = null, ?string $asunto = null): int
    {
        $ahoraUtc = now()->utc();
        $programadaEn = $datos['programada_en'] ?? $ahoraUtc;
        $destinatario = isset($datos['destinatario']) && trim((string) $datos['destinatario']) !== ''
            ? mb_substr(trim((string) $datos['destinatario']), 0, 254)
            : null;

        $notificacionId = (int) DB::table('notificaciones')->insertGetId([
            'cliente_id' => $datos['cliente_id'] ?? null,
            'reserva_id' => $datos['reserva_id'] ?? null,
            'pedido_id' => $datos['pedido_id'] ?? null,
            'canal' => mb_substr((string) ($datos['canal'] ?? Canal::Web->value), 0, 24),
            'tipo' => mb_substr((string) $datos['tipo'], 0, 60),
            'estado' => EstadoNotificacion::Pendiente->value,
            'programada_en' => $programadaEn,
            'destinatario' => $destinatario,
            'referencia_proveedor' => null,
            'ultimo_error' => null,
            'enviada_en' => null,
        ]);

        if ($mensaje !== null || $asunto !== null) {
            Cache::put($this->claveCacheContenido($notificacionId), [
                'asunto' => $asunto,
                'mensaje' => $mensaje,
            ], now()->addDays(3));
        }

        return $notificacionId;
    }

    /**
     * Procesa las notificaciones pendientes vencidas fuera de transacciones SQL abiertas durante red.
     *
     * @return array{procesadas: int, enviadas: int, fallidas: int}
     */
    public function procesarPendientes(int $limite = 50): array
    {
        $ahoraUtc = now()->utc();
        $pendientes = DB::table('notificaciones')
            ->where('estado', EstadoNotificacion::Pendiente->value)
            ->where(function ($consulta) use ($ahoraUtc): void {
                $consulta->whereNull('programada_en')
                    ->orWhere('programada_en', '<=', $ahoraUtc);
            })
            ->orderBy('id')
            ->limit(max(1, min(200, $limite)))
            ->get();

        $procesadas = 0;
        $enviadas = 0;
        $fallidas = 0;

        foreach ($pendientes as $notificacion) {
            $bloqueo = Cache::lock('desego:notificacion:despacho:'.(int) $notificacion->id, 30);
            if (! $bloqueo->get()) {
                continue;
            }

            try {
                $actual = DB::table('notificaciones')
                    ->where('id', (int) $notificacion->id)
                    ->where('estado', EstadoNotificacion::Pendiente->value)
                    ->first();
                if ($actual === null) {
                    continue;
                }

                $procesadas++;
                $exito = $this->despacharNotificacion($actual);
                if ($exito) {
                    $enviadas++;
                } else {
                    $fallidas++;
                }
            } finally {
                $bloqueo->release();
            }
        }

        return [
            'procesadas' => $procesadas,
            'enviadas' => $enviadas,
            'fallidas' => $fallidas,
        ];
    }

    /**
     * Reintenta una notificación fallida o pendiente bajo supervisión autorizada (`Permiso::IntegracionSupervisar`).
     *
     * @return array{id: int, estado: string, referencia_proveedor: ?string, ultimo_error: ?string}
     */
    public function reintentar(int $notificacionId, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::IntegracionSupervisar), 403, 'No tienes permiso para supervisar integraciones.');

        $notificacion = DB::table('notificaciones')->where('id', $notificacionId)->first();
        abort_unless($notificacion !== null, 404, 'La notificación indicada no existe.');
        abort_if(
            $notificacion->estado === EstadoNotificacion::Enviada->value,
            409,
            'La notificación ya fue enviada con anterioridad.',
        );

        DB::table('notificaciones')->where('id', $notificacionId)->update([
            'estado' => EstadoNotificacion::Pendiente->value,
            'programada_en' => now()->utc(),
            'ultimo_error' => null,
        ]);

        $this->auditoria->registrar(
            $actor->usuarioId,
            'notificacion.reintentada',
            'notificaciones',
            $notificacionId,
            ['canal' => $notificacion->canal, 'tipo' => $notificacion->tipo],
        );

        $recargada = DB::table('notificaciones')->where('id', $notificacionId)->first();
        if ($recargada !== null) {
            $this->despacharNotificacion($recargada);
        }

        $actualizada = DB::table('notificaciones')->where('id', $notificacionId)->first();

        return [
            'id' => $notificacionId,
            'estado' => (string) ($actualizada->estado ?? EstadoNotificacion::Fallida->value),
            'referencia_proveedor' => $actualizada->referencia_proveedor ?? null,
            'ultimo_error' => $actualizada->ultimo_error ?? null,
        ];
    }

    /**
     * Lista notificaciones recientes para supervisión operativa.
     *
     * @return list<array<string, mixed>>
     */
    public function listarRecientes(int $limite = 50, ?string $estado = null): array
    {
        return DB::table('notificaciones')
            ->when(
                $estado !== null && in_array($estado, EstadoNotificacion::valores(), true),
                static fn ($q) => $q->where('estado', $estado),
            )
            ->orderByDesc('id')
            ->limit(max(1, min(200, $limite)))
            ->get()
            ->map(static fn (object $fila): array => [
                'id' => (int) $fila->id,
                'cliente_id' => $fila->cliente_id !== null ? (int) $fila->cliente_id : null,
                'reserva_id' => $fila->reserva_id !== null ? (int) $fila->reserva_id : null,
                'pedido_id' => $fila->pedido_id !== null ? (int) $fila->pedido_id : null,
                'canal' => (string) $fila->canal,
                'tipo' => (string) $fila->tipo,
                'estado' => (string) $fila->estado,
                'destinatario' => $fila->destinatario,
                'referencia_proveedor' => $fila->referencia_proveedor,
                'ultimo_error' => $fila->ultimo_error,
                'programada_en' => ApiRespuesta::fechaIso($fila->programada_en),
                'enviada_en' => ApiRespuesta::fechaIso($fila->enviada_en),
            ])
            ->values()
            ->all();
    }

    private function despacharNotificacion(object $notificacion): bool
    {
        $id = (int) $notificacion->id;
        $canal = strtolower((string) $notificacion->canal);
        $contenidoCache = Cache::get($this->claveCacheContenido($id));
        $asunto = is_array($contenidoCache) && is_string($contenidoCache['asunto'] ?? null) && $contenidoCache['asunto'] !== ''
            ? $contenidoCache['asunto']
            : 'DESEGO Cevichería · '.str_replace('_', ' ', (string) $notificacion->tipo);
        $cuerpo = is_array($contenidoCache) && is_string($contenidoCache['mensaje'] ?? null) && $contenidoCache['mensaje'] !== ''
            ? $contenidoCache['mensaje']
            : $this->construirMensajePorDefecto($notificacion);

        try {
            if ($canal === Canal::Whatsapp->value) {
                return $this->enviarPorWhatsapp($notificacion, $cuerpo);
            }

            if (in_array($canal, ['correo', 'email'], true)) {
                return $this->enviarPorCorreo($notificacion, $asunto, $cuerpo);
            }

            $destinatario = $this->resolverDestinatarioCorreo($notificacion);
            if ($destinatario !== null && filter_var($destinatario, FILTER_VALIDATE_EMAIL) !== false) {
                return $this->enviarPorCorreo($notificacion, $asunto, $cuerpo, $destinatario);
            }

            $this->marcarEnviada($id, 'interno-'.$id);

            return true;
        } catch (Throwable $excepcion) {
            $this->marcarFallida($id, $excepcion->getMessage());

            return false;
        }
    }

    private function enviarPorWhatsapp(object $notificacion, string $cuerpo): bool
    {
        $id = (int) $notificacion->id;
        $destinatario = $this->resolverDestinatarioTelefono($notificacion);
        if ($destinatario === null || $destinatario === '') {
            $this->marcarFallida($id, 'Destinatario de WhatsApp no disponible.');

            return false;
        }

        $destinatarioNormalizado = $this->normalizarTelefonoWhatsapp($destinatario);
        if ($destinatarioNormalizado === '') {
            $this->marcarFallida($id, 'Número de WhatsApp inválido.');

            return false;
        }

        $token = trim((string) (config('services.whatsapp.token') ?: config('desego.integration_environment.DESEGO_WHATSAPP_TOKEN', '')));
        if ($token === '') {
            $this->marcarFallida($id, 'Token de proveedor WhatsApp no configurado.');

            return false;
        }

        $endpoint = (string) config('services.whatsapp.endpoint', 'https://graph.facebook.com/v21.0/me/messages');
        $respuesta = Http::withToken($token)
            ->acceptJson()
            ->connectTimeout(2)
            ->timeout(6)
            ->post($endpoint, [
                'messaging_product' => 'whatsapp',
                'to' => $destinatarioNormalizado,
                'type' => 'text',
                'text' => ['body' => mb_substr($cuerpo, 0, 1500)],
            ]);

        if (! $respuesta->successful()) {
            $detalleProveedor = trim((string) ($respuesta->json('error.message') ?? ''));
            $mensajeError = 'Proveedor WhatsApp respondió HTTP '.$respuesta->status().'.';
            if ($detalleProveedor !== '') {
                $mensajeError .= ' '.$detalleProveedor;
            }
            $this->marcarFallida($id, $mensajeError);

            return false;
        }

        $referencia = (string) ($respuesta->json('messages.0.id') ?: ('wa-'.Str::uuid()));
        $this->marcarEnviada($id, $referencia);

        return true;
    }

    private function normalizarTelefonoWhatsapp(string $telefono): string
    {
        $digitos = preg_replace('/\D+/', '', $telefono) ?? '';
        if ($digitos === '') {
            return '';
        }

        if (strlen($digitos) === 9 && str_starts_with($digitos, '9')) {
            return '51'.$digitos;
        }

        return $digitos;
    }

    private function enviarPorCorreo(object $notificacion, string $asunto, string $cuerpo, ?string $correoResuelto = null): bool
    {
        $id = (int) $notificacion->id;
        $correo = $correoResuelto ?? $this->resolverDestinatarioCorreo($notificacion);
        if ($correo === null || filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
            $this->marcarFallida($id, 'Dirección de correo electrónico no válida o inexistente.');

            return false;
        }

        Mail::raw($cuerpo, static function ($mensajeCorreo) use ($correo, $asunto): void {
            $mensajeCorreo->to($correo)->subject($asunto);
        });

        $this->marcarEnviada($id, 'mail-'.Str::uuid());

        return true;
    }

    private function resolverDestinatarioTelefono(object $notificacion): ?string
    {
        if (is_string($notificacion->destinatario) && trim($notificacion->destinatario) !== '' && ! str_contains($notificacion->destinatario, '@')) {
            return trim($notificacion->destinatario);
        }

        if ($notificacion->cliente_id !== null) {
            $telefono = DB::table('clientes')->where('id', $notificacion->cliente_id)->value('telefono');

            return is_string($telefono) && trim($telefono) !== '' ? trim($telefono) : null;
        }

        return null;
    }

    private function resolverDestinatarioCorreo(object $notificacion): ?string
    {
        if (is_string($notificacion->destinatario) && filter_var(trim($notificacion->destinatario), FILTER_VALIDATE_EMAIL) !== false) {
            return trim($notificacion->destinatario);
        }

        if ($notificacion->cliente_id !== null) {
            $correo = DB::table('clientes')->where('id', $notificacion->cliente_id)->value('correo');

            return is_string($correo) && filter_var(trim($correo), FILTER_VALIDATE_EMAIL) !== false ? trim($correo) : null;
        }

        return null;
    }

    private function marcarEnviada(int $id, string $referencia): void
    {
        DB::table('notificaciones')->where('id', $id)->update([
            'estado' => EstadoNotificacion::Enviada->value,
            'referencia_proveedor' => mb_substr($referencia, 0, 160),
            'ultimo_error' => null,
            'enviada_en' => now()->utc(),
        ]);
    }

    private function marcarFallida(int $id, string $error): void
    {
        DB::table('notificaciones')->where('id', $id)->update([
            'estado' => EstadoNotificacion::Fallida->value,
            'ultimo_error' => mb_substr(trim($error), 0, 300),
        ]);
    }

    private function construirMensajePorDefecto(object $notificacion): string
    {
        $partes = ['Notificación de DESEGO Cevichería: '.str_replace('_', ' ', (string) $notificacion->tipo).'.'];
        if ($notificacion->pedido_id !== null) {
            $partes[] = 'Pedido #'.$notificacion->pedido_id.'.';
        }
        if ($notificacion->reserva_id !== null) {
            $partes[] = 'Reserva #'.$notificacion->reserva_id.'.';
        }

        return implode(' ', $partes);
    }

    private function claveCacheContenido(int $id): string
    {
        return "desego:notificacion:cuerpo:{$id}";
    }
}
