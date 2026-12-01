<?php

namespace App\Services\Despacho;

use App\Contracts\Desego\PagosContrato;
use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Auditoria;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoDespacho;
use App\Support\Desego\Domain\EstadoPago;
use App\Support\Desego\Domain\EstadoPedido;
use App\Support\Desego\Domain\EstadoPreparacion;
use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\MedioPago;
use App\Support\Desego\Domain\ModalidadPedido;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\Rol;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Servicio de dominio M08: Despacho, zonas de reparto, incidencias y liquidación de efectivo.
 */
class DespachoService
{
    public function __construct(private Auditoria $auditoria) {}

    /**
     * Lista las zonas de reparto configuradas en `zonas_reparto`.
     *
     * @return list<array{id: int, nombre: string, tarifa: string, activa: bool}>
     */
    public function listarZonas(bool $soloActivas = false): array
    {
        $query = DB::table('zonas_reparto')->orderBy('nombre')->orderBy('id');
        if ($soloActivas) {
            $query->where('activa', 1);
        }

        $zonas = [];
        foreach ($query->get() as $fila) {
            $zonas[] = [
                'id' => (int) $fila->id,
                'nombre' => (string) $fila->nombre,
                'tarifa' => ApiRespuesta::monto((string) $fila->tarifa),
                'activa' => (bool) $fila->activa,
            ];
        }

        return $zonas;
    }

    /**
     * Crea una nueva zona de reparto en `zonas_reparto`.
     *
     * @param  array{nombre: string, tarifa: float|int|string, activa?: bool|int}  $datos
     * @return array{id: int, nombre: string, tarifa: string, activa: bool}
     */
    public function crearZona(array $datos, Actor $actor): array
    {
        $this->autorizarDespachoOConfiguracion($actor);

        $nombre = trim((string) ($datos['nombre'] ?? ''));
        if ($nombre === '' || mb_strlen($nombre) > 110) {
            abort(422, 'El nombre de la zona de reparto es obligatorio y no puede exceder 110 caracteres.');
        }

        $tarifa = round((float) ($datos['tarifa'] ?? -1), 2);
        if ($tarifa < 0) {
            abort(422, 'La tarifa de reparto no puede ser negativa.');
        }

        $activa = array_key_exists('activa', $datos) ? ((bool) $datos['activa'] ? 1 : 0) : 1;

        return DB::transaction(function () use ($nombre, $tarifa, $activa, $actor): array {
            if (DB::table('zonas_reparto')->where('nombre', $nombre)->exists()) {
                abort(409, 'Ya existe una zona de reparto con ese nombre.');
            }

            $zonaId = (int) DB::table('zonas_reparto')->insertGetId([
                'nombre' => $nombre,
                'tarifa' => ApiRespuesta::monto($tarifa),
                'activa' => $activa,
            ]);

            $this->auditoria->registrar(
                $actor->usuarioId,
                'despacho.zona_creada',
                'zonas_reparto',
                $zonaId,
                ['nombre' => $nombre, 'tarifa' => ApiRespuesta::monto($tarifa), 'activa' => (bool) $activa],
            );

            return [
                'id' => $zonaId,
                'nombre' => $nombre,
                'tarifa' => ApiRespuesta::monto($tarifa),
                'activa' => (bool) $activa,
            ];
        });
    }

