<?php

namespace App\Services\Atencion;

use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Auditoria;
use App\Services\Integraciones\NotificacionColaService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\AutorMensaje;
use App\Support\Desego\Domain\Canal;
use App\Support\Desego\Domain\EstadoConversacion;
use App\Support\Desego\Domain\EstadoRespuestaFrecuente;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gestión omnicanal de `conversaciones`, `mensajes` y `respuestas_frecuentes` (M10 · QA-002 · QA-010).
 */
class ConversacionService
{
    public const SESION_VISITANTE_TOKEN = 'atencion_visitante_token';

    public function __construct(
        private AsistenteIaService $asistente,
        private NotificacionColaService $notificaciones,
        private Auditoria $auditoria,
    ) {}

    /**
     * Calcula la huella firmada de propiedad del visitante anónimo web (QA-002).
     */
    public function huellaVisitante(Request $peticion, bool $crearSiFalta = true): ?string
    {
        if (! $peticion->hasSession()) {
            return null;
        }

        $semilla = (string) ($peticion->session()->get(self::SESION_VISITANTE_TOKEN)
            ?? $peticion->session()->get('chatbot_owner')
            ?? '');

        if ($semilla === '') {
            if (! $crearSiFalta) {
                return null;
            }
            $semilla = Str::random(64);
            $peticion->session()->put(self::SESION_VISITANTE_TOKEN, $semilla);
        }

        return hash_hmac('sha256', $semilla, (string) config('app.key', 'desego'));
    }

    /**
     * Verifica la titularidad estricta de una conversación para cliente autenticado, visitante web o agente autorizado.
     */
    public function obtenerConversacionAutorizada(int $conversacionId, ?Actor $actor = null, ?Request $peticion = null): object
    {
        $conversacion = DB::table('conversaciones')->where('id', $conversacionId)->first();
        abort_unless($conversacion !== null, 404, 'La conversación solicitada no existe.');

        if ($actor !== null && $actor->puede(Permiso::AtencionResponder)) {
            return $conversacion;
        }

        if ($conversacion->cliente_id !== null) {
            $esTitular = $actor !== null
                && $actor->clienteId !== null
                && (int) $conversacion->cliente_id === $actor->clienteId;

            abort_unless($esTitular, 403, 'No tienes permiso para acceder a esta conversación.');

            return $conversacion;
        }

        $huellaGuardada = Cache::get($this->clavePropietarioVisitante($conversacionId));
        $huellaActual = $peticion !== null ? $this->huellaVisitante($peticion, false) : null;
        $esVisitantePropietario = is_string($huellaGuardada)
            && $huellaGuardada !== ''
            && $huellaActual !== null
            && hash_equals($huellaGuardada, $huellaActual);

        abort_unless($esVisitantePropietario, 403, 'No tienes permiso para acceder a esta conversación.');

        return $conversacion;
    }

    /**
     * Procesa un mensaje desde el widget web (cliente autenticado o visitante anónimo con sesión).
     *
     * @return array{
     *     conversacion_id: int,
     *     canal: string,
     *     estado: string,
     *     requiere_derivacion: bool,
     *     motivo_derivacion: ?string,
     *     mensaje_cliente_id: int,
     *     mensaje_respuesta_id: ?int,
     *     respuesta: ?string
     * }
     */
    public function procesarMensajeWeb(
        Request $peticion,
        ?Actor $actor,
        string $contenido,
        ?int $conversacionId = null,
    ): array {
        $clienteId = $actor?->clienteId;
        $huella = $this->huellaVisitante($peticion, true);

        if ($conversacionId !== null) {
            $existente = $this->obtenerConversacionAutorizada($conversacionId, $actor, $peticion);
            if ($existente->estado === EstadoConversacion::Cerrada->value) {
                $conversacionId = null;
            } elseif ($existente->cliente_id === null && $clienteId !== null) {
                DB::table('conversaciones')->where('id', $conversacionId)->update(['cliente_id' => $clienteId]);
            }
        }

        if ($conversacionId === null) {
            $conversacionId = $this->buscarConversacionAbiertaWeb($clienteId, $huella);
        }

        $resultado = $this->ejecutarTurnoCliente(
            conversacionId: $conversacionId,
            clienteId: $clienteId,
            autorUsuarioId: $actor?->usuarioId,
            canal: Canal::Web->value,
            contenido: $contenido,
            idExterno: null,
            destinatarioNotificacion: $actor?->correo,
            huellaVisitante: $huella,
        );

        return $resultado;
    }

    /**
     * Procesa una consulta desde `/api/v1/atencion/consultas` para cliente autenticado con `Permiso::AtencionConsultar`.
     *
     * @return array{
     *     conversacion_id: int,
     *     canal: string,
     *     estado: string,
     *     requiere_derivacion: bool,
     *     motivo_derivacion: ?string,
     *     mensaje_cliente_id: int,
     *     mensaje_respuesta_id: ?int,
     *     respuesta: ?string
     * }
     */
    public function procesarConsultaAutenticada(
        Actor $actor,
        string $contenido,
        ?int $conversacionId = null,
        string $canal = 'app',
        ?string $idExterno = null,
    ): array {
        abort_unless($actor->puede(Permiso::AtencionConsultar), 403, 'No tienes permiso para realizar consultas de atención.');

        $canalNormalizado = in_array($canal, [Canal::Web->value, Canal::App->value, Canal::Whatsapp->value], true)
            ? $canal
            : Canal::App->value;

        if ($conversacionId !== null) {
            $existente = $this->obtenerConversacionAutorizada($conversacionId, $actor);
            if ($existente->estado === EstadoConversacion::Cerrada->value) {
                $conversacionId = null;
            }
        }

        if ($conversacionId === null && $actor->clienteId !== null) {
            $abierta = DB::table('conversaciones')
                ->where('cliente_id', $actor->clienteId)
                ->where('canal', $canalNormalizado)
                ->where('estado', '!=', EstadoConversacion::Cerrada->value)
                ->orderByDesc('id')
                ->value('id');
            $conversacionId = $abierta !== null ? (int) $abierta : null;
        }

        return $this->ejecutarTurnoCliente(
            conversacionId: $conversacionId,
            clienteId: $actor->clienteId,
            autorUsuarioId: $actor->usuarioId,
            canal: $canalNormalizado,
            contenido: $contenido,
            idExterno: $idExterno,
            destinatarioNotificacion: $actor->correo,
            huellaVisitante: null,
        );
    }

