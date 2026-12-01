<?php

namespace App\Services\Integraciones;

use App\Services\Atencion\ConversacionService;
use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Auditoria;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoIntegracion;
use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Recepción autenticada, deduplicación y supervisión de eventos del webhook de WhatsApp Business (M10 + M14).
 */
class WhatsappWebhookService
{
    public const SERVICIO = 'whatsapp';

    public function __construct(
        private ConversacionService $conversaciones,
        private Auditoria $auditoria,
    ) {}

    /**
     * Verifica el desafío `hub.challenge` de suscripción del proveedor WhatsApp.
     */
    public function verificarDesafio(Request $peticion): ?string
    {
        $modo = (string) ($peticion->query('hub_mode') ?? $peticion->query('hub.mode') ?? '');
        $tokenRecibido = (string) ($peticion->query('hub_verify_token') ?? $peticion->query('hub.verify_token') ?? '');
        $desafio = (string) ($peticion->query('hub_challenge') ?? $peticion->query('hub.challenge') ?? '');

        $secretoEsperado = $this->tokenVerificacion();
        if ($modo !== 'subscribe' || $secretoEsperado === '' || $tokenRecibido === '' || ! hash_equals($secretoEsperado, $tokenRecibido)) {
            return null;
        }

        return $desafio;
    }

    /**
     * Verifica la firma HMAC-SHA256 (`X-Hub-Signature-256`) contra `DESEGO_WEBHOOK_SECRET`.
     */
    public function firmaValida(string $cuerpoCrudo, ?string $firmaCabecera): bool
    {
        $secreto = $this->secretoWebhook();
        if ($secreto === '' || $firmaCabecera === null || ! str_starts_with($firmaCabecera, 'sha256=')) {
            return false;
        }

        $esperada = 'sha256='.hash_hmac('sha256', $cuerpoCrudo, $secreto);

        return hash_equals($esperada, trim($firmaCabecera));
    }

    /**
     * Registra y procesa un webhook autenticado con deduplicación en `eventos_integracion`.
     *
     * @param  array<string, mixed>  $carga
     * @return array{
     *     evento_id: int,
     *     evento_externo: string,
     *     estado: string,
     *     duplicado: bool,
     *     conversacion_id: ?int,
     *     notificacion_id: ?int
     * }
     */
    public function procesarEvento(array $carga, string $cuerpoCrudo): array
    {
        $mensajeEntrante = $this->extraerMensajeEntrante($carga);
        $resumenHash = hash('sha256', $cuerpoCrudo);
        $eventoExterno = mb_substr(
            $mensajeEntrante['evento_externo'] ?? ('sha256:'.$resumenHash),
            0,
            170,
        );

        $registro = DB::transaction(function () use ($eventoExterno, $resumenHash): array {
            $existente = DB::table('eventos_integracion')
                ->where('servicio', self::SERVICIO)
                ->where('evento_externo', $eventoExterno)
                ->lockForUpdate()
                ->first();

            if ($existente !== null) {
                if (in_array($existente->estado, [
                    EstadoIntegracion::Procesado->value,
                    EstadoIntegracion::Duplicado->value,
                    EstadoIntegracion::Recibido->value,
                ], true)) {
                    return [
                        'duplicado' => true,
                        'evento_id' => (int) $existente->id,
                        'intentos' => (int) $existente->intentos,
                    ];
                }

                $nuevosIntentos = (int) $existente->intentos + 1;
                DB::table('eventos_integracion')->where('id', $existente->id)->update([
                    'estado' => EstadoIntegracion::Recibido->value,
                    'intentos' => $nuevosIntentos,
                    'siguiente_intento_en' => null,
                ]);

                return [
                    'duplicado' => false,
                    'evento_id' => (int) $existente->id,
                    'intentos' => $nuevosIntentos,
                ];
            }

            $eventoId = (int) DB::table('eventos_integracion')->insertGetId([
                'servicio' => self::SERVICIO,
                'evento_externo' => $eventoExterno,
                'resumen_hash' => $resumenHash,
                'estado' => EstadoIntegracion::Recibido->value,
                'intentos' => 1,
                'siguiente_intento_en' => null,
                'recibido_en' => now()->utc(),
            ]);

            return [
                'duplicado' => false,
                'evento_id' => $eventoId,
                'intentos' => 1,
            ];
        });

        $eventoId = (int) $registro['evento_id'];
        if ($registro['duplicado'] === true) {
            return [
                'evento_id' => $eventoId,
                'evento_externo' => $eventoExterno,
                'estado' => EstadoIntegracion::Duplicado->value,
                'duplicado' => true,
                'conversacion_id' => null,
                'notificacion_id' => null,
            ];
        }

        if ($mensajeEntrante !== null) {
            Cache::put($this->claveCacheCargaEvento($eventoId), $mensajeEntrante, now()->addDays(7));
        }

        return $this->ejecutarProcesamiento($eventoId, $eventoExterno, (int) $registro['intentos'], $mensajeEntrante);
    }