    /**
     * Actualiza una zona de reparto existente.
     *
     * @param  array{nombre?: string, tarifa?: float|int|string, activa?: bool|int}  $datos
     * @return array{id: int, nombre: string, tarifa: string, activa: bool}
     */
    public function actualizarZona(int $zonaId, array $datos, Actor $actor): array
    {
        $this->autorizarDespachoOConfiguracion($actor);

        return DB::transaction(function () use ($zonaId, $datos, $actor): array {
            $zona = DB::table('zonas_reparto')->where('id', $zonaId)->lockForUpdate()->first();
            if ($zona === null) {
                abort(404, 'La zona de reparto solicitada no existe.');
            }

            $nombre = array_key_exists('nombre', $datos) ? trim((string) $datos['nombre']) : (string) $zona->nombre;
            if ($nombre === '' || mb_strlen($nombre) > 110) {
                abort(422, 'El nombre de la zona de reparto es obligatorio y no puede exceder 110 caracteres.');
            }

            $duplicada = DB::table('zonas_reparto')
                ->where('nombre', $nombre)
                ->where('id', '<>', $zonaId)
                ->exists();
            if ($duplicada) {
                abort(409, 'Ya existe otra zona de reparto con ese nombre.');
            }

            $tarifa = array_key_exists('tarifa', $datos) ? round((float) $datos['tarifa'], 2) : (float) $zona->tarifa;
            if ($tarifa < 0) {
                abort(422, 'La tarifa de reparto no puede ser negativa.');
            }

            $activa = array_key_exists('activa', $datos) ? ((bool) $datos['activa'] ? 1 : 0) : (int) $zona->activa;

            DB::table('zonas_reparto')->where('id', $zonaId)->update([
                'nombre' => $nombre,
                'tarifa' => ApiRespuesta::monto($tarifa),
                'activa' => $activa,
            ]);

            $this->auditoria->registrar(
                $actor->usuarioId,
                'despacho.zona_actualizada',
                'zonas_reparto',
                $zonaId,
                ['nombre' => $nombre, 'tarifa' => ApiRespuesta::monto($tarifa), 'activa' => (bool) $activa],
            );

            return [
                'id' => $zonaId,
                'nombre' => $nombre,
                'tarifa' => ApiRespuesta::monto($tarifa),
                'activa' => (bool) $activa,
            ];
        });
    }

    /**
     * Activa o pausa una zona de reparto.
     *
     * @return array{id: int, nombre: string, tarifa: string, activa: bool}
     */
    public function cambiarEstadoZona(int $zonaId, bool $activa, Actor $actor): array
    {
        return $this->actualizarZona($zonaId, ['activa' => $activa], $actor);
    }