    /**
     * Procesa un mensaje entrante de WhatsApp autenticado desde el webhook.
     *
     * @return array{
     *     conversacion_id: int,
     *     canal: string,
     *     estado: string,
     *     requiere_derivacion: bool,
     *     motivo_derivacion: ?string,
     *     mensaje_cliente_id: int,
     *     mensaje_respuesta_id: ?int,
     *     respuesta: ?string,
     *     notificacion_id: ?int
     * }
     */
    public function procesarMensajeWhatsapp(
        ?int $clienteId,
        string $telefono,
        string $contenido,
        string $idExterno,
        ?string $nombreContacto = null,
    ): array {
        $conversacionId = null;
        if ($clienteId !== null) {
            $abierta = DB::table('conversaciones')
                ->where('cliente_id', $clienteId)
                ->where('canal', Canal::Whatsapp->value)
                ->where('estado', '!=', EstadoConversacion::Cerrada->value)
                ->orderByDesc('id')
                ->value('id');
            $conversacionId = $abierta !== null ? (int) $abierta : null;
        }

        if ($conversacionId === null) {
            $cacheConvId = Cache::get($this->claveWhatsappTelefonoActiva($telefono));
            if (is_numeric($cacheConvId)) {
                $fila = DB::table('conversaciones')->where('id', (int) $cacheConvId)->first();
                if ($fila !== null && $fila->estado !== EstadoConversacion::Cerrada->value) {
                    $conversacionId = (int) $fila->id;
                }
            }
        }

        $resultado = $this->ejecutarTurnoCliente(
            conversacionId: $conversacionId,
            clienteId: $clienteId,
            autorUsuarioId: null,
            canal: Canal::Whatsapp->value,
            contenido: $contenido,
            idExterno: $idExterno,
            destinatarioNotificacion: $telefono,
            huellaVisitante: null,
            encolarDerivacionEnTurno: false,
        );

        Cache::put($this->claveWhatsappTelefonoActiva($telefono), $resultado['conversacion_id'], now()->addDays(14));
        Cache::put($this->claveWhatsappConversacionTelefono($resultado['conversacion_id']), [
            'telefono' => $telefono,
            'nombre' => $nombreContacto,
        ], now()->addDays(14));

        $notificacionId = null;
        if ($resultado['respuesta'] !== null && $resultado['respuesta'] !== '') {
            $tipo = $resultado['requiere_derivacion'] ? 'derivacion_whatsapp' : 'respuesta_bot_whatsapp';
            $notificacionId = $this->notificaciones->encolar([
                'cliente_id' => $clienteId,
                'canal' => Canal::Whatsapp->value,
                'tipo' => $tipo,
                'destinatario' => $telefono,
            ], $resultado['respuesta']);
        }

        return [
            ...$resultado,
            'notificacion_id' => $notificacionId,
        ];
    }

    /**
     * Deriva manualmente una conversación a atención humana (`bot -> derivada` + registro en `notificaciones`).
     *
     * @return array{estado: string, ultimo_mensaje_id: int}
     */
    public function derivarAHumano(int $conversacionId, ?Actor $actor = null, string $motivo = 'derivacion_manual'): array
    {
        return DB::transaction(function () use ($conversacionId, $actor, $motivo): array {
            $conversacion = DB::table('conversaciones')->where('id', $conversacionId)->lockForUpdate()->first();
            abort_unless($conversacion !== null, 404, 'La conversación no existe.');
            abort_if($conversacion->estado === EstadoConversacion::Cerrada->value, 409, 'La conversación está cerrada.');

            $estadoActual = (string) $conversacion->estado;
            if ($estadoActual === EstadoConversacion::Bot->value) {
                $ahoraUtc = now()->utc();
                DB::table('conversaciones')->where('id', $conversacionId)->update([
                    'estado' => EstadoConversacion::Derivada->value,
                ]);

                DB::table('mensajes')->insert([
                    'conversacion_id' => $conversacionId,
                    'autor_tipo' => AutorMensaje::Sistema->value,
                    'contenido' => 'Un asesor ha sido notificado y atenderá esta conversación en breve.',
                    'autor_usuario_id' => $actor?->usuarioId,
                    'id_externo' => null,
                    'enviado_en' => $ahoraUtc,
                ]);

                $this->notificaciones->encolar([
                    'cliente_id' => $conversacion->cliente_id !== null ? (int) $conversacion->cliente_id : null,
                    'canal' => (string) $conversacion->canal,
                    'tipo' => 'derivacion_atencion',
                    'destinatario' => null,
                ], "Conversación #{$conversacionId} derivada a atención humana ({$motivo}).");

                $this->auditoria->registrar(
                    $actor?->usuarioId,
                    'conversacion.derivada',
                    'conversaciones',
                    $conversacionId,
                    ['canal' => $conversacion->canal, 'motivo' => $motivo],
                );
                $estadoActual = EstadoConversacion::Derivada->value;
            }

            $ultimoId = (int) DB::table('mensajes')->where('conversacion_id', $conversacionId)->max('id');

            return [
                'estado' => $estadoActual,
                'ultimo_mensaje_id' => $ultimoId,
            ];
        });
    }

    /**
     * Toma de control de la conversación por un agente con `Permiso::AtencionResponder`.
     */
    public function tomarControl(int $conversacionId, Actor $actor): void
    {
        abort_unless($actor->puede(Permiso::AtencionResponder), 403, 'No tienes permiso para responder conversaciones.');

        DB::transaction(function () use ($conversacionId, $actor): void {
            $conversacion = DB::table('conversaciones')->where('id', $conversacionId)->lockForUpdate()->first();
            abort_unless($conversacion !== null, 404, 'La conversación no existe.');
            abort_if($conversacion->estado === EstadoConversacion::Cerrada->value, 409, 'No se puede tomar el control de una conversación cerrada.');

            DB::table('conversaciones')->where('id', $conversacionId)->update([
                'estado' => EstadoConversacion::AtencionHumana->value,
                'asignado_a' => $actor->usuarioId,
            ]);

            $this->auditoria->registrar(
                $actor->usuarioId,
                'conversacion.control_tomado',
                'conversaciones',
                $conversacionId,
                ['estado_anterior' => $conversacion->estado],
            );
        });
    }

