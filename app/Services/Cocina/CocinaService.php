<?php

namespace App\Services\Cocina;

use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Auditoria;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoPedido;
use App\Support\Desego\Domain\EstadoPreparacion;
use App\Support\Desego\Domain\ModalidadPedido;
use App\Support\Desego\Domain\Permiso;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Servicio de dominio M07: Cocina y barra (KDS por estación de preparación, RB-05).
 */
class CocinaService
{
    public function __construct(private Auditoria $auditoria) {}

    /**
     * Devuelve el tablero KDS agrupado por `estaciones_preparacion` (`Cebichería`, `Cocina caliente`, `Barra`).
     *
     * @return array{
     *     estaciones: list<array<string, mixed>>,
     *     preparaciones: list<array<string, mixed>>,
     *     resumen: array{registradas: int, aceptadas: int, en_preparacion: int, listas: int, servidas: int}
     * }
     */
    public function tableroKds(Actor $actor, ?int $estacionId = null, bool $incluirServidas = false): array
    {
        $autorizado = $actor->puede(Permiso::PreparacionActualizar)
            || ($actor->esPersonal() && $actor->puede(Permiso::PedidoVer))
            || $actor->puede(Permiso::MesaAtender);

        if (! $autorizado) {
            abort(403, 'No tienes permiso para consultar el tablero de cocina.');
        }

        $estacionesQuery = DB::table('estaciones_preparacion')
            ->where('activa', 1)
            ->orderBy('id');

        if ($estacionId !== null) {
            $estacionesQuery->where('id', $estacionId);
        }

        $estacionesRows = $estacionesQuery->get();

        $estadosVisibles = [
            EstadoPreparacion::Registrada->value,
            EstadoPreparacion::Aceptada->value,
            EstadoPreparacion::EnPreparacion->value,
            EstadoPreparacion::Lista->value,
        ];
        if ($incluirServidas) {
            $estadosVisibles[] = EstadoPreparacion::Servida->value;
        }

        $estadosPedidoExcluidos = [EstadoPedido::Cancelado->value, EstadoPedido::Rechazado->value];
        if (! $incluirServidas) {
            $estadosPedidoExcluidos[] = EstadoPedido::Entregado->value;
        }

        $prepQuery = DB::table('preparaciones')
            ->join('estaciones_preparacion', 'estaciones_preparacion.id', '=', 'preparaciones.estacion_id')
            ->join('detalles_pedido', 'detalles_pedido.id', '=', 'preparaciones.detalle_id')
            ->join('pedidos', 'pedidos.id', '=', 'detalles_pedido.pedido_id')
            ->leftJoin('cuentas', 'cuentas.id', '=', 'pedidos.cuenta_id')
            ->leftJoin('ocupaciones_mesa', function ($join): void {
                $join->on('ocupaciones_mesa.sesion_id', '=', 'cuentas.sesion_id')
                    ->whereNull('ocupaciones_mesa.fin_en');
            })
            ->leftJoin('mesas', 'mesas.id', '=', 'ocupaciones_mesa.mesa_id')
            ->whereNotIn('pedidos.estado', $estadosPedidoExcluidos)
            ->whereIn('preparaciones.estado', $estadosVisibles)
            ->orderBy('pedidos.creado_en')
            ->orderBy('preparaciones.id')
            ->select([
                'preparaciones.id',
                'preparaciones.detalle_id',
                'preparaciones.estacion_id',
                'preparaciones.cantidad',
                'preparaciones.estado',
                'preparaciones.inicio_en',
                'preparaciones.fin_en',
                'estaciones_preparacion.nombre as estacion_nombre',
                'detalles_pedido.pedido_id',
                'detalles_pedido.descripcion_snapshot',
                'detalles_pedido.observacion',
                'pedidos.canal as pedido_canal',
                'pedidos.modalidad as pedido_modalidad',
                'pedidos.estado as pedido_estado',
                'pedidos.creado_en as pedido_creado_en',
                'mesas.id as mesa_id',
                'mesas.codigo as mesa_codigo',
            ]);

        if ($estacionId !== null) {
            $prepQuery->where('preparaciones.estacion_id', $estacionId);
        }

        $filas = $prepQuery->get();

        $resumen = [
            'registradas' => 0,
            'aceptadas' => 0,
            'en_preparacion' => 0,
            'listas' => 0,
            'servidas' => 0,
        ];

        $porEstacion = [];
        $preparacionesPlanas = [];

        $ahoraTs = CarbonImmutable::now('UTC')->getTimestamp();
        foreach ($filas as $fila) {
            $mesaCodigo = $fila->mesa_codigo !== null ? trim((string) $fila->mesa_codigo) : null;
            $mesaEtiqueta = null;
            if ($mesaCodigo !== null && $mesaCodigo !== '') {
                $mesaEtiqueta = str_starts_with(mb_strtolower($mesaCodigo), 'mesa')
                    ? $mesaCodigo
                    : 'Mesa '.str_pad($mesaCodigo, 2, '0', STR_PAD_LEFT);
            }
            $creadoTs = CarbonImmutable::parse((string) $fila->pedido_creado_en, 'UTC')->getTimestamp();

            $item = [
                'id' => (int) $fila->id,
                'detalle_id' => (int) $fila->detalle_id,
                'pedido_id' => (int) $fila->pedido_id,
                'pedido_codigo' => 'P-'.str_pad((string) $fila->pedido_id, 6, '0', STR_PAD_LEFT),
                'pedido_estado' => (string) $fila->pedido_estado,
                'pedido_modalidad' => (string) $fila->pedido_modalidad,
                'pedido_canal' => (string) $fila->pedido_canal,
                'pedido_creado_en' => ApiRespuesta::fechaIso((string) $fila->pedido_creado_en),
                'segundos_en_cola' => max(0, $ahoraTs - $creadoTs),
                'estacion_id' => (int) $fila->estacion_id,
                'estacion_nombre' => (string) $fila->estacion_nombre,
                'descripcion_snapshot' => (string) $fila->descripcion_snapshot,
                'observacion' => $fila->observacion !== null ? (string) $fila->observacion : null,
                'cantidad' => (int) $fila->cantidad,
                'estado' => (string) $fila->estado,
                'inicio_en' => ApiRespuesta::fechaIso($fila->inicio_en),
                'fin_en' => ApiRespuesta::fechaIso($fila->fin_en),
                'mesa_id' => $fila->mesa_id !== null ? (int) $fila->mesa_id : null,
                'mesa_codigo' => $mesaCodigo,
                'mesa_etiqueta' => $mesaEtiqueta,
            ];

            match ($fila->estado) {
                EstadoPreparacion::Registrada->value => $resumen['registradas']++,
                EstadoPreparacion::Aceptada->value => $resumen['aceptadas']++,
                EstadoPreparacion::EnPreparacion->value => $resumen['en_preparacion']++,
                EstadoPreparacion::Lista->value => $resumen['listas']++,
                EstadoPreparacion::Servida->value => $resumen['servidas']++,
                default => null,
            };

            $porEstacion[(int) $fila->estacion_id][] = $item;
            $preparacionesPlanas[] = $item;
        }

        $estaciones = [];
        foreach ($estacionesRows as $est) {
            $id = (int) $est->id;
            $items = $porEstacion[$id] ?? [];
            $estaciones[] = [
                'id' => $id,
                'nombre' => (string) $est->nombre,
                'activa' => (bool) $est->activa,
                'pendientes' => count(array_filter($items, static fn (array $i): bool => in_array($i['estado'], [
                    EstadoPreparacion::Registrada->value,
                    EstadoPreparacion::Aceptada->value,
                ], true))),
                'en_preparacion' => count(array_filter($items, static fn (array $i): bool => $i['estado'] === EstadoPreparacion::EnPreparacion->value)),
                'listas' => count(array_filter($items, static fn (array $i): bool => $i['estado'] === EstadoPreparacion::Lista->value)),
                'preparaciones' => $items,
            ];
        }

        return [
            'estaciones' => $estaciones,
            'preparaciones' => $preparacionesPlanas,
            'resumen' => $resumen,
        ];
    }

