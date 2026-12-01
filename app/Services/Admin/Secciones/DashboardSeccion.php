<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoCuenta;
use App\Support\Desego\Domain\EstadoDespacho;
use App\Support\Desego\Domain\EstadoMesa;
use App\Support\Desego\Domain\EstadoPago;
use App\Support\Desego\Domain\EstadoPedido;
use App\Support\Desego\Domain\EstadoPreparacion;
use App\Support\Desego\Domain\EstadoReserva;
use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\ModalidadPedido;
use App\Support\Desego\Domain\Permiso;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Vista general del panel administrativo (`dashboard`), filtrando métricas según los permisos efectivos del actor.
 */
class DashboardSeccion implements SeccionAdmin
{
    public function clave(): string
    {
        return 'dashboard';
    }

    public function titulo(): string
    {
        return 'Vista general';
    }

    public function permiso(): Permiso
    {
        return Permiso::PedidoVer;
    }

    public function orden(): int
    {
        return 10;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        abort_unless($actor->puede($this->permiso()), 403);

        $ahoraLima = CarbonImmutable::now('America/Lima');
        $hoyInicioUtc = $ahoraLima->startOfDay()->setTimezone('UTC')->format('Y-m-d H:i:s.u');
        $mananaInicioUtc = $ahoraLima->addDay()->startOfDay()->setTimezone('UTC')->format('Y-m-d H:i:s.u');
        $mesInicioUtc = $ahoraLima->startOfMonth()->startOfDay()->setTimezone('UTC')->format('Y-m-d H:i:s.u');
        $hace7DiasInicioUtc = $ahoraLima->subDays(6)->startOfDay()->setTimezone('UTC')->format('Y-m-d H:i:s.u');

        $verFinanzas = $actor->puede(Permiso::ReporteVer)
            || $actor->puede(Permiso::CajaCobrar)
            || $actor->puede(Permiso::CajaConciliar);
        $verReservas = $actor->puede(Permiso::ReservaVer);
        $verClientes = $actor->puede(Permiso::ClienteVer);
        $verSalon = $actor->puede(Permiso::MesaAtender) || $actor->puede(Permiso::MesaLimpiar);
        $verCocina = $actor->puede(Permiso::PreparacionActualizar);

        $estadosActivosPedido = [
            EstadoPedido::PendienteConfirmacion->value,
            EstadoPedido::Confirmado->value,
            EstadoPedido::EnPreparacion->value,
            EstadoPedido::Listo->value,
        ];
        $estadosVenta = [
            EstadoPedido::Confirmado->value,
            EstadoPedido::EnPreparacion->value,
            EstadoPedido::Listo->value,
            EstadoPedido::Entregado->value,
        ];

        $pedidosHoy = (int) DB::table('pedidos')
            ->where('creado_en', '>=', $hoyInicioUtc)
            ->where('creado_en', '<', $mananaInicioUtc)
            ->where('estado', '<>', EstadoPedido::Borrador->value)
            ->count();

        $pedidosActivos = (int) DB::table('pedidos')
            ->whereIn('estado', $estadosActivosPedido)
            ->count();

        $pedidosRecientes = $this->consultarPedidosRecientes($verFinanzas);
        $porModalidad = $this->consultarPedidosPorModalidad($mesInicioUtc, $mananaInicioUtc, $estadosVenta, $verFinanzas);

        $resultado = [
            'permisos_bloques' => [
                'finanzas' => $verFinanzas,
                'reservas' => $verReservas,
                'clientes' => $verClientes,
                'salon' => $verSalon,
                'cocina' => $verCocina,
            ],
            'orders_today' => $pedidosHoy,
            'pending' => $pedidosActivos,
            'recent_orders' => $pedidosRecientes,
            'orders_by_modality' => $porModalidad,
            'sales' => null,
            'monthly_sales' => null,
            'daily_sales' => [],
            'top_products' => [],
            'pending_reservations' => null,
            'upcoming_reservations' => [],
            'customers' => null,
            'tables_summary' => null,
            'kitchen_summary' => null,
        ];

        if ($verFinanzas) {
            $resultado['sales'] = $this->calcularVentasRango($hoyInicioUtc, $mananaInicioUtc, $estadosVenta);
            $resultado['monthly_sales'] = $this->calcularVentasRango($mesInicioUtc, $mananaInicioUtc, $estadosVenta);
            $resultado['daily_sales'] = $this->serieUltimosDias($ahoraLima, $hace7DiasInicioUtc, $mananaInicioUtc, $estadosVenta);
            $resultado['top_products'] = $this->platosDestacados($mesInicioUtc, $mananaInicioUtc, $estadosVenta);
        }

        if ($verReservas) {
            $estadosReservaActivos = array_map(
                static fn (EstadoReserva $e): string => $e->value,
                EstadoReserva::activas(),
            );
            $ahoraUtc = now()->utc()->format('Y-m-d H:i:s.u');

            $resultado['pending_reservations'] = (int) DB::table('reservas')
                ->whereIn('estado', $estadosReservaActivos)
                ->where('fin_en', '>=', $ahoraUtc)
                ->count();

            $resultado['upcoming_reservations'] = DB::table('reservas')
                ->whereIn('estado', $estadosReservaActivos)
                ->where('inicio_en', '>=', $hoyInicioUtc)
                ->where('inicio_en', '<', $mananaInicioUtc)
                ->orderBy('inicio_en')
                ->limit(6)
                ->get(['id', 'contacto_nombre', 'personas', 'inicio_en', 'estado'])
                ->map(static fn (object $r): array => [
                    'id' => (int) $r->id,
                    'reservation_code' => 'RES-'.str_pad((string) $r->id, 5, '0', STR_PAD_LEFT),
                    'customer_name' => (string) $r->contacto_nombre,
                    'guest_count' => (int) $r->personas,
                    'reservation_at' => CarbonImmutable::parse((string) $r->inicio_en, 'UTC')->toIso8601String(),
                    'status' => (string) $r->estado,
                ])
                ->values()
                ->all();
        }

        if ($verClientes) {
            $resultado['customers'] = (int) DB::table('clientes')
                ->where('estado', EstadoUsuario::Activo->value)
                ->count();
        }

        if ($verSalon) {
            $conteosMesas = DB::table('mesas')
                ->groupBy('estado')
                ->selectRaw('estado, COUNT(id) AS cantidad')
                ->pluck('cantidad', 'estado');

            $libres = (int) ($conteosMesas[EstadoMesa::Libre->value] ?? 0);
            $ocupadas = (int) ($conteosMesas[EstadoMesa::Ocupada->value] ?? 0);
            $porLimpiar = (int) ($conteosMesas[EstadoMesa::PorLimpiar->value] ?? 0);

            $resultado['tables_summary'] = [
                'libre' => $libres,
                'ocupada' => $ocupadas,
                'por_limpiar' => $porLimpiar,
                'operativas' => $libres + $ocupadas + $porLimpiar,
            ];
        }

        if ($verCocina) {
            $conteosPrep = DB::table('preparaciones')
                ->whereIn('estado', [
                    EstadoPreparacion::Registrada->value,
                    EstadoPreparacion::Aceptada->value,
                    EstadoPreparacion::EnPreparacion->value,
                    EstadoPreparacion::Lista->value,
                ])
                ->groupBy('estado')
                ->selectRaw('estado, COUNT(id) AS cantidad')
                ->pluck('cantidad', 'estado');

            $reg = (int) ($conteosPrep[EstadoPreparacion::Registrada->value] ?? 0);
            $acep = (int) ($conteosPrep[EstadoPreparacion::Aceptada->value] ?? 0);
            $enPrep = (int) ($conteosPrep[EstadoPreparacion::EnPreparacion->value] ?? 0);
            $listas = (int) ($conteosPrep[EstadoPreparacion::Lista->value] ?? 0);

            $resultado['kitchen_summary'] = [
                'registrada' => $reg,
                'aceptada' => $acep,
                'en_preparacion' => $enPrep,
                'lista' => $listas,
                'pendientes_total' => $reg + $acep + $enPrep,
            ];
        }

        return $resultado;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message?: string}&array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        throw ValidationException::withMessages([
            'action' => 'La vista general es únicamente de consulta.',
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function consultarPedidosRecientes(bool $incluirImportes): array
    {
        $pedidos = DB::table('pedidos as p')
            ->leftJoin('clientes as c', 'c.id', '=', 'p.cliente_id')
            ->leftJoin('despachos as d', function ($join): void {
                $join->on('d.pedido_id', '=', 'p.id')
                    ->where('d.estado', '<>', EstadoDespacho::Cancelado->value);
            })
            ->where('p.estado', '<>', EstadoPedido::Borrador->value)
            ->orderByDesc('p.creado_en')
            ->orderByDesc('p.id')
            ->limit(10)
            ->get([
                'p.id',
                'p.cuenta_id',
                'p.canal',
                'p.modalidad',
                'p.estado',
                'p.creado_en',
                'c.nombre as cliente_nombre',
                'd.tarifa_aplicada',
            ]);

        if ($pedidos->isEmpty()) {
            return [];
        }

        $pedidoIds = $pedidos->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();
        $cuentaIds = $pedidos->pluck('cuenta_id')->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all();

        $lineasPorPedido = DB::table('detalles_pedido')
            ->whereIn('pedido_id', $pedidoIds)
            ->groupBy('pedido_id')
            ->selectRaw('pedido_id, SUM(cantidad * (precio_unitario - descuento_unitario)) AS neto')
            ->pluck('neto', 'pedido_id');

        $opcionesPorPedido = DB::table('opciones_detalle_pedido as odp')
            ->join('detalles_pedido as dp', 'dp.id', '=', 'odp.detalle_id')
            ->whereIn('dp.pedido_id', $pedidoIds)
            ->groupBy('dp.pedido_id')
            ->selectRaw('dp.pedido_id, SUM(odp.cantidad * odp.precio_unitario * dp.cantidad) AS extra')
            ->pluck('extra', 'pedido_id');

        $cuentasPagadas = DB::table('cuentas')
            ->whereIn('id', $cuentaIds)
            ->where('estado', EstadoCuenta::Pagada->value)
            ->pluck('id')
            ->flip()
            ->all();

        $resultado = [];
        foreach ($pedidos as $pedido) {
            $pid = (int) $pedido->id;
            $cid = (int) $pedido->cuenta_id;
            $totalPedido = round(
                (float) ($lineasPorPedido[$pid] ?? 0)
                + (float) ($opcionesPorPedido[$pid] ?? 0)
                + (float) ($pedido->tarifa_aplicada ?? 0),
                2,
            );
            $estadoPago = isset($cuentasPagadas[$cid])
                ? EstadoPago::Aprobado->value
                : EstadoPago::Pendiente->value;

            $resultado[] = [
                'id' => $pid,
                'order_number' => 'PED-'.str_pad((string) $pid, 5, '0', STR_PAD_LEFT),
                'customer_name' => (string) ($pedido->cliente_nombre ?: 'Atención directa'),
                'order_type' => (string) $pedido->modalidad,
                'order_channel' => (string) $pedido->canal,
                'created_at' => CarbonImmutable::parse((string) $pedido->creado_en, 'UTC')->toIso8601String(),
                'status' => (string) $pedido->estado,
                'payment_status' => $estadoPago,
                'total' => $incluirImportes ? $totalPedido : null,
            ];
        }

        return $resultado;
    }

    /**
     * @param  list<string>  $estadosVenta
     */
    private function calcularVentasRango(string $desdeUtc, string $finExclusivoUtc, array $estadosVenta): float
    {
        $lineas = (float) DB::table('detalles_pedido as dp')
            ->join('pedidos as p', 'p.id', '=', 'dp.pedido_id')
            ->where('p.creado_en', '>=', $desdeUtc)
            ->where('p.creado_en', '<', $finExclusivoUtc)
            ->whereIn('p.estado', $estadosVenta)
            ->selectRaw('COALESCE(SUM(dp.cantidad * (dp.precio_unitario - dp.descuento_unitario)), 0) AS total')
            ->value('total');

        $opciones = (float) DB::table('opciones_detalle_pedido as odp')
            ->join('detalles_pedido as dp', 'dp.id', '=', 'odp.detalle_id')
            ->join('pedidos as p', 'p.id', '=', 'dp.pedido_id')
            ->where('p.creado_en', '>=', $desdeUtc)
            ->where('p.creado_en', '<', $finExclusivoUtc)
            ->whereIn('p.estado', $estadosVenta)
            ->selectRaw('COALESCE(SUM(odp.cantidad * odp.precio_unitario * dp.cantidad), 0) AS total')
            ->value('total');

        $despacho = (float) DB::table('despachos as d')
            ->join('pedidos as p', 'p.id', '=', 'd.pedido_id')
            ->where('p.creado_en', '>=', $desdeUtc)
            ->where('p.creado_en', '<', $finExclusivoUtc)
            ->whereIn('p.estado', $estadosVenta)
            ->where('d.estado', '<>', EstadoDespacho::Cancelado->value)
            ->selectRaw('COALESCE(SUM(d.tarifa_aplicada), 0) AS total')
            ->value('total');

        return round($lineas + $opciones + $despacho, 2);
    }

    /**
     * @param  list<string>  $estadosVenta
     * @return list<array{day: string, total: float, orders_count: int}>
     */
    private function serieUltimosDias(CarbonImmutable $ahoraLima, string $desdeUtc, string $finExclusivoUtc, array $estadosVenta): array
    {
        $lineasSub = DB::table('detalles_pedido as dp')
            ->join('pedidos as p_f', 'p_f.id', '=', 'dp.pedido_id')
            ->where('p_f.creado_en', '>=', $desdeUtc)
            ->where('p_f.creado_en', '<', $finExclusivoUtc)
            ->groupBy('dp.pedido_id')
            ->selectRaw('dp.pedido_id, SUM(dp.cantidad * (dp.precio_unitario - dp.descuento_unitario)) AS neto_lineas');

        $opcionesSub = DB::table('opciones_detalle_pedido as odp')
            ->join('detalles_pedido as dp2', 'dp2.id', '=', 'odp.detalle_id')
            ->join('pedidos as p_f2', 'p_f2.id', '=', 'dp2.pedido_id')
            ->where('p_f2.creado_en', '>=', $desdeUtc)
            ->where('p_f2.creado_en', '<', $finExclusivoUtc)
            ->groupBy('dp2.pedido_id')
            ->selectRaw('dp2.pedido_id, SUM(odp.cantidad * odp.precio_unitario * dp2.cantidad) AS neto_opciones');

        $agrupados = DB::table('pedidos as p')
            ->leftJoinSub($lineasSub, 'lp', 'lp.pedido_id', '=', 'p.id')
            ->leftJoinSub($opcionesSub, 'op', 'op.pedido_id', '=', 'p.id')
            ->leftJoin('despachos as d', function ($join): void {
                $join->on('d.pedido_id', '=', 'p.id')
                    ->where('d.estado', '<>', EstadoDespacho::Cancelado->value);
            })
            ->where('p.creado_en', '>=', $desdeUtc)
            ->where('p.creado_en', '<', $finExclusivoUtc)
            ->whereIn('p.estado', $estadosVenta)
            ->groupByRaw('DATE(DATE_SUB(p.creado_en, INTERVAL 5 HOUR))')
            ->selectRaw(
                'DATE(DATE_SUB(p.creado_en, INTERVAL 5 HOUR)) AS dia,
                 COUNT(p.id) AS cantidad,
                 COALESCE(SUM(COALESCE(lp.neto_lineas, 0) + COALESCE(op.neto_opciones, 0) + COALESCE(d.tarifa_aplicada, 0)), 0) AS total',
            )
            ->get()
            ->keyBy('dia');

        $serie = [];
        for ($i = 6; $i >= 0; $i--) {
            $fecha = $ahoraLima->subDays($i)->format('Y-m-d');
            $item = $agrupados->get($fecha);
            $serie[] = [
                'day' => $fecha,
                'total' => round((float) ($item->total ?? 0), 2),
                'orders_count' => (int) ($item->cantidad ?? 0),
            ];
        }

        return $serie;
    }

    /**
     * @param  list<string>  $estadosVenta
     * @return list<array{product_id: int, product_name: string, units_sold: int, revenue: float}>
     */
    private function platosDestacados(string $desdeUtc, string $finExclusivoUtc, array $estadosVenta): array
    {
        return DB::table('detalles_pedido as dp')
            ->join('pedidos as p', 'p.id', '=', 'dp.pedido_id')
            ->join('variantes_producto as vp', 'vp.id', '=', 'dp.variante_id')
            ->join('productos as pr', 'pr.id', '=', 'vp.producto_id')
            ->where('p.creado_en', '>=', $desdeUtc)
            ->where('p.creado_en', '<', $finExclusivoUtc)
            ->whereIn('p.estado', $estadosVenta)
            ->groupBy('pr.id', 'pr.nombre')
            ->selectRaw(
                'pr.id AS product_id,
                 pr.nombre AS product_name,
                 SUM(dp.cantidad) AS units_sold,
                 COALESCE(SUM(dp.cantidad * (dp.precio_unitario - dp.descuento_unitario)), 0) AS revenue',
            )
            ->orderByDesc('revenue')
            ->limit(5)
            ->get()
            ->map(static fn (object $r): array => [
                'product_id' => (int) $r->product_id,
                'product_name' => (string) $r->product_name,
                'units_sold' => (int) $r->units_sold,
                'revenue' => round((float) $r->revenue, 2),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $estadosVenta
     * @return list<array<string, mixed>>
     */
    private function consultarPedidosPorModalidad(string $desdeUtc, string $finExclusivoUtc, array $estadosVenta, bool $incluirIngresos): array
    {
        $etiquetas = [
            ModalidadPedido::Salon->value => 'Salón',
            ModalidadPedido::Recojo->value => 'Recojo en local',
            ModalidadPedido::Delivery->value => 'Delivery',
        ];

        $lineasSub = DB::table('detalles_pedido as dp')
            ->join('pedidos as p_f', 'p_f.id', '=', 'dp.pedido_id')
            ->where('p_f.creado_en', '>=', $desdeUtc)
            ->where('p_f.creado_en', '<', $finExclusivoUtc)
            ->groupBy('dp.pedido_id')
            ->selectRaw('dp.pedido_id, SUM(dp.cantidad * (dp.precio_unitario - dp.descuento_unitario)) AS neto_lineas');

        $opcionesSub = DB::table('opciones_detalle_pedido as odp')
            ->join('detalles_pedido as dp2', 'dp2.id', '=', 'odp.detalle_id')
            ->join('pedidos as p_f2', 'p_f2.id', '=', 'dp2.pedido_id')
            ->where('p_f2.creado_en', '>=', $desdeUtc)
            ->where('p_f2.creado_en', '<', $finExclusivoUtc)
            ->groupBy('dp2.pedido_id')
            ->selectRaw('dp2.pedido_id, SUM(odp.cantidad * odp.precio_unitario * dp2.cantidad) AS neto_opciones');

        return DB::table('pedidos as p')
            ->leftJoinSub($lineasSub, 'lp', 'lp.pedido_id', '=', 'p.id')
            ->leftJoinSub($opcionesSub, 'op', 'op.pedido_id', '=', 'p.id')
            ->leftJoin('despachos as d', function ($join): void {
                $join->on('d.pedido_id', '=', 'p.id')
                    ->where('d.estado', '<>', EstadoDespacho::Cancelado->value);
            })
            ->where('p.creado_en', '>=', $desdeUtc)
            ->where('p.creado_en', '<', $finExclusivoUtc)
            ->whereIn('p.estado', $estadosVenta)
            ->groupBy('p.modalidad')
            ->selectRaw(
                'p.modalidad,
                 COUNT(p.id) AS total_orders,
                 COALESCE(SUM(COALESCE(lp.neto_lineas, 0) + COALESCE(op.neto_opciones, 0) + COALESCE(d.tarifa_aplicada, 0)), 0) AS revenue',
            )
            ->orderByDesc('total_orders')
            ->get()
            ->map(static fn (object $fila): array => [
                'modalidad' => (string) $fila->modalidad,
                'order_type' => $etiquetas[(string) $fila->modalidad] ?? ucfirst((string) $fila->modalidad),
                'total_orders' => (int) $fila->total_orders,
                'revenue' => $incluirIngresos ? round((float) $fila->revenue, 2) : null,
            ])
            ->values()
            ->all();
    }
}