    /**
     * Envía una respuesta humana (`autor_tipo = 'agente'`) en una conversación asignada al actor.
     *
     * @return array{id: int, role: string, autor_tipo: string, content: string, source: string, created_at: ?string}
     */
    public function responderComoAgente(int $conversacionId, Actor $actor, string $mensaje): array
    {
        abort_unless($actor->puede(Permiso::AtencionResponder), 403, 'No tienes permiso para responder conversaciones.');

        $texto = trim($mensaje);
        if ($texto === '') {
            throw ValidationException::withMessages(['message' => ['El mensaje de respuesta no puede estar vacío.']]);
        }

        return DB::transaction(function () use ($conversacionId, $actor, $texto): array {
            $conversacion = DB::table('conversaciones')->where('id', $conversacionId)->lockForUpdate()->first();
            abort_unless($conversacion !== null, 404, 'La conversación no existe.');

            if ($conversacion->estado !== EstadoConversacion::AtencionHumana->value
                || (int) $conversacion->asignado_a !== $actor->usuarioId) {
                abort(409, 'Debes tomar el control de esta conversación antes de enviar una respuesta.');
            }

            $ahoraUtc = now()->utc();
            $mensajeId = (int) DB::table('mensajes')->insertGetId([
                'conversacion_id' => $conversacionId,
                'autor_tipo' => AutorMensaje::Agente->value,
                'contenido' => $texto,
                'autor_usuario_id' => $actor->usuarioId,
                'id_externo' => null,
                'enviado_en' => $ahoraUtc,
            ]);

            if ($conversacion->canal === Canal::Whatsapp->value) {
                $datosWa = Cache::get($this->claveWhatsappConversacionTelefono($conversacionId));
                $telefono = is_array($datosWa) && is_string($datosWa['telefono'] ?? null)
                    ? $datosWa['telefono']
                    : ($conversacion->cliente_id !== null
                        ? (string) (DB::table('clientes')->where('id', $conversacion->cliente_id)->value('telefono') ?? '')
                        : '');

                if ($telefono !== '') {
                    $this->notificaciones->encolar([
                        'cliente_id' => $conversacion->cliente_id !== null ? (int) $conversacion->cliente_id : null,
                        'canal' => Canal::Whatsapp->value,
                        'tipo' => 'respuesta_agente_whatsapp',
                        'destinatario' => $telefono,
                    ], $texto);
                }
            }

            $this->auditoria->registrar(
                $actor->usuarioId,
                'conversacion.respuesta_agente',
                'conversaciones',
                $conversacionId,
                ['mensaje_id' => $mensajeId],
            );

            return [
                'id' => $mensajeId,
                'role' => 'assistant',
                'autor_tipo' => AutorMensaje::Agente->value,
                'content' => $texto,
                'source' => 'staff',
                'created_at' => ApiRespuesta::fechaIso($ahoraUtc),
            ];
        });
    }

    /**
     * Devuelve una conversación de `atencion_humana` o `derivada` al asistente (`bot`).
     */
    public function devolverABot(int $conversacionId, Actor $actor): void
    {
        abort_unless($actor->puede(Permiso::AtencionResponder), 403, 'No tienes permiso para gestionar conversaciones.');

        DB::transaction(function () use ($conversacionId, $actor): void {
            $conversacion = DB::table('conversaciones')->where('id', $conversacionId)->lockForUpdate()->first();
            abort_unless($conversacion !== null, 404, 'La conversación no existe.');
            abort_if($conversacion->estado === EstadoConversacion::Cerrada->value, 409, 'La conversación está cerrada.');

            $ahoraUtc = now()->utc();
            DB::table('conversaciones')->where('id', $conversacionId)->update([
                'estado' => EstadoConversacion::Bot->value,
                'asignado_a' => null,
            ]);

            DB::table('mensajes')->insert([
                'conversacion_id' => $conversacionId,
                'autor_tipo' => AutorMensaje::Sistema->value,
                'contenido' => 'Un asesor finalizó la atención personalizada. Puedes seguir conversando con el asistente virtual de DESEGO.',
                'autor_usuario_id' => $actor->usuarioId,
                'id_externo' => null,
                'enviado_en' => $ahoraUtc,
            ]);

            $this->auditoria->registrar(
                $actor->usuarioId,
                'conversacion.devuelta_bot',
                'conversaciones',
                $conversacionId,
                ['estado_anterior' => $conversacion->estado],
            );
        });
    }

    /**
     * Cierra o reabre una conversación desde la bandeja de atención.
     */
    public function cambiarEstadoCierre(int $conversacionId, bool $cerrar, Actor $actor): string
    {
        abort_unless($actor->puede(Permiso::AtencionResponder), 403, 'No tienes permiso para gestionar conversaciones.');

        return DB::transaction(function () use ($conversacionId, $cerrar, $actor): string {
            $conversacion = DB::table('conversaciones')->where('id', $conversacionId)->lockForUpdate()->first();
            abort_unless($conversacion !== null, 404, 'La conversación no existe.');

            $nuevoEstado = $cerrar ? EstadoConversacion::Cerrada->value : EstadoConversacion::Bot->value;
            DB::table('conversaciones')->where('id', $conversacionId)->update([
                'estado' => $nuevoEstado,
                'asignado_a' => null,
            ]);

            $this->auditoria->registrar(
                $actor->usuarioId,
                $cerrar ? 'conversacion.cerrada' : 'conversacion.reabierta',
                'conversaciones',
                $conversacionId,
                ['estado_anterior' => $conversacion->estado, 'estado_nuevo' => $nuevoEstado],
            );

            return $nuevoEstado;
        });
    }

    /**
     * Consulta actualizaciones de una conversación para el widget web del cliente/visitante.
     *
     * @return array<string, mixed>
     */
    public function actualizacionesWeb(Request $peticion, ?Actor $actor, int $conversacionId, int $despuesDe = 0): array
    {
        $conversacion = $this->obtenerConversacionAutorizada($conversacionId, $actor, $peticion);

        $nombreAgente = null;
        if ($conversacion->asignado_a !== null) {
            $nombreAgente = DB::table('empleados')->where('usuario_id', $conversacion->asignado_a)->value('nombre')
                ?? DB::table('usuarios')->where('id', $conversacion->asignado_a)->value('correo');
        }

        $filas = DB::table('mensajes')
            ->where('conversacion_id', $conversacionId)
            ->when($despuesDe > 0, static fn ($q) => $q->where('id', '>', $despuesDe))
            ->orderBy('id', $despuesDe > 0 ? 'asc' : 'desc')
            ->limit(100)
            ->get();

        if ($despuesDe === 0) {
            $filas = $filas->reverse()->values();
        }

        $ultimoAgenteId = $filas->where('autor_tipo', AutorMensaje::Agente->value)->max('id');
        if ($ultimoAgenteId !== null) {
            $previo = (int) Cache::get($this->claveEntregaCliente($conversacionId), 0);
            if ((int) $ultimoAgenteId > $previo) {
                Cache::put($this->claveEntregaCliente($conversacionId), (int) $ultimoAgenteId, now()->addDays(7));
            }
        }

        $mensajes = $filas->map(static fn (object $m): array => [
            'id' => (int) $m->id,
            'role' => $m->autor_tipo === AutorMensaje::Cliente->value ? 'user' : 'assistant',
            'autor_tipo' => (string) $m->autor_tipo,
            'content' => (string) $m->contenido,
            'source' => $m->autor_tipo === AutorMensaje::Agente->value ? 'staff' : (string) $m->autor_tipo,
            'is_error' => false,
            'created_at' => ApiRespuesta::fechaIso((string) $m->enviado_en),
        ])->values()->all();

        $ultimoId = $mensajes !== []
            ? (int) $mensajes[count($mensajes) - 1]['id']
            : (int) DB::table('mensajes')->where('conversacion_id', $conversacionId)->max('id');

        return [
            'status' => (string) $conversacion->estado,
            'estado' => (string) $conversacion->estado,
            'assigned_staff_name' => $nombreAgente !== null ? (string) $nombreAgente : null,
            'messages' => $mensajes,
            'last_message_id' => $ultimoId,
        ];
    }