    /**
     * Consulta autorizada de las preparaciones de un pedido con su historial de eventos.
     *
     * @return array{pedido_id: int, pedido_estado: string, modalidad: string, preparaciones: list<array<string, mixed>>}
     */
    public function preparacionesDePedido(int $pedidoId, Actor $actor): array
    {
        $pedido = DB::table('pedidos')->where('id', $pedidoId)->first();
        if ($pedido === null) {
            abort(404, 'El pedido solicitado no existe.');
        }

        $esPersonalAutorizado = $actor->esAdministrador()
            || ($actor->esPersonal() && (
                $actor->puede(Permiso::PedidoVer)
                || $actor->puede(Permiso::MesaAtender)
                || $actor->puede(Permiso::PreparacionActualizar)
                || $actor->puede(Permiso::DespachoActualizar)
            ));

        $esClienteTitular = $actor->clienteId !== null
            && $pedido->cliente_id !== null
            && (int) $pedido->cliente_id === $actor->clienteId
            && $actor->puede(Permiso::PedidoVer);

        if (! $esPersonalAutorizado && ! $esClienteTitular) {
            abort(403, 'No tienes autorización para consultar las preparaciones de este pedido.');
        }

        $filas = DB::table('preparaciones')
            ->join('detalles_pedido', 'detalles_pedido.id', '=', 'preparaciones.detalle_id')
            ->join('estaciones_preparacion', 'estaciones_preparacion.id', '=', 'preparaciones.estacion_id')
            ->where('detalles_pedido.pedido_id', $pedidoId)
            ->orderBy('preparaciones.id')
            ->select([
                'preparaciones.id',
                'preparaciones.detalle_id',
                'preparaciones.estacion_id',
                'preparaciones.cantidad',
                'preparaciones.estado',
                'preparaciones.inicio_en',
                'preparaciones.fin_en',
                'estaciones_preparacion.nombre as estacion_nombre',
                'detalles_pedido.descripcion_snapshot',
                'detalles_pedido.observacion',
            ])
            ->get();

        $prepIds = $filas->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $eventosPorPrep = [];

        if ($prepIds !== []) {
            $eventosRows = DB::table('eventos_preparacion')
                ->whereIn('preparacion_id', $prepIds)
                ->orderBy('id')
                ->get();

            foreach ($eventosRows as $ev) {
                $eventosPorPrep[(int) $ev->preparacion_id][] = [
                    'id' => (int) $ev->id,
                    'usuario_id' => (int) $ev->usuario_id,
                    'estado_nuevo' => (string) $ev->estado_nuevo,
                    'motivo' => $ev->motivo !== null ? (string) $ev->motivo : null,
                    'registrado_en' => ApiRespuesta::fechaIso((string) $ev->registrado_en),
                ];
            }
        }

        $preparaciones = [];
        foreach ($filas as $fila) {
            $id = (int) $fila->id;
            $preparaciones[] = [
                'id' => $id,
                'detalle_id' => (int) $fila->detalle_id,
                'estacion_id' => (int) $fila->estacion_id,
                'estacion_nombre' => (string) $fila->estacion_nombre,
                'descripcion_snapshot' => (string) $fila->descripcion_snapshot,
                'observacion' => $fila->observacion !== null ? (string) $fila->observacion : null,
                'cantidad' => (int) $fila->cantidad,
                'estado' => (string) $fila->estado,
                'inicio_en' => ApiRespuesta::fechaIso($fila->inicio_en),
                'fin_en' => ApiRespuesta::fechaIso($fila->fin_en),
                'eventos' => $eventosPorPrep[$id] ?? [],
            ];
        }

        return [
            'pedido_id' => (int) $pedido->id,
            'pedido_estado' => (string) $pedido->estado,
            'modalidad' => (string) $pedido->modalidad,
            'preparaciones' => $preparaciones,
        ];
    }