    /**
     * Lista los despachos con sus pedidos, zonas, repartidores e incidencias.
     *
     * @return list<array<string, mixed>>
     */
    public function listarDespachos(Actor $actor, ?string $estado = null): array
    {
        if (! $actor->puede(Permiso::DespachoActualizar) && ! ($actor->esPersonal() && $actor->puede(Permiso::PedidoVer))) {
            abort(403, 'No tienes permiso para consultar los despachos.');
        }

        $query = DB::table('despachos')
            ->join('pedidos', 'pedidos.id', '=', 'despachos.pedido_id')
            ->join('zonas_reparto', 'zonas_reparto.id', '=', 'despachos.zona_id')
            ->leftJoin('clientes', 'clientes.id', '=', 'pedidos.cliente_id')
            ->leftJoin('empleados', 'empleados.id', '=', 'despachos.repartidor_id')
            ->orderByDesc('despachos.id')
            ->select([
                'despachos.*',
                'pedidos.estado as pedido_estado',
                'pedidos.cuenta_id as cuenta_id',
                'pedidos.creado_en as pedido_creado_en',
                'zonas_reparto.nombre as zona_nombre',
                'clientes.nombre as cliente_nombre',
                'clientes.telefono as cliente_telefono',
                'empleados.nombre as repartidor_nombre',
            ]);

        if ($estado !== null && $estado !== '') {
            $query->where('despachos.estado', $estado);
        }

        $filas = $query->limit(200)->get();
        if ($filas->isEmpty()) {
            return [];
        }

        $despachoIds = $filas->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $pedidoIds = $filas->pluck('pedido_id')->map(static fn ($id): int => (int) $id)->all();

        $incidenciasPorDespacho = [];
        $incRows = DB::table('incidencias_despacho')
            ->whereIn('despacho_id', $despachoIds)
            ->orderByDesc('id')
            ->get();
        foreach ($incRows as $inc) {
            $incidenciasPorDespacho[(int) $inc->despacho_id][] = [
                'id' => (int) $inc->id,
                'categoria' => (string) $inc->categoria,
                'detalle' => (string) $inc->detalle,
                'reportada_por' => $inc->reportada_por !== null ? (int) $inc->reportada_por : null,
                'registrada_en' => ApiRespuesta::fechaIso((string) $inc->registrada_en),
                'resuelta_en' => ApiRespuesta::fechaIso($inc->resuelta_en),
            ];
        }

        $detallesPorPedido = [];
        $detRows = DB::table('detalles_pedido')
            ->whereIn('pedido_id', $pedidoIds)
            ->orderBy('id')
            ->get();
        foreach ($detRows as $det) {
            $detallesPorPedido[(int) $det->pedido_id][] = $det;
        }

        $detalleIds = $detRows->pluck('id')->map(static fn (mixed $v): int => (int) $v)->all();
        $extrasPorDetalle = [];
        if ($detalleIds !== []) {
            $extrasRows = DB::table('opciones_detalle_pedido')
                ->whereIn('detalle_id', $detalleIds)
                ->groupBy('detalle_id')
                ->selectRaw('detalle_id, COALESCE(SUM(cantidad * precio_unitario), 0) as extra')
                ->pluck('extra', 'detalle_id');
            foreach ($extrasRows as $did => $extraVal) {
                $extrasPorDetalle[(int) $did] = (float) $extraVal;
            }
        }

        $cuentaIds = $filas->pluck('cuenta_id')->map(static fn (mixed $v): int => (int) $v)->unique()->all();
        $cuentasPagadas = $cuentaIds !== []
            ? DB::table('cuentas')->whereIn('id', $cuentaIds)->where('estado', 'pagada')->pluck('id')->flip()->all()
            : [];

        $resultado = [];
        foreach ($filas as $fila) {
            $despachoId = (int) $fila->id;
            $pedidoId = (int) $fila->pedido_id;
            $resumenItems = [];
            $subtotalItems = 0.0;

            foreach ($detallesPorPedido[$pedidoId] ?? [] as $det) {
                $resumenItems[] = sprintf('%d × %s', (int) $det->cantidad, (string) $det->descripcion_snapshot);
                $extraUnit = $extrasPorDetalle[(int) $det->id] ?? 0.0;
                $subtotalItems += max(0.0, (float) $det->precio_unitario - (float) $det->descuento_unitario + $extraUnit) * (int) $det->cantidad;
            }

            $totalConEnvio = round($subtotalItems + (float) $fila->tarifa_aplicada, 2);

            $resultado[] = [
                'id' => $despachoId,
                'pedido_id' => $pedidoId,
                'pedido_codigo' => 'D-'.str_pad((string) $pedidoId, 6, '0', STR_PAD_LEFT),
                'pedido_estado' => (string) $fila->pedido_estado,
                'estado_pago' => isset($cuentasPagadas[(int) $fila->cuenta_id]) ? 'Pagado' : 'Pendiente',
                'cuenta_id' => (int) $fila->cuenta_id,
                'zona_id' => (int) $fila->zona_id,
                'zona_nombre' => (string) $fila->zona_nombre,
                'direccion_cliente_id' => $fila->direccion_cliente_id !== null ? (int) $fila->direccion_cliente_id : null,
                'direccion_snapshot' => (string) $fila->direccion_snapshot,
                'cliente_nombre' => $fila->cliente_nombre !== null ? (string) $fila->cliente_nombre : 'Cliente web',
                'cliente_telefono' => $fila->cliente_telefono !== null ? (string) $fila->cliente_telefono : null,
                'repartidor_id' => $fila->repartidor_id !== null ? (int) $fila->repartidor_id : null,
                'repartidor_nombre' => $fila->repartidor_nombre !== null ? (string) $fila->repartidor_nombre : null,
                'estado' => (string) $fila->estado,
                'tarifa_aplicada' => ApiRespuesta::monto((string) $fila->tarifa_aplicada),
                'total_estimado' => ApiRespuesta::monto($totalConEnvio),
                'resumen_productos' => implode(', ', $resumenItems),
                'empaquetado_por' => $fila->empaquetado_por !== null ? (int) $fila->empaquetado_por : null,
                'salida_en' => ApiRespuesta::fechaIso($fila->salida_en),
                'entrega_confirmada_por' => $fila->entrega_confirmada_por !== null ? (int) $fila->entrega_confirmada_por : null,
                'entregado_en' => ApiRespuesta::fechaIso($fila->entregado_en),
                'liquidado_por' => $fila->liquidado_por !== null ? (int) $fila->liquidado_por : null,
                'liquidado_en' => ApiRespuesta::fechaIso($fila->liquidado_en),
                'creado_en' => ApiRespuesta::fechaIso((string) $fila->pedido_creado_en),
                'incidencias' => $incidenciasPorDespacho[$despachoId] ?? [],
            ];
        }

        return $resultado;
    }