    public function marcarLeidoPorCliente(Request $peticion, ?Actor $actor, int $conversacionId, int $mensajeId): void
    {
        $this->obtenerConversacionAutorizada($conversacionId, $actor, $peticion);
        $maxId = (int) DB::table('mensajes')->where('conversacion_id', $conversacionId)->max('id');
        $efectivo = min($mensajeId, $maxId);
        if ($efectivo > 0) {
            Cache::put($this->claveEntregaCliente($conversacionId), $efectivo, now()->addDays(7));
            Cache::put($this->claveLecturaCliente($conversacionId), $efectivo, now()->addDays(7));
        }
    }

    public function marcarLeidoPorAgente(Actor $actor, int $conversacionId, int $mensajeId): void
    {
        abort_unless($actor->puede(Permiso::AtencionResponder), 403, 'No tienes permiso para acceder a la bandeja de atención.');
        $existe = DB::table('conversaciones')->where('id', $conversacionId)->exists();
        abort_unless($existe, 404, 'La conversación no existe.');
        $maxId = (int) DB::table('mensajes')->where('conversacion_id', $conversacionId)->max('id');
        $efectivo = min($mensajeId, $maxId);
        if ($efectivo > 0) {
            Cache::put($this->claveLecturaAgente($conversacionId), $efectivo, now()->addDays(7));
        }
    }

    /**
     * Obtiene el detalle paginado de una conversación para el panel de atención humana.
     *
     * @return array<string, mixed>
     */
    public function obtenerDetalleAdmin(int $conversacionId, Actor $actor, ?int $antesDe = null, ?int $despuesDe = null): array
    {
        abort_unless($actor->puede(Permiso::AtencionResponder), 403, 'No tienes permiso para consultar conversaciones.');

        $registro = DB::table('conversaciones as c')
            ->leftJoin('clientes as cl', 'cl.id', '=', 'c.cliente_id')
            ->leftJoin('empleados as emp', 'emp.usuario_id', '=', 'c.asignado_a')
            ->leftJoin('usuarios as usr', 'usr.id', '=', 'c.asignado_a')
            ->where('c.id', $conversacionId)
            ->first([
                'c.id',
                'c.cliente_id',
                'c.canal',
                'c.estado',
                'c.asignado_a',
                'c.iniciada_en',
                'cl.nombre as cliente_nombre',
                'cl.telefono as cliente_telefono',
                'emp.nombre as agente_nombre',
                'usr.correo as agente_correo',
            ]);

        abort_unless($registro !== null, 404, 'La conversación no existe.');

        $filas = DB::table('mensajes')
            ->where('conversacion_id', $conversacionId)
            ->when($despuesDe !== null, static fn ($q) => $q->where('id', '>', $despuesDe))
            ->when($despuesDe === null && $antesDe !== null, static fn ($q) => $q->where('id', '<', $antesDe))
            ->orderBy('id', $despuesDe !== null ? 'asc' : 'desc')
            ->limit(101)
            ->get();

        $hayMas = $filas->count() > 100;
        $recorte = $despuesDe !== null ? $filas->take(100)->values() : $filas->take(100)->reverse()->values();

        $entregadoHasta = (int) Cache::get($this->claveEntregaCliente($conversacionId), 0);
        $leidoClienteHasta = (int) Cache::get($this->claveLecturaCliente($conversacionId), 0);
        $leidoAgenteHasta = (int) Cache::get($this->claveLecturaAgente($conversacionId), 0);
        $ahoraIso = ApiRespuesta::fechaIso(now()->utc());

        $mensajes = $recorte->map(static function (object $m) use ($entregadoHasta, $leidoClienteHasta, $leidoAgenteHasta, $ahoraIso): array {
            $mid = (int) $m->id;
            $esCliente = $m->autor_tipo === AutorMensaje::Cliente->value;
            $esAgente = $m->autor_tipo === AutorMensaje::Agente->value;

            return [
                'id' => $mid,
                'role' => $esCliente ? 'user' : 'assistant',
                'autor_tipo' => (string) $m->autor_tipo,
                'content' => (string) $m->contenido,
                'source' => $esAgente ? 'staff' : (string) $m->autor_tipo,
                'model' => null,
                'is_error' => false,
                'delivered_at' => $esAgente && $mid <= $entregadoHasta ? $ahoraIso : null,
                'read_at' => ($esAgente && $mid <= $leidoClienteHasta) || ($esCliente && $mid <= $leidoAgenteHasta) ? $ahoraIso : null,
                'created_at' => ApiRespuesta::fechaIso((string) $m->enviado_en),
            ];
        })->all();

        $recibosAgente = DB::table('mensajes')
            ->where('conversacion_id', $conversacionId)
            ->where('autor_tipo', AutorMensaje::Agente->value)
            ->orderByDesc('id')
            ->limit(100)
            ->pluck('id')
            ->map(static fn (mixed $id): array => [
                'id' => (int) $id,
                'delivered_at' => (int) $id <= $entregadoHasta ? $ahoraIso : null,
                'read_at' => (int) $id <= $leidoClienteHasta ? $ahoraIso : null,
            ])
            ->values()
            ->all();

        $ultimoEnvio = DB::table('mensajes')->where('conversacion_id', $conversacionId)->max('enviado_en') ?? $registro->iniciada_en;
        $nombreCliente = $this->etiquetaClienteConversacion($registro);

        return [
            'conversation' => [
                'id' => (string) $registro->id,
                'canal' => (string) $registro->canal,
                'customer_name' => $nombreCliente,
                'customer_phone' => $this->telefonoClienteConversacion($registro),
                'created_at' => ApiRespuesta::fechaIso((string) $registro->iniciada_en),
                'updated_at' => ApiRespuesta::fechaIso((string) $ultimoEnvio),
                'archived_at' => $registro->estado === EstadoConversacion::Cerrada->value ? ApiRespuesta::fechaIso((string) $ultimoEnvio) : null,
                'estado' => (string) $registro->estado,
                'support_status' => (string) $registro->estado,
                'assigned_staff_id' => $registro->asignado_a !== null ? (int) $registro->asignado_a : null,
                'assigned_staff_name' => $registro->agente_nombre ?? $registro->agente_correo ?? null,
                'current_staff_id' => $actor->usuarioId,
            ],
            'messages' => $mensajes,
            'staff_receipts' => $recibosAgente,
            'has_more' => $hayMas,
        ];
    }