    /**
     * Avanza el estado de una preparación validando RBAC, transiciones permitidas y sincronización
     * estricta del pedido padre (RB-05 / QA-009).
     *
     * @return array{preparacion_id: int, estado: string, inicio_en: ?string, fin_en: ?string, pedido_id: int, pedido_estado: string}
     */
    public function actualizarEstadoPreparacion(
        int $preparacionId,
        EstadoPreparacion $nuevoEstado,
        Actor $actor,
        ?string $motivo = null,
    ): array {
        $puedeActualizar = $nuevoEstado === EstadoPreparacion::Servida
            ? ($actor->puede(Permiso::PreparacionActualizar) || $actor->puede(Permiso::MesaAtender))
            : $actor->puede(Permiso::PreparacionActualizar);

        if (! $puedeActualizar) {
            abort(403, 'No tienes permiso para actualizar el estado de esta preparación.');
        }

        return DB::transaction(function () use ($preparacionId, $nuevoEstado, $actor, $motivo): array {
            $preparacion = DB::table('preparaciones')->where('id', $preparacionId)->lockForUpdate()->first();
            if ($preparacion === null) {
                abort(404, 'La preparación solicitada no existe.');
            }

            $detalle = DB::table('detalles_pedido')->where('id', $preparacion->detalle_id)->first();
            if ($detalle === null) {
                abort(404, 'El detalle asociado a la preparación no existe.');
            }

            $pedido = DB::table('pedidos')->where('id', $detalle->pedido_id)->lockForUpdate()->first();
            if ($pedido === null) {
                abort(404, 'El pedido asociado a la preparación no existe.');
            }

            if (in_array($pedido->estado, [EstadoPedido::Cancelado->value, EstadoPedido::Rechazado->value], true)
                && $nuevoEstado !== EstadoPreparacion::Cancelada) {
                abort(409, 'No se puede avanzar una preparación perteneciente a un pedido cancelado o rechazado.');
            }

            $estadoActual = EstadoPreparacion::from((string) $preparacion->estado);
            if (! $estadoActual->puedePasarA($nuevoEstado)) {
                abort(409, sprintf(
                    'Transición de preparación no permitida: %s → %s.',
                    $estadoActual->value,
                    $nuevoEstado->value,
                ));
            }

            $ahora = CarbonImmutable::now('UTC');
            $inicioExistente = $preparacion->inicio_en !== null
                ? CarbonImmutable::parse((string) $preparacion->inicio_en, 'UTC')
                : null;
            $finExistente = $preparacion->fin_en !== null
                ? CarbonImmutable::parse((string) $preparacion->fin_en, 'UTC')
                : null;

            $inicioNuevo = $inicioExistente;
            $finNuevo = $finExistente;

            if (in_array($nuevoEstado, [EstadoPreparacion::Aceptada, EstadoPreparacion::EnPreparacion], true)) {
                $inicioNuevo = $inicioExistente ?? $ahora;
            } elseif ($nuevoEstado === EstadoPreparacion::Lista) {
                $inicioNuevo = $inicioExistente ?? $ahora;
                $finNuevo = $ahora->lessThan($inicioNuevo) ? $inicioNuevo : $ahora;
            } elseif ($nuevoEstado === EstadoPreparacion::Servida) {
                $inicioNuevo = $inicioExistente ?? $ahora;
                $finNuevo = $finExistente ?? ($ahora->lessThan($inicioNuevo) ? $inicioNuevo : $ahora);
            } elseif ($nuevoEstado === EstadoPreparacion::Cancelada) {
                if ($inicioExistente !== null) {
                    $finNuevo = $ahora->lessThan($inicioExistente) ? $inicioExistente : $ahora;
                }
            }

            DB::table('preparaciones')->where('id', $preparacionId)->update([
                'estado' => $nuevoEstado->value,
                'inicio_en' => $inicioNuevo !== null ? $this->formatoUtc($inicioNuevo) : null,
                'fin_en' => $finNuevo !== null ? $this->formatoUtc($finNuevo) : null,
            ]);

            $motivoLimpio = ($motivo !== null && trim($motivo) !== '')
                ? mb_substr(trim($motivo), 0, 240)
                : null;

            DB::table('eventos_preparacion')->insert([
                'preparacion_id' => $preparacionId,
                'usuario_id' => $actor->usuarioId,
                'estado_nuevo' => $nuevoEstado->value,
                'motivo' => $motivoLimpio,
                'registrado_en' => $this->formatoUtc($ahora),
            ]);

            $todas = DB::table('preparaciones')
                ->join('detalles_pedido', 'detalles_pedido.id', '=', 'preparaciones.detalle_id')
                ->where('detalles_pedido.pedido_id', $pedido->id)
                ->select('preparaciones.*')
                ->lockForUpdate()
                ->get();

            $estadoPedidoFinal = $this->sincronizarEstadoPedido($pedido, $todas, $actor->usuarioId, $ahora);

            $this->auditoria->registrar(
                $actor->usuarioId,
                'cocina.preparacion_actualizada',
                'preparaciones',
                $preparacionId,
                [
                    'pedido_id' => (int) $pedido->id,
                    'estado_anterior' => $estadoActual->value,
                    'estado_nuevo' => $nuevoEstado->value,
                    'pedido_estado' => $estadoPedidoFinal->value,
                ],
            );

            return [
                'preparacion_id' => $preparacionId,
                'estado' => $nuevoEstado->value,
                'inicio_en' => ApiRespuesta::fechaIso($inicioNuevo),
                'fin_en' => ApiRespuesta::fechaIso($finNuevo),
                'pedido_id' => (int) $pedido->id,
                'pedido_estado' => $estadoPedidoFinal->value,
            ];
        });
    }