    /**
     * Lista los empleados activos habilitados como repartidores (`Rol::Despacho`).
     *
     * @return list<array{empleado_id: int, usuario_id: ?int, nombre: string}>
     */
    public function listarRepartidores(): array
    {
        $filas = DB::table('empleados')
            ->leftJoin('usuarios_roles', 'usuarios_roles.usuario_id', '=', 'empleados.usuario_id')
            ->leftJoin('roles', 'roles.id', '=', 'usuarios_roles.rol_id')
            ->where('empleados.estado', EstadoUsuario::Activo->value)
            ->where(function ($query): void {
                $query->where('roles.codigo', Rol::Despacho->value)
                    ->orWhere('empleados.cargo', Rol::Despacho->value);
            })
            ->distinct()
            ->orderBy('empleados.nombre')
            ->get(['empleados.id', 'empleados.usuario_id', 'empleados.nombre']);

        $repartidores = [];
        foreach ($filas as $fila) {
            $repartidores[] = [
                'empleado_id' => (int) $fila->id,
                'usuario_id' => $fila->usuario_id !== null ? (int) $fila->usuario_id : null,
                'nombre' => (string) $fila->nombre,
            ];
        }

        return $repartidores;
    }

    /**
     * Registra un despacho pendiente para un pedido de modalidad `delivery` si aún no existe.
     *
     * @return array{despacho_id: int, pedido_id: int, estado: string, tarifa_aplicada: string}
     */
    public function crearDespacho(
        int $pedidoId,
        int $zonaId,
        string $direccionSnapshot,
        Actor $actor,
        ?int $direccionClienteId = null,
        ?string $tarifaAplicada = null,
    ): array {
        $this->autorizarDespacho($actor);

        $direccionLimpia = trim($direccionSnapshot);
        if ($direccionLimpia === '' || mb_strlen($direccionLimpia) > 250) {
            abort(422, 'La dirección de entrega es obligatoria y no puede exceder 250 caracteres.');
        }

        return DB::transaction(function () use ($pedidoId, $zonaId, $direccionLimpia, $actor, $direccionClienteId, $tarifaAplicada): array {
            $pedido = DB::table('pedidos')->where('id', $pedidoId)->lockForUpdate()->first();
            if ($pedido === null) {
                abort(404, 'El pedido indicado no existe.');
            }
            if ($pedido->modalidad !== ModalidadPedido::Delivery->value) {
                abort(409, 'Solo se puede crear despacho para pedidos con modalidad delivery.');
            }
            if (DB::table('despachos')->where('pedido_id', $pedidoId)->exists()) {
                abort(409, 'Este pedido ya tiene un registro de despacho asociado.');
            }

            $zona = DB::table('zonas_reparto')->where('id', $zonaId)->first();
            if ($zona === null || ! (bool) $zona->activa) {
                abort(422, 'La zona de reparto seleccionada no existe o no se encuentra activa.');
            }

            $tarifa = $tarifaAplicada !== null ? round((float) $tarifaAplicada, 2) : (float) $zona->tarifa;
            if ($tarifa < 0) {
                abort(422, 'La tarifa aplicada no puede ser negativa.');
            }

            $despachoId = (int) DB::table('despachos')->insertGetId([
                'pedido_id' => $pedidoId,
                'zona_id' => $zonaId,
                'direccion_cliente_id' => $direccionClienteId,
                'direccion_snapshot' => $direccionLimpia,
                'repartidor_id' => null,
                'estado' => EstadoDespacho::Pendiente->value,
                'empaquetado_por' => null,
                'salida_en' => null,
                'tarifa_aplicada' => ApiRespuesta::monto($tarifa),
                'entrega_confirmada_por' => null,
                'liquidado_por' => null,
                'liquidado_en' => null,
                'entregado_en' => null,
            ]);

            $this->auditoria->registrar(
                $actor->usuarioId,
                'despacho.creado',
                'despachos',
                $despachoId,
                ['pedido_id' => $pedidoId, 'zona_id' => $zonaId, 'tarifa_aplicada' => ApiRespuesta::monto($tarifa)],
            );

            return [
                'despacho_id' => $despachoId,
                'pedido_id' => $pedidoId,
                'estado' => EstadoDespacho::Pendiente->value,
                'tarifa_aplicada' => ApiRespuesta::monto($tarifa),
            ];
        });
    }