    /**
     * Permite reintentar un evento en estado `fallido` desde supervisión (`Permiso::IntegracionSupervisar`).
     *
     * @return array<string, mixed>
     */
    public function reintentarEvento(int $eventoId, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::IntegracionSupervisar), 403, 'No tienes permiso para supervisar integraciones.');

        $evento = DB::table('eventos_integracion')->where('id', $eventoId)->first();
        abort_unless($evento !== null, 404, 'El evento de integración no existe.');
        abort_unless($evento->estado === EstadoIntegracion::Fallido->value, 409, 'Solo se pueden reintentar eventos en estado fallido.');

        $intentos = (int) $evento->intentos + 1;
        DB::table('eventos_integracion')->where('id', $eventoId)->update([
            'estado' => EstadoIntegracion::Recibido->value,
            'intentos' => $intentos,
            'siguiente_intento_en' => null,
        ]);

        $this->auditoria->registrar(
            $actor->usuarioId,
            'integracion.evento_reintentado',
            'eventos_integracion',
            $eventoId,
            ['servicio' => $evento->servicio, 'intentos' => $intentos],
        );

        if ($evento->servicio !== self::SERVICIO) {
            DB::table('eventos_integracion')->where('id', $eventoId)->update([
                'estado' => EstadoIntegracion::Fallido->value,
            ]);
            abort(422, "El reintento automático de eventos del servicio '{$evento->servicio}' debe gestionarse desde conciliación.");
        }

        $mensajeGuardado = Cache::get($this->claveCacheCargaEvento($eventoId));
        if (! is_array($mensajeGuardado)) {
            DB::table('eventos_integracion')->where('id', $eventoId)->update([
                'estado' => EstadoIntegracion::Fallido->value,
            ]);
            abort(409, 'La carga original del evento de WhatsApp ya expiró en caché y no puede reprocesarse automáticamente.');
        }

        return $this->ejecutarProcesamiento(
            $eventoId,
            (string) ($evento->evento_externo ?? ''),
            $intentos,
            $mensajeGuardado,
        );
    }

    /**
     * Lista eventos recientes de integración para el panel de supervisión.
     *
     * @return list<array<string, mixed>>
     */
    public function listarEventosRecientes(int $limite = 50, ?string $estado = null): array
    {
        return DB::table('eventos_integracion')
            ->when(
                $estado !== null && in_array($estado, EstadoIntegracion::valores(), true),
                static fn ($q) => $q->where('estado', $estado),
            )
            ->orderByDesc('id')
            ->limit(max(1, min(200, $limite)))
            ->get()
            ->map(static fn (object $fila): array => [
                'id' => (int) $fila->id,
                'servicio' => (string) $fila->servicio,
                'evento_externo' => $fila->evento_externo,
                'estado' => (string) $fila->estado,
                'intentos' => (int) $fila->intentos,
                'siguiente_intento_en' => ApiRespuesta::fechaIso($fila->siguiente_intento_en),
                'recibido_en' => ApiRespuesta::fechaIso($fila->recibido_en),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array{evento_externo: string, id_mensaje: string, telefono: string, texto: string, nombre: ?string}|null  $mensajeEntrante
     * @return array{
     *     evento_id: int,
     *     evento_externo: string,
     *     estado: string,
     *     duplicado: bool,
     *     conversacion_id: ?int,
     *     notificacion_id: ?int
     * }
     */
    private function ejecutarProcesamiento(
        int $eventoId,
        string $eventoExterno,
        int $intentos,
        ?array $mensajeEntrante,
    ): array {
        try {
            if ($mensajeEntrante === null || $mensajeEntrante['texto'] === '' || $mensajeEntrante['telefono'] === '') {
                DB::table('eventos_integracion')->where('id', $eventoId)->update([
                    'estado' => EstadoIntegracion::Procesado->value,
                    'siguiente_intento_en' => null,
                ]);

                return [
                    'evento_id' => $eventoId,
                    'evento_externo' => $eventoExterno,
                    'estado' => EstadoIntegracion::Procesado->value,
                    'duplicado' => false,
                    'conversacion_id' => null,
                    'notificacion_id' => null,
                ];
            }

            $clienteId = $this->buscarClientePorTelefono($mensajeEntrante['telefono']);
            $resultado = $this->conversaciones->procesarMensajeWhatsapp(
                clienteId: $clienteId,
                telefono: $mensajeEntrante['telefono'],
                contenido: $mensajeEntrante['texto'],
                idExterno: $mensajeEntrante['id_mensaje'],
                nombreContacto: $mensajeEntrante['nombre'],
            );

            DB::table('eventos_integracion')->where('id', $eventoId)->update([
                'estado' => EstadoIntegracion::Procesado->value,
                'siguiente_intento_en' => null,
            ]);

            return [
                'evento_id' => $eventoId,
                'evento_externo' => $eventoExterno,
                'estado' => EstadoIntegracion::Procesado->value,
                'duplicado' => false,
                'conversacion_id' => $resultado['conversacion_id'],
                'notificacion_id' => $resultado['notificacion_id'],
            ];
        } catch (Throwable) {
            $minutosEspera = min(60, 2 ** max(1, min(6, $intentos)));
            DB::table('eventos_integracion')->where('id', $eventoId)->update([
                'estado' => EstadoIntegracion::Fallido->value,
                'siguiente_intento_en' => now()->utc()->addMinutes($minutosEspera),
            ]);

            return [
                'evento_id' => $eventoId,
                'evento_externo' => $eventoExterno,
                'estado' => EstadoIntegracion::Fallido->value,
                'duplicado' => false,
                'conversacion_id' => null,
                'notificacion_id' => null,
            ];
        }
    }

    /**
     * Extrae datos normalizados tanto del formato oficial de WhatsApp Cloud API como de adaptadores directos.
     *
     * @param  array<string, mixed>  $carga
     * @return array{evento_externo: string, id_mensaje: string, telefono: string, texto: string, nombre: ?string}|null
     */
    private function extraerMensajeEntrante(array $carga): ?array
    {
        $valorMeta = data_get($carga, 'entry.0.changes.0.value');
        if (is_array($valorMeta)) {
            $mensajeMeta = data_get($valorMeta, 'messages.0');
            if (is_array($mensajeMeta)) {
                $idMensaje = trim((string) ($mensajeMeta['id'] ?? ''));
                $telefono = trim((string) ($mensajeMeta['from'] ?? ''));
                $texto = trim((string) (data_get($mensajeMeta, 'text.body') ?? data_get($mensajeMeta, 'button.text') ?? ''));
                $nombre = data_get($valorMeta, 'contacts.0.profile.name');

                if ($idMensaje !== '' && $telefono !== '' && $texto !== '') {
                    return [
                        'evento_externo' => $idMensaje,
                        'id_mensaje' => $idMensaje,
                        'telefono' => $telefono,
                        'texto' => mb_substr($texto, 0, 1200),
                        'nombre' => is_string($nombre) && trim($nombre) !== '' ? trim($nombre) : null,
                    ];
                }
            }

            $estadoMeta = data_get($valorMeta, 'statuses.0.id');
            if (is_string($estadoMeta) && trim($estadoMeta) !== '') {
                return [
                    'evento_externo' => 'status:'.trim($estadoMeta).':'.trim((string) data_get($valorMeta, 'statuses.0.status', 'ack')),
                    'id_mensaje' => '',
                    'telefono' => '',
                    'texto' => '',
                    'nombre' => null,
                ];
            }
        }

        $idPlano = trim((string) ($carga['evento_externo'] ?? $carga['evento_id'] ?? $carga['mensaje_id'] ?? $carga['id'] ?? ''));
        $telefonoPlano = trim((string) ($carga['telefono'] ?? $carga['from'] ?? ''));
        $textoPlano = trim((string) ($carga['texto'] ?? $carga['mensaje'] ?? $carga['body'] ?? ''));
        $nombrePlano = $carga['nombre'] ?? null;

        if ($idPlano !== '' && $telefonoPlano !== '' && $textoPlano !== '') {
            return [
                'evento_externo' => $idPlano,
                'id_mensaje' => $idPlano,
                'telefono' => $telefonoPlano,
                'texto' => mb_substr($textoPlano, 0, 1200),
                'nombre' => is_string($nombrePlano) && trim($nombrePlano) !== '' ? trim($nombrePlano) : null,
            ];
        }

        return null;
    }

    private function buscarClientePorTelefono(string $telefono): ?int
    {
        $soloDigitos = preg_replace('/\D+/', '', $telefono) ?? '';
        if (strlen($soloDigitos) < 7) {
            return null;
        }

        $ultimosNueve = strlen($soloDigitos) >= 9 ? substr($soloDigitos, -9) : null;
        $clienteId = DB::table('clientes')
            ->where('estado', EstadoUsuario::Activo->value)
            ->where(function ($q) use ($telefono, $soloDigitos, $ultimosNueve): void {
                $q->where('telefono', $telefono)
                    ->orWhere('telefono', '+'.$soloDigitos)
                    ->orWhere('telefono', $soloDigitos);
                if ($ultimosNueve !== null) {
                    $q->orWhere('telefono', 'like', '%'.$ultimosNueve);
                }
            })
            ->orderBy('id')
            ->value('id');

        return $clienteId !== null ? (int) $clienteId : null;
    }

    private function tokenVerificacion(): string
    {
        return trim((string) (
            config('services.whatsapp.verify_token')
            ?: $this->secretoWebhook()
        ));
    }

    private function secretoWebhook(): string
    {
        return trim((string) (
            config('services.whatsapp.webhook_secret')
            ?: config('desego.integration_environment.DESEGO_WEBHOOK_SECRET', '')
        ));
    }

    private function claveCacheCargaEvento(int $eventoId): string
    {
        return "desego:integracion:wa_payload:{$eventoId}";
    }
}