    /**
     * Sincroniza el estado del pedido padre a partir del conjunto de sus preparaciones no canceladas (RB-05).
     *
     * @param  Collection<int, object>  $preparaciones
     */
    private function sincronizarEstadoPedido(
        object $pedido,
        Collection $preparaciones,
        int $usuarioId,
        CarbonImmutable $ahora,
    ): EstadoPedido {
        $estadoActual = EstadoPedido::from((string) $pedido->estado);
        $activas = $preparaciones->filter(
            static fn (object $p): bool => $p->estado !== EstadoPreparacion::Cancelada->value,
        );

        if ($activas->isEmpty() && $preparaciones->isNotEmpty()) {
            if ($estadoActual->puedePasarA(EstadoPedido::Cancelado)) {
                $this->aplicarCambioEstadoPedido(
                    (int) $pedido->id,
                    $estadoActual,
                    EstadoPedido::Cancelado,
                    $usuarioId,
                    'Todas las preparaciones del pedido fueron canceladas',
                    $ahora,
                );

                return EstadoPedido::Cancelado;
            }

            return $estadoActual;
        }

        $hayIniciadas = $activas->contains(
            static fn (object $p): bool => in_array($p->estado, [
                EstadoPreparacion::Aceptada->value,
                EstadoPreparacion::EnPreparacion->value,
                EstadoPreparacion::Lista->value,
                EstadoPreparacion::Servida->value,
            ], true),
        );

        if ($estadoActual === EstadoPedido::Confirmado && $hayIniciadas && $estadoActual->puedePasarA(EstadoPedido::EnPreparacion)) {
            $this->aplicarCambioEstadoPedido(
                (int) $pedido->id,
                $estadoActual,
                EstadoPedido::EnPreparacion,
                $usuarioId,
                'Preparación iniciada en estación KDS',
                $ahora,
            );
            $estadoActual = EstadoPedido::EnPreparacion;
        }

        $todasListasOServidas = $activas->isNotEmpty() && $activas->every(
            static fn (object $p): bool => in_array($p->estado, [
                EstadoPreparacion::Lista->value,
                EstadoPreparacion::Servida->value,
            ], true),
        );

        if ($todasListasOServidas && $estadoActual === EstadoPedido::EnPreparacion && $estadoActual->puedePasarA(EstadoPedido::Listo)) {
            $this->aplicarCambioEstadoPedido(
                (int) $pedido->id,
                $estadoActual,
                EstadoPedido::Listo,
                $usuarioId,
                'Todas las estaciones completaron la preparación',
                $ahora,
            );
            $estadoActual = EstadoPedido::Listo;
        }

        $todasServidas = $activas->isNotEmpty() && $activas->every(
            static fn (object $p): bool => $p->estado === EstadoPreparacion::Servida->value,
        );

        if (
            $todasServidas
            && (string) $pedido->modalidad === ModalidadPedido::Salon->value
            && $estadoActual === EstadoPedido::Listo
            && $estadoActual->puedePasarA(EstadoPedido::Entregado)
        ) {
            $this->aplicarCambioEstadoPedido(
                (int) $pedido->id,
                $estadoActual,
                EstadoPedido::Entregado,
                $usuarioId,
                'Todas las preparaciones fueron servidas en mesa',
                $ahora,
            );
            $estadoActual = EstadoPedido::Entregado;
        }

        return $estadoActual;
    }

    private function aplicarCambioEstadoPedido(
        int $pedidoId,
        EstadoPedido $anterior,
        EstadoPedido $nuevo,
        int $usuarioId,
        string $motivo,
        CarbonImmutable $ahora,
    ): void {
        DB::table('pedidos')->where('id', $pedidoId)->update([
            'estado' => $nuevo->value,
        ]);

        DB::table('eventos_pedido')->insert([
            'pedido_id' => $pedidoId,
            'usuario_id' => $usuarioId,
            'estado_anterior' => $anterior->value,
            'estado_nuevo' => $nuevo->value,
            'motivo' => mb_substr($motivo, 0, 255),
            'ocurrido_en' => $this->formatoUtc($ahora),
        ]);
    }

    private function formatoUtc(DateTimeInterface $instante): string
    {
        return CarbonImmutable::instance($instante)->utc()->format('Y-m-d H:i:s.u');
    }
}