    /**
     * Marca el despacho como `empaquetado` registrando `empaquetado_por` tras verificar que cocina terminó.
     *
     * @return array{despacho_id: int, pedido_id: int, estado: string, empaquetado_por: int}
     */
    public function empaquetar(int $despachoId, Actor $actor): array
    {
        $this->autorizarDespacho($actor);

        return DB::transaction(function () use ($despachoId, $actor): array {
            $despacho = DB::table('despachos')->where('id', $despachoId)->lockForUpdate()->first();
            if ($despacho === null) {
                abort(404, 'El despacho solicitado no existe.');
            }
            if ($despacho->estado !== EstadoDespacho::Pendiente->value) {
                abort(409, 'Solo se puede empaquetar un despacho en estado pendiente.');
            }

            $pedido = DB::table('pedidos')->where('id', $despacho->pedido_id)->lockForUpdate()->first();
            if ($pedido === null) {
                abort(404, 'El pedido asociado al despacho no existe.');
            }
            if ($pedido->estado !== EstadoPedido::Listo->value) {
                abort(409, 'El pedido debe encontrarse listo en cocina antes de empaquetarse para despacho.');
            }

            $preparacionesPendientes = DB::table('preparaciones')
                ->join('detalles_pedido', 'detalles_pedido.id', '=', 'preparaciones.detalle_id')
                ->where('detalles_pedido.pedido_id', $pedido->id)
                ->whereNotIn('preparaciones.estado', [
                    EstadoPreparacion::Lista->value,
                    EstadoPreparacion::Servida->value,
                    EstadoPreparacion::Cancelada->value,
                ])
                ->exists();

            if ($preparacionesPendientes) {
                abort(409, 'Aún existen preparaciones pendientes en cocina para este pedido.');
            }

            DB::table('despachos')->where('id', $despachoId)->update([
                'estado' => EstadoDespacho::Empaquetado->value,
                'empaquetado_por' => $actor->usuarioId,
            ]);

            $this->auditoria->registrar(
                $actor->usuarioId,
                'despacho.empaquetado',
                'despachos',
                $despachoId,
                ['pedido_id' => (int) $pedido->id],
            );

            return [
                'despacho_id' => $despachoId,
                'pedido_id' => (int) $pedido->id,
                'estado' => EstadoDespacho::Empaquetado->value,
                'empaquetado_por' => $actor->usuarioId,
            ];
        });
    }

    /**
     * Asigna repartidor (`empleados.id`) y marca la salida a ruta (`en_ruta`, `salida_en`).
     *
     * @return array{despacho_id: int, pedido_id: int, estado: string, repartidor_id: int, salida_en: string}
     */
    public function salirARuta(int $despachoId, int $repartidorId, Actor $actor): array
    {
        $this->autorizarDespacho($actor);

        return DB::transaction(function () use ($despachoId, $repartidorId, $actor): array {
            $despacho = DB::table('despachos')->where('id', $despachoId)->lockForUpdate()->first();
            if ($despacho === null) {
                abort(404, 'El despacho solicitado no existe.');
            }
            if (! in_array($despacho->estado, [EstadoDespacho::Empaquetado->value, EstadoDespacho::Fallido->value], true)) {
                abort(409, 'El despacho debe estar empaquetado antes de salir a ruta.');
            }

            $empleado = DB::table('empleados')
                ->where('id', $repartidorId)
                ->where('estado', EstadoUsuario::Activo->value)
                ->first();

            if ($empleado === null) {
                abort(422, 'El repartidor indicado no existe o no se encuentra activo.');
            }

            $pedido = DB::table('pedidos')->where('id', $despacho->pedido_id)->lockForUpdate()->first();
            if ($pedido === null || $pedido->estado !== EstadoPedido::Listo->value) {
                abort(409, 'El pedido debe encontrarse listo para salir a ruta.');
            }

            $ahora = CarbonImmutable::now('UTC');
            DB::table('despachos')->where('id', $despachoId)->update([
                'estado' => EstadoDespacho::EnRuta->value,
                'repartidor_id' => $repartidorId,
                'salida_en' => $this->formatoUtc($ahora),
            ]);

            $this->auditoria->registrar(
                $actor->usuarioId,
                'despacho.en_ruta',
                'despachos',
                $despachoId,
                [
                    'pedido_id' => (int) $pedido->id,
                    'repartidor_id' => $repartidorId,
                ],
            );

            return [
                'despacho_id' => $despachoId,
                'pedido_id' => (int) $pedido->id,
                'estado' => EstadoDespacho::EnRuta->value,
                'repartidor_id' => $repartidorId,
                'salida_en' => (string) ApiRespuesta::fechaIso($ahora),
            ];
        });
    }