    /**
     * Lista la bandeja paginada de conversaciones para `AtencionSeccion` y `AdminChatHistory`.
     *
     * @return array{
     *     conversations: array<string, mixed>,
     *     filters: array{q: string, status: string, estado: string, canal: string},
     *     channel_counts: array{all: int, web: int, whatsapp: int, app: int}
     * }
     */
    public function listarBandeja(Request $peticion): array
    {
        $validados = $peticion->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'in:open,closed'],
            'estado' => ['nullable', 'in:'.implode(',', EstadoConversacion::valores())],
            'canal' => ['nullable', 'in:all,web,whatsapp,app'],
        ]);

        $estadoFiltro = (string) ($validados['estado'] ?? '');
        $statusFiltro = (string) ($validados['status'] ?? 'open');
        $canalFiltro = (string) ($validados['canal'] ?? 'all');
        if ($canalFiltro === '') {
            $canalFiltro = 'all';
        }
        $busqueda = trim((string) ($validados['q'] ?? ''));

        $aplicarFiltrosBase = static function ($query) use ($estadoFiltro, $statusFiltro, $busqueda): void {
            if ($estadoFiltro !== '') {
                $query->where('c.estado', $estadoFiltro);
            } elseif ($statusFiltro === 'closed') {
                $query->where('c.estado', EstadoConversacion::Cerrada->value);
            } else {
                $query->where('c.estado', '!=', EstadoConversacion::Cerrada->value);
            }

            if ($busqueda !== '') {
                $patron = '%'.$busqueda.'%';
                $query->where(function ($sub) use ($patron, $busqueda): void {
                    $sub->where('cl.nombre', 'like', $patron)
                        ->orWhere('cl.telefono', 'like', $patron)
                        ->orWhere('c.canal', 'like', $patron)
                        ->orWhereExists(function ($mensajesSub) use ($patron): void {
                            $mensajesSub->selectRaw('1')
                                ->from('mensajes as mb')
                                ->whereColumn('mb.conversacion_id', 'c.id')
                                ->where('mb.contenido', 'like', $patron);
                        });

                    if (ctype_digit($busqueda)) {
                        $sub->orWhere('c.id', (int) $busqueda);
                    }
                });
            }
        };

        $conteosBase = DB::table('conversaciones as c')
            ->leftJoin('clientes as cl', 'cl.id', '=', 'c.cliente_id');
        $aplicarFiltrosBase($conteosBase);

        $conteosCrudos = $conteosBase
            ->selectRaw('c.canal, COUNT(*) as total')
            ->groupBy('c.canal')
            ->pluck('total', 'canal');

        $channelCounts = [
            'all' => (int) $conteosCrudos->sum(),
            'web' => (int) ($conteosCrudos->get(Canal::Web->value, 0)),
            'whatsapp' => (int) ($conteosCrudos->get(Canal::Whatsapp->value, 0)),
            'app' => (int) ($conteosCrudos->get(Canal::App->value, 0)),
        ];

        $consulta = DB::table('conversaciones as c')
            ->leftJoin('clientes as cl', 'cl.id', '=', 'c.cliente_id')
            ->leftJoin('empleados as emp', 'emp.usuario_id', '=', 'c.asignado_a')
            ->leftJoin('usuarios as usr', 'usr.id', '=', 'c.asignado_a')
            ->leftJoin('mensajes as m', 'm.conversacion_id', '=', 'c.id')
            ->select([
                'c.id',
                'c.cliente_id',
                'c.canal',
                'c.estado',
                'c.asignado_a',
                'c.iniciada_en',
                'cl.nombre as cliente_nombre',
                'cl.telefono as cliente_telefono',
                'emp.nombre as agente_nombre',
                'usr.correo as agente_correo',
            ])
            ->selectRaw('COUNT(m.id) as message_count')
            ->selectRaw('COALESCE(MAX(m.enviado_en), c.iniciada_en) as ultima_actividad')
            ->selectRaw("MAX(CASE WHEN m.autor_tipo = 'cliente' THEN m.id ELSE 0 END) as max_cliente_mensaje_id")
            ->groupBy([
                'c.id',
                'c.cliente_id',
                'c.canal',
                'c.estado',
                'c.asignado_a',
                'c.iniciada_en',
                'cl.nombre',
                'cl.telefono',
                'emp.nombre',
                'usr.correo',
            ]);

        $aplicarFiltrosBase($consulta);

        if ($canalFiltro !== 'all') {
            $consulta->where('c.canal', $canalFiltro);
        }

        $paginador = $consulta
            ->orderByRaw("CASE c.estado WHEN 'derivada' THEN 0 WHEN 'atencion_humana' THEN 1 WHEN 'bot' THEN 2 ELSE 3 END")
            ->orderByDesc('ultima_actividad')
            ->orderByDesc('c.id')
            ->paginate(15)
            ->withQueryString();

        $items = collect($paginador->items())->map(function (object $fila): array {
            $cid = (int) $fila->id;
            $leidoHasta = (int) Cache::get($this->claveLecturaAgente($cid), 0);
            $sinLeer = DB::table('mensajes')
                ->where('conversacion_id', $cid)
                ->where('autor_tipo', AutorMensaje::Cliente->value)
                ->where('id', '>', $leidoHasta)
                ->count();

            return [
                'id' => (string) $cid,
                'canal' => (string) $fila->canal,
                'customer_name' => $this->etiquetaClienteConversacion($fila),
                'customer_phone' => $this->telefonoClienteConversacion($fila),
                'created_at' => ApiRespuesta::fechaIso((string) $fila->iniciada_en),
                'updated_at' => ApiRespuesta::fechaIso((string) $fila->ultima_actividad),
                'archived_at' => $fila->estado === EstadoConversacion::Cerrada->value ? ApiRespuesta::fechaIso((string) $fila->ultima_actividad) : null,
                'estado' => (string) $fila->estado,
                'support_status' => (string) $fila->estado,
                'assigned_staff_id' => $fila->asignado_a !== null ? (int) $fila->asignado_a : null,
                'assigned_staff_name' => $fila->agente_nombre ?? $fila->agente_correo ?? null,
                'message_count' => (int) $fila->message_count,
                'unread_count' => $sinLeer,
            ];
        })->values()->all();

        return [
            'conversations' => [
                'data' => $items,
                'total' => $paginador->total(),
                'last_page' => $paginador->lastPage(),
                'current_page' => $paginador->currentPage(),
                'prev_page_url' => $paginador->previousPageUrl(),
                'next_page_url' => $paginador->nextPageUrl(),
            ],
            'filters' => [
                'q' => $busqueda,
                'status' => $statusFiltro,
                'estado' => $estadoFiltro,
                'canal' => $canalFiltro,
            ],
            'channel_counts' => $channelCounts,
        ];
    }

    /**
     * Lista respuestas frecuentes para gestión administrativa.
     *
     * @return list<array<string, mixed>>
     */
    public function listarRespuestasFrecuentes(?string $estado = null): array
    {
        return DB::table('respuestas_frecuentes as rf')
            ->leftJoin('empleados as emp', 'emp.usuario_id', '=', 'rf.actualizada_por')
            ->leftJoin('usuarios as usr', 'usr.id', '=', 'rf.actualizada_por')
            ->when(
                $estado !== null && in_array($estado, EstadoRespuestaFrecuente::valores(), true),
                static fn ($q) => $q->where('rf.estado', $estado),
            )
            ->orderByDesc('rf.actualizada_en')
            ->orderByDesc('rf.id')
            ->get([
                'rf.id',
                'rf.pregunta',
                'rf.respuesta',
                'rf.estado',
                'rf.actualizada_en',
                'rf.actualizada_por',
                'emp.nombre as autor_nombre',
                'usr.correo as autor_correo',
            ])
            ->map(static fn (object $fila): array => [
                'id' => (int) $fila->id,
                'pregunta' => (string) $fila->pregunta,
                'respuesta' => (string) $fila->respuesta,
                'estado' => (string) $fila->estado,
                'actualizada_en' => ApiRespuesta::fechaIso((string) $fila->actualizada_en),
                'actualizada_por_nombre' => $fila->autor_nombre ?? $fila->autor_correo ?? ('#'.$fila->actualizada_por),
            ])
            ->values()
            ->all();
    }

    /**
     * Crea o actualiza una respuesta frecuente con auditoría en `auditoria_eventos`.
     *
     * @param  array<string, mixed>  $datos
     */
    public function guardarRespuestaFrecuente(array $datos, Actor $actor): int
    {
        abort_unless($actor->puede(Permiso::AtencionResponder), 403, 'No tienes permiso para administrar respuestas frecuentes.');

        $validados = Validator::make($datos, [
            'id' => ['nullable', 'integer', 'min:1'],
            'pregunta' => ['required', 'string', 'max:280'],
            'respuesta' => ['required', 'string', 'max:4000'],
            'estado' => ['required', 'in:'.implode(',', EstadoRespuestaFrecuente::valores())],
        ])->validate();

        $id = isset($validados['id']) ? (int) $validados['id'] : null;
        $pregunta = trim((string) $validados['pregunta']);
        $respuesta = trim((string) $validados['respuesta']);
        $estado = (string) $validados['estado'];

        $duplicada = DB::table('respuestas_frecuentes')
            ->where('pregunta', $pregunta)
            ->when($id !== null, static fn ($q) => $q->where('id', '!=', $id))
            ->exists();

        if ($duplicada) {
            throw ValidationException::withMessages(['pregunta' => ['Ya existe una respuesta frecuente con esa pregunta exacta.']]);
        }

        return DB::transaction(function () use ($id, $pregunta, $respuesta, $estado, $actor): int {
            $ahoraUtc = now()->utc();
            if ($id !== null) {
                $existente = DB::table('respuestas_frecuentes')->where('id', $id)->lockForUpdate()->first();
                abort_unless($existente !== null, 404, 'La respuesta frecuente no existe.');

                DB::table('respuestas_frecuentes')->where('id', $id)->update([
                    'pregunta' => $pregunta,
                    'respuesta' => $respuesta,
                    'estado' => $estado,
                    'actualizada_en' => $ahoraUtc,
                    'actualizada_por' => $actor->usuarioId,
                ]);
                $registroId = $id;
                $accion = 'faq.actualizada';
            } else {
                $registroId = (int) DB::table('respuestas_frecuentes')->insertGetId([
                    'pregunta' => $pregunta,
                    'respuesta' => $respuesta,
                    'estado' => $estado,
                    'actualizada_en' => $ahoraUtc,
                    'actualizada_por' => $actor->usuarioId,
                ]);
                $accion = 'faq.creada';
            }

            $this->auditoria->registrar(
                $actor->usuarioId,
                $accion,
                'respuestas_frecuentes',
                $registroId,
                ['estado' => $estado, 'pregunta' => mb_substr($pregunta, 0, 100)],
            );

            return $registroId;
        });
    }

    /**
     * Cambia el estado (`borrador`, `publicada`, `archivada`) de una respuesta frecuente con auditoría.
     */
    public function cambiarEstadoRespuestaFrecuente(int $id, EstadoRespuestaFrecuente $estado, Actor $actor): void
    {
        abort_unless($actor->puede(Permiso::AtencionResponder), 403, 'No tienes permiso para administrar respuestas frecuentes.');

        DB::transaction(function () use ($id, $estado, $actor): void {
            $existente = DB::table('respuestas_frecuentes')->where('id', $id)->lockForUpdate()->first();
            abort_unless($existente !== null, 404, 'La respuesta frecuente no existe.');

            DB::table('respuestas_frecuentes')->where('id', $id)->update([
                'estado' => $estado->value,
                'actualizada_en' => now()->utc(),
                'actualizada_por' => $actor->usuarioId,
            ]);

            $this->auditoria->registrar(
                $actor->usuarioId,
                'faq.estado_actualizado',
                'respuestas_frecuentes',
                $id,
                ['estado_anterior' => $existente->estado, 'estado_nuevo' => $estado->value],
            );
        });
    }

    /**
     * Ejecuta el turno del cliente desacoplando transacciones SQL de llamadas HTTP al proveedor de IA.
     *
     * @return array{
     *     conversacion_id: int,
     *     canal: string,
     *     estado: string,
     *     requiere_derivacion: bool,
     *     motivo_derivacion: ?string,
     *     mensaje_cliente_id: int,
     *     mensaje_respuesta_id: ?int,
     *     respuesta: ?string
     * }
     */
    private function ejecutarTurnoCliente(
        ?int $conversacionId,
        ?int $clienteId,
        ?int $autorUsuarioId,
        string $canal,
        string $contenido,
        ?string $idExterno,
        ?string $destinatarioNotificacion,
        ?string $huellaVisitante,
        bool $encolarDerivacionEnTurno = true,
    ): array {
        $inicio = DB::transaction(function () use (
            $conversacionId,
            $clienteId,
            $autorUsuarioId,
            $canal,
            $contenido,
            $idExterno,
            $huellaVisitante,
        ): array {
            $ahoraUtc = now()->utc();

            if ($conversacionId === null) {
                $conversacionId = (int) DB::table('conversaciones')->insertGetId([
                    'cliente_id' => $clienteId,
                    'canal' => $canal,
                    'estado' => EstadoConversacion::Bot->value,
                    'asignado_a' => null,
                    'iniciada_en' => $ahoraUtc,
                ]);

                if ($clienteId === null && $huellaVisitante !== null && $huellaVisitante !== '') {
                    Cache::put($this->clavePropietarioVisitante($conversacionId), $huellaVisitante, now()->addDays(7));
                    Cache::put($this->claveConversacionActivaVisitante($huellaVisitante), $conversacionId, now()->addDays(7));
                }
            }

            $conversacion = DB::table('conversaciones')->where('id', $conversacionId)->lockForUpdate()->first();
            abort_unless($conversacion !== null, 404, 'La conversación no existe.');

            if ($canal === Canal::Web->value
                && $conversacion->estado === EstadoConversacion::Derivada->value
                && $conversacion->asignado_a === null
                && $this->derivadaPorFalloDelProveedor($conversacionId)) {
                $conversacion->estado = EstadoConversacion::Bot->value;
                DB::table('conversaciones')->where('id', $conversacionId)->update([
                    'estado' => $conversacion->estado,
                ]);
                $this->auditoria->registrar($autorUsuarioId, 'conversacion.reintento_ia', 'conversaciones', $conversacionId);
            }

            if ($idExterno !== null && $idExterno !== '') {
                $mensajePrevio = DB::table('mensajes')
                    ->where('conversacion_id', $conversacionId)
                    ->where('id_externo', $idExterno)
                    ->first();

                if ($mensajePrevio !== null) {
                    $ultimaRespuesta = DB::table('mensajes')
                        ->where('conversacion_id', $conversacionId)
                        ->where('id', '>', $mensajePrevio->id)
                        ->where('autor_tipo', '!=', AutorMensaje::Cliente->value)
                        ->orderBy('id')
                        ->first();

                    return [
                        'duplicado' => true,
                        'conversacion_id' => $conversacionId,
                        'cliente_id' => $conversacion->cliente_id !== null ? (int) $conversacion->cliente_id : null,
                        'estado' => (string) $conversacion->estado,
                        'mensaje_cliente_id' => (int) $mensajePrevio->id,
                        'mensaje_respuesta_id' => $ultimaRespuesta !== null ? (int) $ultimaRespuesta->id : null,
                        'respuesta' => $ultimaRespuesta->contenido ?? null,
                        'historial' => [],
                    ];
                }
            }

            $mensajeClienteId = (int) DB::table('mensajes')->insertGetId([
                'conversacion_id' => $conversacionId,
                'autor_tipo' => AutorMensaje::Cliente->value,
                'contenido' => $contenido,
                'autor_usuario_id' => $autorUsuarioId,
                'id_externo' => $idExterno !== null && $idExterno !== '' ? mb_substr($idExterno, 0, 160) : null,
                'enviado_en' => $ahoraUtc,
            ]);

            $historial = DB::table('mensajes')
                ->where('conversacion_id', $conversacionId)
                ->where('id', '<', $mensajeClienteId)
                ->orderByDesc('id')
                ->limit(10)
                ->get(['autor_tipo', 'contenido'])
                ->reverse()
                ->values()
                ->map(static fn (object $m): array => [
                    'autor_tipo' => (string) $m->autor_tipo,
                    'contenido' => (string) $m->contenido,
                ])
                ->all();

            return [
                'duplicado' => false,
                'conversacion_id' => $conversacionId,
                'cliente_id' => $conversacion->cliente_id !== null ? (int) $conversacion->cliente_id : $clienteId,
                'estado' => (string) $conversacion->estado,
                'mensaje_cliente_id' => $mensajeClienteId,
                'mensaje_respuesta_id' => null,
                'respuesta' => null,
                'historial' => $historial,
            ];
        });

        $idConv = (int) $inicio['conversacion_id'];
        if ($inicio['duplicado'] === true) {
            return [
                'conversacion_id' => $idConv,
                'canal' => $canal,
                'estado' => (string) $inicio['estado'],
                'requiere_derivacion' => $inicio['estado'] !== EstadoConversacion::Bot->value,
                'motivo_derivacion' => null,
                'mensaje_cliente_id' => (int) $inicio['mensaje_cliente_id'],
                'mensaje_respuesta_id' => $inicio['mensaje_respuesta_id'],
                'respuesta' => $inicio['respuesta'],
            ];
        }

        if ($inicio['estado'] !== EstadoConversacion::Bot->value) {
            return [
                'conversacion_id' => $idConv,
                'canal' => $canal,
                'estado' => (string) $inicio['estado'],
                'requiere_derivacion' => true,
                'motivo_derivacion' => 'en_atencion_humana',
                'mensaje_cliente_id' => (int) $inicio['mensaje_cliente_id'],
                'mensaje_respuesta_id' => null,
                'respuesta' => null,
            ];
        }

        $resultadoIa = $this->asistente->responder(
            $contenido,
            $inicio['historial'],
            $inicio['cliente_id'],
            $canal,
        );

        return DB::transaction(function () use (
            $idConv,
            $canal,
            $inicio,
            $resultadoIa,
            $autorUsuarioId,
            $destinatarioNotificacion,
            $encolarDerivacionEnTurno,
        ): array {
            $conversacion = DB::table('conversaciones')->where('id', $idConv)->lockForUpdate()->first();
            abort_unless($conversacion !== null, 404);

            if ($conversacion->estado !== EstadoConversacion::Bot->value) {
                return [
                    'conversacion_id' => $idConv,
                    'canal' => $canal,
                    'estado' => (string) $conversacion->estado,
                    'requiere_derivacion' => true,
                    'motivo_derivacion' => 'en_atencion_humana',
                    'mensaje_cliente_id' => (int) $inicio['mensaje_cliente_id'],
                    'mensaje_respuesta_id' => null,
                    'respuesta' => null,
                ];
            }

            $ahoraUtc = now()->utc();
            $mensajeRespuestaId = (int) DB::table('mensajes')->insertGetId([
                'conversacion_id' => $idConv,
                'autor_tipo' => AutorMensaje::Bot->value,
                'contenido' => $resultadoIa['respuesta'],
                'autor_usuario_id' => null,
                'id_externo' => null,
                'enviado_en' => $ahoraUtc,
            ]);

            $estadoFinal = EstadoConversacion::Bot->value;
            if ($resultadoIa['requiere_derivacion']) {
                $estadoFinal = EstadoConversacion::Derivada->value;
                DB::table('conversaciones')->where('id', $idConv)->update([
                    'estado' => $estadoFinal,
                ]);

                if ($encolarDerivacionEnTurno) {
                    $this->notificaciones->encolar([
                        'cliente_id' => $conversacion->cliente_id !== null ? (int) $conversacion->cliente_id : null,
                        'canal' => $canal,
                        'tipo' => 'derivacion_atencion',
                        'destinatario' => $destinatarioNotificacion,
                    ], "Conversación #{$idConv} derivada ({$resultadoIa['motivo_derivacion']}): {$resultadoIa['respuesta']}");
                }

                $this->auditoria->registrar(
                    $autorUsuarioId,
                    'conversacion.derivada',
                    'conversaciones',
                    $idConv,
                    ['canal' => $canal, 'motivo' => $resultadoIa['motivo_derivacion']],
                );
            }

            return [
                'conversacion_id' => $idConv,
                'canal' => $canal,
                'estado' => $estadoFinal,
                'requiere_derivacion' => $resultadoIa['requiere_derivacion'],
                'motivo_derivacion' => $resultadoIa['motivo_derivacion'],
                'mensaje_cliente_id' => (int) $inicio['mensaje_cliente_id'],
                'mensaje_respuesta_id' => $mensajeRespuestaId,
                'respuesta' => $resultadoIa['respuesta'],
            ];
        });
    }

    private function derivadaPorFalloDelProveedor(int $conversacionId): bool
    {
        $resumen = DB::table('auditoria_eventos')
            ->where('entidad', 'conversaciones')
            ->where('registro_id', $conversacionId)
            ->where('accion', 'conversacion.derivada')
            ->latest('id')
            ->value('datos_resumen');

        return in_array(json_decode((string) $resumen, true)['motivo'] ?? null, [
            'proveedor_no_disponible',
            'proveedor_no_configurado',
        ], true);
    }

    private function buscarConversacionAbiertaWeb(?int $clienteId, ?string $huella): ?int
    {
        if ($clienteId !== null) {
            $id = DB::table('conversaciones')
                ->where('cliente_id', $clienteId)
                ->where('canal', Canal::Web->value)
                ->where('estado', '!=', EstadoConversacion::Cerrada->value)
                ->orderByDesc('id')
                ->value('id');
            if ($id !== null) {
                return (int) $id;
            }
        }

        if ($huella !== null && $huella !== '') {
            $cacheId = Cache::get($this->claveConversacionActivaVisitante($huella));
            if (is_numeric($cacheId)) {
                $fila = DB::table('conversaciones')->where('id', (int) $cacheId)->first();
                if ($fila !== null
                    && $fila->estado !== EstadoConversacion::Cerrada->value
                    && ($fila->cliente_id === null || ($clienteId !== null && (int) $fila->cliente_id === $clienteId))) {
                    if ($fila->cliente_id === null && $clienteId !== null) {
                        DB::table('conversaciones')->where('id', (int) $fila->id)->update(['cliente_id' => $clienteId]);
                    }

                    return (int) $fila->id;
                }
            }
        }

        return null;
    }

    private function etiquetaClienteConversacion(object $fila): string
    {
        if (! empty($fila->cliente_nombre)) {
            return (string) $fila->cliente_nombre;
        }

        if ($fila->canal === Canal::Whatsapp->value) {
            $metaWa = Cache::get($this->claveWhatsappConversacionTelefono((int) $fila->id));
            if (is_array($metaWa)) {
                if (! empty($metaWa['nombre'])) {
                    return (string) $metaWa['nombre'].' (WhatsApp)';
                }
                if (! empty($metaWa['telefono'])) {
                    return 'WhatsApp '.$metaWa['telefono'];
                }
            }

            return 'WhatsApp #'.$fila->id;
        }

        return 'Visitante #'.str_pad((string) $fila->id, 5, '0', STR_PAD_LEFT);
    }

    private function telefonoClienteConversacion(object $fila): ?string
    {
        if (! empty($fila->cliente_telefono)) {
            return (string) $fila->cliente_telefono;
        }

        if (($fila->canal ?? '') === Canal::Whatsapp->value) {
            $metaWa = Cache::get($this->claveWhatsappConversacionTelefono((int) $fila->id));
            if (is_array($metaWa) && ! empty($metaWa['telefono'])) {
                return (string) $metaWa['telefono'];
            }
        }

        return null;
    }

    private function clavePropietarioVisitante(int $conversacionId): string
    {
        return "desego:atencion:propietario:{$conversacionId}";
    }

    private function claveConversacionActivaVisitante(string $huella): string
    {
        return "desego:atencion:visitante_activo:{$huella}";
    }

    private function claveWhatsappTelefonoActiva(string $telefono): string
    {
        return 'desego:atencion:wa_tel:'.preg_replace('/\D+/', '', $telefono);
    }

    private function claveWhatsappConversacionTelefono(int $conversacionId): string
    {
        return "desego:atencion:wa_conv:{$conversacionId}";
    }

    private function claveEntregaCliente(int $conversacionId): string
    {
        return "desego:atencion:entrega_cliente:{$conversacionId}";
    }

    private function claveLecturaCliente(int $conversacionId): string
    {
        return "desego:atencion:lectura_cliente:{$conversacionId}";
    }

    private function claveLecturaAgente(int $conversacionId): string
    {
        return "desego:atencion:lectura_agente:{$conversacionId}";
    }
}