    /**
     * Confirma la entrega al cliente (`entrega_confirmada_por`, `entregado_en` respetando `ck_despachos_2`)
     * y sincroniza `pedidos.estado = 'entregado'` + `eventos_pedido`.
     *
     * @return array{despacho_id: int, pedido_id: int, estado: string, pedido_estado: string, entrega_confirmada_por: int, entregado_en: string}
     */
    public function confirmarEntrega(int $despachoId, Actor $actor): array
    {
        $this->autorizarDespacho($actor);

        return DB::transaction(function () use ($despachoId, $actor): array {
            $despacho = DB::table('despachos')->where('id', $despachoId)->lockForUpdate()->first();
            if ($despacho === null) {
                abort(404, 'El despacho solicitado no existe.');
            }
            if ($despacho->estado !== EstadoDespacho::EnRuta->value) {
                abort(409, 'Solo se puede confirmar la entrega de un despacho que se encuentre en ruta.');
            }

            $pedido = DB::table('pedidos')->where('id', $despacho->pedido_id)->lockForUpdate()->first();
            if ($pedido === null) {
                abort(404, 'El pedido asociado al despacho no existe.');
            }

            $estadoPedidoActual = EstadoPedido::from((string) $pedido->estado);
            if ($estadoPedidoActual !== EstadoPedido::Entregado && ! $estadoPedidoActual->puedePasarA(EstadoPedido::Entregado)) {
                abort(409, sprintf('El pedido no puede pasar a entregado desde el estado %s.', $estadoPedidoActual->value));
            }

            $ahora = CarbonImmutable::now('UTC');
            $ahoraSql = $this->formatoUtc($ahora);

            DB::table('despachos')->where('id', $despachoId)->update([
                'estado' => EstadoDespacho::Entregado->value,
                'entrega_confirmada_por' => $actor->usuarioId,
                'entregado_en' => $ahoraSql,
            ]);

            if ($estadoPedidoActual !== EstadoPedido::Entregado) {
                DB::table('pedidos')->where('id', $pedido->id)->update([
                    'estado' => EstadoPedido::Entregado->value,
                ]);
                $detIds = DB::table('detalles_pedido')->where('pedido_id', $pedido->id)->pluck('id');
                if ($detIds->isNotEmpty()) {
                    DB::table('preparaciones')
                        ->whereIn('detalle_id', $detIds)
                        ->where('estado', 'lista')
                        ->update(['estado' => 'servida']);
                }
                DB::table('eventos_pedido')->insert([
                    'pedido_id' => (int) $pedido->id,
                    'usuario_id' => $actor->usuarioId,
                    'estado_anterior' => $estadoPedidoActual->value,
                    'estado_nuevo' => EstadoPedido::Entregado->value,
                    'motivo' => 'Entrega confirmada en despacho',
                    'ocurrido_en' => $ahoraSql,
                ]);
            }

            $this->auditoria->registrar(
                $actor->usuarioId,
                'despacho.entregado',
                'despachos',
                $despachoId,
                ['pedido_id' => (int) $pedido->id],
            );

            return [
                'despacho_id' => $despachoId,
                'pedido_id' => (int) $pedido->id,
                'estado' => EstadoDespacho::Entregado->value,
                'pedido_estado' => EstadoPedido::Entregado->value,
                'entrega_confirmada_por' => $actor->usuarioId,
                'entregado_en' => (string) ApiRespuesta::fechaIso($ahora),
            ];
        });
    }

    /**
     * Registra una incidencia en `incidencias_despacho` y opcionalmente marca el despacho como `fallido`.
     *
     * @return array{incidencia_id: int, despacho_id: int, categoria: string, estado_despacho: string, registrada_en: string}
     */
    public function registrarIncidencia(
        int $despachoId,
        string $categoria,
        string $detalle,
        Actor $actor,
        bool $marcarFallido = false,
    ): array {
        $this->autorizarDespacho($actor);

        $categoriaLimpia = trim($categoria);
        $detalleLimpio = trim($detalle);
        if ($categoriaLimpia === '' || mb_strlen($categoriaLimpia) > 65) {
            abort(422, 'La categoría de la incidencia es obligatoria y no puede exceder 65 caracteres.');
        }
        if ($detalleLimpio === '' || mb_strlen($detalleLimpio) > 2000) {
            abort(422, 'El detalle de la incidencia es obligatorio.');
        }

        return DB::transaction(function () use ($despachoId, $categoriaLimpia, $detalleLimpio, $actor, $marcarFallido): array {
            $despacho = DB::table('despachos')->where('id', $despachoId)->lockForUpdate()->first();
            if ($despacho === null) {
                abort(404, 'El despacho solicitado no existe.');
            }
            if ($despacho->estado === EstadoDespacho::Cancelado->value) {
                abort(409, 'No se pueden registrar incidencias sobre un despacho cancelado.');
            }

            $ahora = CarbonImmutable::now('UTC');
            $incidenciaId = (int) DB::table('incidencias_despacho')->insertGetId([
                'despacho_id' => $despachoId,
                'reportada_por' => $actor->usuarioId,
                'categoria' => $categoriaLimpia,
                'detalle' => $detalleLimpio,
                'registrada_en' => $this->formatoUtc($ahora),
                'resuelta_en' => null,
            ]);

            $nuevoEstado = (string) $despacho->estado;
            if ($marcarFallido && in_array($nuevoEstado, [EstadoDespacho::Empaquetado->value, EstadoDespacho::EnRuta->value], true)) {
                $nuevoEstado = EstadoDespacho::Fallido->value;
                DB::table('despachos')->where('id', $despachoId)->update([
                    'estado' => $nuevoEstado,
                ]);
            }

            $this->auditoria->registrar(
                $actor->usuarioId,
                'despacho.incidencia_registrada',
                'incidencias_despacho',
                $incidenciaId,
                [
                    'despacho_id' => $despachoId,
                    'categoria' => $categoriaLimpia,
                    'estado_despacho' => $nuevoEstado,
                ],
            );

            return [
                'incidencia_id' => $incidenciaId,
                'despacho_id' => $despachoId,
                'categoria' => $categoriaLimpia,
                'estado_despacho' => $nuevoEstado,
                'registrada_en' => (string) ApiRespuesta::fechaIso($ahora),
            ];
        });
    }

    /**
     * Marca una incidencia de despacho como resuelta (`resuelta_en`).
     *
     * @return array{incidencia_id: int, despacho_id: int, resuelta_en: string}
     */
    public function resolverIncidencia(int $incidenciaId, Actor $actor): array
    {
        $this->autorizarDespacho($actor);

        return DB::transaction(function () use ($incidenciaId, $actor): array {
            $incidencia = DB::table('incidencias_despacho')->where('id', $incidenciaId)->lockForUpdate()->first();
            if ($incidencia === null) {
                abort(404, 'La incidencia de despacho no existe.');
            }
            if ($incidencia->resuelta_en !== null) {
                abort(409, 'La incidencia ya fue resuelta previamente.');
            }

            $ahora = CarbonImmutable::now('UTC');
            DB::table('incidencias_despacho')->where('id', $incidenciaId)->update([
                'resuelta_en' => $this->formatoUtc($ahora),
            ]);

            $this->auditoria->registrar(
                $actor->usuarioId,
                'despacho.incidencia_resuelta',
                'incidencias_despacho',
                $incidenciaId,
                ['despacho_id' => (int) $incidencia->despacho_id],
            );

            return [
                'incidencia_id' => $incidenciaId,
                'despacho_id' => (int) $incidencia->despacho_id,
                'resuelta_en' => (string) ApiRespuesta::fechaIso($ahora),
            ];
        });
    }

    /**
     * Liquida el cobro en efectivo de un despacho entregado actualizando atómicamente
     * `liquidado_por` y `liquidado_en` para cumplir `ck_despachos_3`.
     *
     * Si se envía `$montoEfectivo` y aún no existe cobro aprobado para el despacho, delega el registro
     * del pago presencial en {@see PagosContrato::registrarCobroPresencial()}.
     *
     * @return array{despacho_id: int, pedido_id: int, liquidado_por: int, liquidado_en: string, pago_id: ?int}
     */
    public function liquidarCobroEfectivo(
        int $despachoId,
        Actor $actor,
        ?string $montoEfectivo = null,
        ?string $claveIdempotencia = null,
    ): array {
        if (! $actor->puede(Permiso::DespachoActualizar) && ! $actor->puede(Permiso::CajaCobrar)) {
            abort(403, 'No tienes permiso para liquidar cobros de despacho.');
        }

        return DB::transaction(function () use ($despachoId, $actor, $montoEfectivo, $claveIdempotencia): array {
            $despacho = DB::table('despachos')->where('id', $despachoId)->lockForUpdate()->first();
            if ($despacho === null) {
                abort(404, 'El despacho solicitado no existe.');
            }
            if ($despacho->estado !== EstadoDespacho::Entregado->value) {
                abort(409, 'Solo se puede liquidar un despacho cuya entrega ya fue confirmada.');
            }
            if ($despacho->liquidado_en !== null || $despacho->liquidado_por !== null) {
                abort(409, 'El cobro de este despacho ya fue liquidado.');
            }

            $pedido = DB::table('pedidos')->where('id', $despacho->pedido_id)->lockForUpdate()->first();
            if ($pedido === null) {
                abort(404, 'El pedido asociado al despacho no existe.');
            }

            $pagoExistente = DB::table('pagos')
                ->where('despacho_id', $despachoId)
                ->where('estado', EstadoPago::Aprobado->value)
                ->first();

            $pagoId = $pagoExistente !== null ? (int) $pagoExistente->id : null;

            if ($pagoId === null) {
                if ($montoEfectivo !== null && (float) $montoEfectivo > 0) {
                    if (! app()->bound(PagosContrato::class)) {
                        abort(409, 'El servicio de pagos no está disponible para registrar el cobro en efectivo.');
                    }
                    $cobro = app(PagosContrato::class)->registrarCobroPresencial(
                        cuentaId: (int) $pedido->cuenta_id,
                        medio: MedioPago::Efectivo,
                        monto: ApiRespuesta::monto($montoEfectivo),
                        claveIdempotencia: $claveIdempotencia ?? ('liquidacion-despacho-'.$despachoId),
                        actor: $actor,
                        despachoId: $despachoId,
                        recaudadoPorEmpleadoId: $despacho->repartidor_id !== null ? (int) $despacho->repartidor_id : null,
                    );
                    $pagoId = (int) $cobro['pago_id'];
                } elseif (app()->bound(PagosContrato::class) && (float) app(PagosContrato::class)->saldoExigible((int) $pedido->cuenta_id) > 0.009) {
                    abort(422, 'Debes indicar el monto en efectivo recaudado para liquidar una cuenta con saldo pendiente.');
                }
            }

            $ahora = CarbonImmutable::now('UTC');
            DB::table('despachos')->where('id', $despachoId)->update([
                'liquidado_por' => $actor->usuarioId,
                'liquidado_en' => $this->formatoUtc($ahora),
            ]);

            $this->auditoria->registrar(
                $actor->usuarioId,
                'despacho.liquidado',
                'despachos',
                $despachoId,
                [
                    'pedido_id' => (int) $pedido->id,
                    'pago_id' => $pagoId,
                ],
            );

            return [
                'despacho_id' => $despachoId,
                'pedido_id' => (int) $pedido->id,
                'liquidado_por' => $actor->usuarioId,
                'liquidado_en' => (string) ApiRespuesta::fechaIso($ahora),
                'pago_id' => $pagoId,
            ];
        });
    }

    private function autorizarDespacho(Actor $actor): void
    {
        if (! $actor->puede(Permiso::DespachoActualizar)) {
            abort(403, 'No tienes permiso para gestionar operaciones de despacho.');
        }
    }

    private function autorizarDespachoOConfiguracion(Actor $actor): void
    {
        if (! $actor->puede(Permiso::DespachoActualizar) && ! $actor->puede(Permiso::ConfiguracionAdministrar)) {
            abort(403, 'No tienes permiso para administrar zonas de reparto.');
        }
    }

    private function formatoUtc(DateTimeInterface $instante): string
    {
        return CarbonImmutable::instance($instante)->utc()->format('Y-m-d H:i:s.u');
    }
}
