<?php

namespace App\Services\Informes;

use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Canal;
use App\Support\Desego\Domain\EstadoComprobante;
use App\Support\Desego\Domain\EstadoConciliacion;
use App\Support\Desego\Domain\EstadoDespacho;
use App\Support\Desego\Domain\EstadoMesa;
use App\Support\Desego\Domain\EstadoPago;
use App\Support\Desego\Domain\EstadoPedido;
use App\Support\Desego\Domain\EstadoPreparacion;
use App\Support\Desego\Domain\EstadoReembolso;
use App\Support\Desego\Domain\EstadoReserva;
use App\Support\Desego\Domain\MedioPago;
use App\Support\Desego\Domain\ModalidadPedido;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\ResultadoConciliacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Indicadores e informes ejecutivos del restaurante (M12).
 *
 * Todas las consultas convierten rangos `America/Lima` a UTC para aprovechar índices sobre columnas `DATETIME(6)`
 * y ejecutan agregaciones SQL sin N+1 sobre las tablas oficiales del esquema.
 */
class InformesService
{
    private const ZONA_LIMA = 'America/Lima';

    private const DIAS_SEMANA = [
        1 => 'Domingo',
        2 => 'Lunes',
        3 => 'Martes',
        4 => 'Miércoles',
        5 => 'Jueves',
        6 => 'Viernes',
        7 => 'Sábado',
    ];

    /**
     * Construye el tablero completo de analítica e indicadores para el rango solicitado.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function tablero(Actor $actor, array $filtros = []): array
    {
        $this->exigirPermiso($actor);

        $periodo = $this->resolverPeriodo($filtros);
        $desdeUtc = $periodo['desde_utc'];
        $finExclusivoUtc = $periodo['fin_exclusivo_utc'];

        $duracionDias = $periodo['dias'];
        $previoHastaLima = CarbonImmutable::createFromFormat('Y-m-d', $periodo['desde'], self::ZONA_LIMA)->subDay();
        $previoDesdeLima = $previoHastaLima->subDays(max(0, $duracionDias - 1));
        $previoDesdeUtc = $previoDesdeLima->startOfDay()->setTimezone('UTC')->format('Y-m-d H:i:s.u');
        $previoFinExclusivoUtc = $previoHastaLima->addDay()->startOfDay()->setTimezone('UTC')->format('Y-m-d H:i:s.u');

        $resumenActual = $this->resumenPedidosRango($desdeUtc, $finExclusivoUtc);
        $resumenPrevio = $this->resumenPedidosRango($previoDesdeUtc, $previoFinExclusivoUtc);

        $ventasPorDia = $this->ventasPorDia($desdeUtc, $finExclusivoUtc, $periodo['desde'], $periodo['hasta']);
        $ventasPorCanal = $this->ventasPorCanal($desdeUtc, $finExclusivoUtc, $resumenActual['ventas_total']);
        $ventasPorModalidad = $this->ventasPorModalidad($desdeUtc, $finExclusivoUtc, $resumenActual['ventas_total']);
        $productosMasVendidos = $this->productosMasVendidos($desdeUtc, $finExclusivoUtc);
        $categoriasMasVendidas = $this->categoriasMasVendidas($desdeUtc, $finExclusivoUtc);
        $reservasYSalon = $this->indicadoresReservasYSalon($desdeUtc, $finExclusivoUtc);
        $tiemposEstaciones = $this->tiemposPreparacionPorEstacion($desdeUtc, $finExclusivoUtc);
        $cobrosYConciliacion = $this->cobrosYConciliacion($desdeUtc, $finExclusivoUtc);
        $horasPico = $this->demandaPorHora($desdeUtc, $finExclusivoUtc, $resumenActual['ventas_total']);
        $rendimientoDiaSemana = $this->rendimientoPorDiaSemana($desdeUtc, $finExclusivoUtc);
        $clientesFrecuentes = $this->clientesFrecuentes($desdeUtc, $finExclusivoUtc);
        $comprobantes = $this->resumenComprobantes($desdeUtc, $finExclusivoUtc);

        $crecimientoVentas = $resumenPrevio['ventas_total'] > 0
            ? round((($resumenActual['ventas_total'] - $resumenPrevio['ventas_total']) / $resumenPrevio['ventas_total']) * 100, 1)
            : ($resumenActual['ventas_total'] > 0 ? 100.0 : 0.0);

        $crecimientoPedidos = $resumenPrevio['pedidos_validos'] > 0
            ? round((($resumenActual['pedidos_validos'] - $resumenPrevio['pedidos_validos']) / $resumenPrevio['pedidos_validos']) * 100, 1)
            : ($resumenActual['pedidos_validos'] > 0 ? 100.0 : 0.0);

        $tasaCancelacion = $resumenActual['pedidos_totales'] > 0
            ? round(($resumenActual['pedidos_cancelados'] / $resumenActual['pedidos_totales']) * 100, 1)
            : 0.0;

        $promedioDiario = $resumenActual['ventas_total'] / max(1, $duracionDias);
        $promedioPrepMinutos = $this->promedioGeneralPreparacion($tiemposEstaciones);

        return [
            'period' => [
                'from' => $periodo['desde'],
                'to' => $periodo['hasta'],
                'range' => $periodo['rango'],
                'days' => $duracionDias,
                'timezone' => self::ZONA_LIMA,
            ],
            'summary' => [
                'sales_total' => $resumenActual['ventas_total'],
                'net_total' => $resumenActual['ventas_total'],
                'previous_net_total' => $resumenPrevio['ventas_total'],
                'approved_payments_total' => $cobrosYConciliacion['cobros_aprobados_total'],
                'refunds_total' => $cobrosYConciliacion['reembolsos_confirmados_total'],
                'operation_count' => $cobrosYConciliacion['operaciones_aprobadas'],
                'paid_orders' => $resumenActual['pedidos_validos'],
                'orders_count' => $resumenActual['pedidos_validos'],
                'previous_paid_orders' => $resumenPrevio['pedidos_validos'],
                'cancelled_orders' => $resumenActual['pedidos_cancelados'],
                'cancel_rate_pct' => $tasaCancelacion,
                'average_ticket' => $resumenActual['ticket_promedio'],
                'previous_average_ticket' => $resumenPrevio['ticket_promedio'],
                'growth_pct' => $crecimientoVentas,
                'orders_growth_pct' => $crecimientoPedidos,
                'forecast_7_days' => round($promedioDiario * 7, 2),
                'avg_prep_minutes' => $promedioPrepMinutos,
                'unreconciled_payments_count' => $cobrosYConciliacion['sin_conciliar_cantidad'],
                'unreconciled_payments_amount' => $cobrosYConciliacion['sin_conciliar_monto'],
                'invoice_count' => $comprobantes['cantidad'],
                'invoice_total' => $comprobantes['importe_total'],
            ],
            'daily_series' => $ventasPorDia,
            'daily_sales' => $ventasPorDia,
            'sales_by_channel' => $ventasPorCanal,
            'sales_by_modality' => $ventasPorModalidad,
            'channels' => $ventasPorModalidad,
            'top_products' => $productosMasVendidos,
            'sales_by_category' => $categoriasMasVendidas,
            'reservations' => $reservasYSalon,
            'station_prep_times' => $tiemposEstaciones,
            'methods' => $cobrosYConciliacion['por_medio'],
            'reconciliation' => $cobrosYConciliacion,
            'peak_hours' => $horasPico,
            'weekday_performance' => $rendimientoDiaSemana,
            'top_customers' => $clientesFrecuentes,
            'tax_note' => 'Importes expresados en Soles (PEN). Fechas agrupadas en zona horaria America/Lima.',
        ];
    }

    /**
     * Genera un archivo CSV UTF-8 con BOM a partir de los datos agregados autorizados.
     *
     * @param  array<string, mixed>  $filtros
     */
    public function exportarCsv(Actor $actor, array $filtros = [], string $tipo = 'diario'): string
    {
        $tablero = $this->tablero($actor, $filtros);

        [$encabezados, $filas] = match ($tipo) {
            'productos', 'products' => [
                ['Producto', 'Categoría', 'Unidades vendidas', 'Pedidos', 'Ventas (PEN)', 'Participación (%)'],
                array_map(static fn (array $r): array => [
                    $r['product_name'],
                    $r['category'],
                    $r['units_sold'],
                    $r['order_count'],
                    number_format((float) $r['sales_total'], 2, '.', ''),
                    number_format((float) $r['share_pct'], 2, '.', ''),
                ], $tablero['top_products']),
            ],
            'categorias', 'categories' => [
                ['Categoría', 'Productos vendidos', 'Unidades vendidas', 'Pedidos', 'Ventas (PEN)', 'Participación (%)'],
                array_map(static fn (array $r): array => [
                    $r['category'],
                    $r['product_count'],
                    $r['units_sold'],
                    $r['order_count'],
                    number_format((float) $r['sales_total'], 2, '.', ''),
                    number_format((float) $r['share_pct'], 2, '.', ''),
                ], $tablero['sales_by_category']),
            ],
            'canales', 'channels' => [
                ['Canal', 'Pedidos', 'Ventas (PEN)', 'Ticket promedio (PEN)', 'Participación (%)'],
                array_map(static fn (array $r): array => [
                    $r['canal'],
                    $r['order_count'],
                    number_format((float) $r['sales_total'], 2, '.', ''),
                    number_format((float) $r['average_ticket'], 2, '.', ''),
                    number_format((float) $r['share_pct'], 2, '.', ''),
                ], $tablero['sales_by_channel']),
            ],
            'modalidades', 'modalities' => [
                ['Modalidad', 'Pedidos', 'Ventas (PEN)', 'Ticket promedio (PEN)', 'Participación (%)'],
                array_map(static fn (array $r): array => [
                    $r['modalidad'],
                    $r['order_count'],
                    number_format((float) $r['sales_total'], 2, '.', ''),
                    number_format((float) $r['average_ticket'], 2, '.', ''),
                    number_format((float) $r['share_pct'], 2, '.', ''),
                ], $tablero['sales_by_modality']),
            ],
            'estaciones', 'stations' => [
                ['Estación', 'Preparaciones completadas', 'Preparaciones en curso', 'Tiempo promedio (min)', 'Tiempo promedio (seg)'],
                array_map(static fn (array $r): array => [
                    $r['estacion_nombre'],
                    $r['preparaciones_completadas'],
                    $r['preparaciones_pendientes'],
                    number_format((float) $r['promedio_minutos'], 2, '.', ''),
                    number_format((float) $r['promedio_segundos'], 2, '.', ''),
                ], $tablero['station_prep_times']),
            ],
            'medios_pago', 'payments' => [
                ['Medio de pago', 'Operaciones aprobadas', 'Cobros aprobados (PEN)', 'Reembolsos (PEN)', 'Neto (PEN)', 'Participación (%)'],
                array_map(static fn (array $r): array => [
                    $r['medio'],
                    $r['operations'],
                    number_format((float) $r['payments'], 2, '.', ''),
                    number_format((float) $r['refunds'], 2, '.', ''),
                    number_format((float) $r['net_total'], 2, '.', ''),
                    number_format((float) $r['share_pct'], 2, '.', ''),
                ], $tablero['methods']),
            ],
            default => [
                ['Fecha', 'Pedidos', 'Ventas pedidos (PEN)', 'Ticket promedio (PEN)', 'Cobros aprobados (PEN)', 'Reembolsos (PEN)'],
                array_map(static fn (array $r): array => [
                    $r['day'],
                    $r['orders_count'],
                    number_format((float) $r['sales_total'], 2, '.', ''),
                    number_format((float) $r['average_ticket'], 2, '.', ''),
                    number_format((float) $r['gross_payments'], 2, '.', ''),
                    number_format((float) $r['gross_refunds'], 2, '.', ''),
                ], $tablero['daily_series']),
            ],
        };

        return $this->serializarCsv($encabezados, $filas);
    }

    /**
     * Convierte un rango de fechas `America/Lima` (`Y-m-d`) en límites UTC `[desde_utc, fin_exclusivo_utc)`.
     *
     * @param  array<string, mixed>  $filtros
     * @return array{desde: string, hasta: string, rango: string, dias: int, desde_utc: string, fin_exclusivo_utc: string}
     */
    public function resolverPeriodo(array $filtros = []): array
    {
        $hoyLima = CarbonImmutable::now(self::ZONA_LIMA)->startOfDay();
        $rangoSolicitado = (string) ($filtros['range'] ?? $filtros['rango'] ?? '30d');
        $desdeParam = trim((string) ($filtros['from'] ?? $filtros['desde'] ?? ''));
        $hastaParam = trim((string) ($filtros['to'] ?? $filtros['hasta'] ?? ''));

        if ($desdeParam !== '' && $hastaParam !== '') {
            try {
                $desdeLima = CarbonImmutable::createFromFormat('Y-m-d', $desdeParam, self::ZONA_LIMA)->startOfDay();
                $hastaLima = CarbonImmutable::createFromFormat('Y-m-d', $hastaParam, self::ZONA_LIMA)->startOfDay();
            } catch (Throwable) {
                throw ValidationException::withMessages(['from' => 'Las fechas del informe deben tener formato YYYY-MM-DD.']);
            }
            if ($desdeLima === false || $hastaLima === false || $hastaLima->lessThan($desdeLima)) {
                throw ValidationException::withMessages(['to' => 'La fecha final del informe no puede ser menor que la fecha inicial.']);
            }
            $rango = 'custom';
        } else {
            $hastaLima = $hoyLima;
            $rango = in_array($rangoSolicitado, ['7d', '30d', 'month', '90d'], true) ? $rangoSolicitado : '30d';
            $desdeLima = match ($rango) {
                '7d' => $hoyLima->subDays(6),
                'month' => $hoyLima->startOfMonth(),
                '90d' => $hoyLima->subDays(89),
                default => $hoyLima->subDays(29),
            };
        }

        $dias = (int) $desdeLima->diffInDays($hastaLima) + 1;

        return [
            'desde' => $desdeLima->format('Y-m-d'),
            'hasta' => $hastaLima->format('Y-m-d'),
            'rango' => $rango,
            'dias' => max(1, $dias),
            'desde_utc' => $desdeLima->startOfDay()->setTimezone('UTC')->format('Y-m-d H:i:s.u'),
            'fin_exclusivo_utc' => $hastaLima->addDay()->startOfDay()->setTimezone('UTC')->format('Y-m-d H:i:s.u'),
        ];
    }

    /**
     * @param  list<string>  $encabezados
     * @param  list<list<scalar|null>>  $filas
     */
    public function serializarCsv(array $encabezados, array $filas): string
    {
        $recurso = fopen('php://temp', 'r+');
        if ($recurso === false) {
            return "\xEF\xBB\xBF";
        }

        fwrite($recurso, "\xEF\xBB\xBF");
        fputcsv($recurso, $encabezados);

        foreach ($filas as $fila) {
            $sanitizada = array_map(static function (mixed $celda): string {
                $texto = (string) ($celda ?? '');
                if ($texto !== '' && in_array($texto[0], ['=', '+', '-', '@'], true) && ! is_numeric($texto)) {
                    return "'".$texto;
                }

                return $texto;
            }, $fila);
            fputcsv($recurso, $sanitizada);
        }

        rewind($recurso);
        $contenido = (string) stream_get_contents($recurso);
        fclose($recurso);

        return $contenido;
    }

    /**
     * @return list<string>
     */
    private function estadosPedidoValidos(): array
    {
        return [
            EstadoPedido::Confirmado->value,
            EstadoPedido::EnPreparacion->value,
            EstadoPedido::Listo->value,
            EstadoPedido::Entregado->value,
        ];
    }

    /**
     * Construye el constructor base de pedidos con sus totales exactos sin producto cartesiano (fan-out).
     */
    private function consultaPedidosConTotales(string $desdeUtc, string $finExclusivoUtc): Builder
    {
        $lineasSub = DB::table('detalles_pedido as dp')
            ->join('pedidos as p_filtro', 'p_filtro.id', '=', 'dp.pedido_id')
            ->where('p_filtro.creado_en', '>=', $desdeUtc)
            ->where('p_filtro.creado_en', '<', $finExclusivoUtc)
            ->groupBy('dp.pedido_id')
            ->selectRaw('dp.pedido_id, SUM(dp.cantidad * (dp.precio_unitario - dp.descuento_unitario)) AS neto_lineas');

        $opcionesSub = DB::table('opciones_detalle_pedido as odp')
            ->join('detalles_pedido as dp2', 'dp2.id', '=', 'odp.detalle_id')
            ->join('pedidos as p_filtro2', 'p_filtro2.id', '=', 'dp2.pedido_id')
            ->where('p_filtro2.creado_en', '>=', $desdeUtc)
            ->where('p_filtro2.creado_en', '<', $finExclusivoUtc)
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
            ->where('p.creado_en', '<', $finExclusivoUtc);
    }

    private function expresionTotalPedido(): string
    {
        return '(COALESCE(lp.neto_lineas, 0) + COALESCE(op.neto_opciones, 0) + COALESCE(d.tarifa_aplicada, 0))';
    }

    /**
     * @return array{pedidos_totales: int, pedidos_validos: int, pedidos_cancelados: int, ventas_total: float, ticket_promedio: float}
     */
    private function resumenPedidosRango(string $desdeUtc, string $finExclusivoUtc): array
    {
        $estadosVenta = $this->estadosPedidoValidos();
        $placeholders = implode(',', array_fill(0, count($estadosVenta), '?'));
        $exprTotal = $this->expresionTotalPedido();

        $fila = $this->consultaPedidosConTotales($desdeUtc, $finExclusivoUtc)
            ->where('p.estado', '<>', EstadoPedido::Borrador->value)
            ->selectRaw(
                "COUNT(p.id) AS pedidos_totales,
                 SUM(CASE WHEN p.estado IN ({$placeholders}) THEN 1 ELSE 0 END) AS pedidos_validos,
                 SUM(CASE WHEN p.estado IN (?, ?) THEN 1 ELSE 0 END) AS pedidos_cancelados,
                 COALESCE(SUM(CASE WHEN p.estado IN ({$placeholders}) THEN {$exprTotal} ELSE 0 END), 0) AS ventas_total",
                [
                    ...$estadosVenta,
                    EstadoPedido::Cancelado->value,
                    EstadoPedido::Rechazado->value,
                    ...$estadosVenta,
                ],
            )
            ->first();

        $pedidosValidos = (int) ($fila->pedidos_validos ?? 0);
        $ventasTotal = round((float) ($fila->ventas_total ?? 0), 2);
        $ticketPromedio = $pedidosValidos > 0 ? round($ventasTotal / $pedidosValidos, 2) : 0.0;

        return [
            'pedidos_totales' => (int) ($fila->pedidos_totales ?? 0),
            'pedidos_validos' => $pedidosValidos,
            'pedidos_cancelados' => (int) ($fila->pedidos_cancelados ?? 0),
            'ventas_total' => $ventasTotal,
            'ticket_promedio' => $ticketPromedio,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function ventasPorDia(string $desdeUtc, string $finExclusivoUtc, string $desdeLima, string $hastaLima): array
    {
        $exprTotal = $this->expresionTotalPedido();
        $filasPedidos = $this->consultaPedidosConTotales($desdeUtc, $finExclusivoUtc)
            ->whereIn('p.estado', $this->estadosPedidoValidos())
            ->selectRaw("DATE(DATE_SUB(p.creado_en, INTERVAL 5 HOUR)) AS dia, COUNT(p.id) AS cantidad, COALESCE(SUM({$exprTotal}), 0) AS ventas")
            ->groupByRaw('DATE(DATE_SUB(p.creado_en, INTERVAL 5 HOUR))')
            ->get()
            ->keyBy('dia');

        $filasPagos = DB::table('pagos')
            ->where('creado_en', '>=', $desdeUtc)
            ->where('creado_en', '<', $finExclusivoUtc)
            ->whereIn('estado', [EstadoPago::Aprobado->value, EstadoPago::Reembolsado->value])
            ->selectRaw('DATE(DATE_SUB(creado_en, INTERVAL 5 HOUR)) AS dia, COALESCE(SUM(monto), 0) AS cobros')
            ->groupByRaw('DATE(DATE_SUB(creado_en, INTERVAL 5 HOUR))')
            ->pluck('cobros', 'dia');

        $filasReembolsos = DB::table('reembolsos')
            ->where('solicitado_en', '>=', $desdeUtc)
            ->where('solicitado_en', '<', $finExclusivoUtc)
            ->where('estado', EstadoReembolso::Confirmado->value)
            ->selectRaw('DATE(DATE_SUB(solicitado_en, INTERVAL 5 HOUR)) AS dia, COALESCE(SUM(monto), 0) AS reembolsos')
            ->groupByRaw('DATE(DATE_SUB(solicitado_en, INTERVAL 5 HOUR))')
            ->pluck('reembolsos', 'dia');

        $cursor = CarbonImmutable::createFromFormat('Y-m-d', $desdeLima, self::ZONA_LIMA);
        $fin = CarbonImmutable::createFromFormat('Y-m-d', $hastaLima, self::ZONA_LIMA);
        $serie = [];

        while ($cursor->lessThanOrEqualTo($fin)) {
            $claveDia = $cursor->format('Y-m-d');
            $registro = $filasPedidos->get($claveDia);
            $cantidad = (int) ($registro->cantidad ?? 0);
            $ventas = round((float) ($registro->ventas ?? 0), 2);
            $cobros = round((float) ($filasPagos[$claveDia] ?? 0), 2);
            $reembolsos = round((float) ($filasReembolsos[$claveDia] ?? 0), 2);
            $ticket = $cantidad > 0 ? round($ventas / $cantidad, 2) : 0.0;

            $serie[] = [
                'day' => $claveDia,
                'date' => $claveDia,
                'orders_count' => $cantidad,
                'sales_total' => $ventas,
                'net_total' => $ventas,
                'total' => $ventas,
                'gross_payments' => $cobros,
                'gross_refunds' => $reembolsos,
                'average_ticket' => $ticket,
            ];

            $cursor = $cursor->addDay();
        }

        return $serie;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function ventasPorCanal(string $desdeUtc, string $finExclusivoUtc, float $ventasTotales): array
    {
        $exprTotal = $this->expresionTotalPedido();
        $etiquetas = [
            Canal::Web->value => 'Tienda web',
            Canal::App->value => 'App móvil',
            Canal::Mozo->value => 'Mozo',
            Canal::Qr->value => 'Mesa QR',
            Canal::Whatsapp->value => 'WhatsApp',
            Canal::Presencial->value => 'Presencial',
        ];

        $filas = $this->consultaPedidosConTotales($desdeUtc, $finExclusivoUtc)
            ->whereIn('p.estado', $this->estadosPedidoValidos())
            ->selectRaw("p.canal, COUNT(p.id) AS cantidad, COALESCE(SUM({$exprTotal}), 0) AS ventas")
            ->groupBy('p.canal')
            ->orderByDesc('ventas')
            ->get();

        $resultado = [];
        foreach ($filas as $fila) {
            $canal = (string) $fila->canal;
            $cantidad = (int) $fila->cantidad;
            $ventas = round((float) $fila->ventas, 2);
            $resultado[] = [
                'canal' => $canal,
                'channel_label' => $etiquetas[$canal] ?? ucfirst($canal),
                'order_type' => $etiquetas[$canal] ?? ucfirst($canal),
                'order_count' => $cantidad,
                'sales_total' => $ventas,
                'average_ticket' => $cantidad > 0 ? round($ventas / $cantidad, 2) : 0.0,
                'share_pct' => $ventasTotales > 0 ? round(($ventas / $ventasTotales) * 100, 1) : 0.0,
            ];
        }

        return $resultado;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function ventasPorModalidad(string $desdeUtc, string $finExclusivoUtc, float $ventasTotales): array
    {
        $exprTotal = $this->expresionTotalPedido();
        $etiquetas = [
            ModalidadPedido::Salon->value => 'Salón',
            ModalidadPedido::Recojo->value => 'Recojo en local',
            ModalidadPedido::Delivery->value => 'Delivery',
        ];

        $filas = $this->consultaPedidosConTotales($desdeUtc, $finExclusivoUtc)
            ->whereIn('p.estado', $this->estadosPedidoValidos())
            ->selectRaw("p.modalidad, COUNT(p.id) AS cantidad, COALESCE(SUM({$exprTotal}), 0) AS ventas")
            ->groupBy('p.modalidad')
            ->orderByDesc('ventas')
            ->get();

        $resultado = [];
        foreach ($filas as $fila) {
            $modalidad = (string) $fila->modalidad;
            $cantidad = (int) $fila->cantidad;
            $ventas = round((float) $fila->ventas, 2);
            $resultado[] = [
                'modalidad' => $modalidad,
                'order_type' => $etiquetas[$modalidad] ?? ucfirst($modalidad),
                'order_count' => $cantidad,
                'sales_total' => $ventas,
                'average_ticket' => $cantidad > 0 ? round($ventas / $cantidad, 2) : 0.0,
                'share_pct' => $ventasTotales > 0 ? round(($ventas / $ventasTotales) * 100, 1) : 0.0,
            ];
        }

        return $resultado;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function productosMasVendidos(string $desdeUtc, string $finExclusivoUtc): array
    {
        $opcionesPorDetalle = DB::table('opciones_detalle_pedido as odp')
            ->join('detalles_pedido as dp_f', 'dp_f.id', '=', 'odp.detalle_id')
            ->join('pedidos as p_f', 'p_f.id', '=', 'dp_f.pedido_id')
            ->where('p_f.creado_en', '>=', $desdeUtc)
            ->where('p_f.creado_en', '<', $finExclusivoUtc)
            ->groupBy('odp.detalle_id')
            ->selectRaw('odp.detalle_id, SUM(odp.cantidad * odp.precio_unitario * dp_f.cantidad) AS extra_opciones');

        $filas = DB::table('detalles_pedido as dp')
            ->join('pedidos as p', 'p.id', '=', 'dp.pedido_id')
            ->join('variantes_producto as vp', 'vp.id', '=', 'dp.variante_id')
            ->join('productos as pr', 'pr.id', '=', 'vp.producto_id')
            ->join('categorias_producto as cp', 'cp.id', '=', 'pr.categoria_id')
            ->leftJoinSub($opcionesPorDetalle, 'odp_sum', 'odp_sum.detalle_id', '=', 'dp.id')
            ->where('p.creado_en', '>=', $desdeUtc)
            ->where('p.creado_en', '<', $finExclusivoUtc)
            ->whereIn('p.estado', $this->estadosPedidoValidos())
            ->groupBy('pr.id', 'pr.nombre', 'cp.nombre')
            ->selectRaw(
                'pr.id AS producto_id,
                 pr.nombre AS producto_nombre,
                 cp.nombre AS categoria_nombre,
                 SUM(dp.cantidad) AS unidades_vendidas,
                 COUNT(DISTINCT p.id) AS pedidos_cantidad,
                 ROUND(AVG(dp.precio_unitario), 2) AS precio_referencia,
                 COALESCE(SUM(dp.cantidad * (dp.precio_unitario - dp.descuento_unitario) + COALESCE(odp_sum.extra_opciones, 0)), 0) AS ventas_total',
            )
            ->orderByDesc('ventas_total')
            ->orderByDesc('unidades_vendidas')
            ->limit(25)
            ->get();

        $sumaLineas = (float) $filas->sum('ventas_total');

        return $filas->map(static function (object $fila) use ($sumaLineas): array {
            $ventas = round((float) $fila->ventas_total, 2);

            return [
                'id' => (int) $fila->producto_id,
                'product_id' => (int) $fila->producto_id,
                'product_name' => (string) $fila->producto_nombre,
                'category' => (string) $fila->categoria_nombre,
                'price' => round((float) $fila->precio_referencia, 2),
                'units_sold' => (int) $fila->unidades_vendidas,
                'order_count' => (int) $fila->pedidos_cantidad,
                'sales_total' => $ventas,
                'share_pct' => $sumaLineas > 0 ? round(($ventas / $sumaLineas) * 100, 1) : 0.0,
            ];
        })->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function categoriasMasVendidas(string $desdeUtc, string $finExclusivoUtc): array
    {
        $opcionesPorDetalle = DB::table('opciones_detalle_pedido as odp')
            ->join('detalles_pedido as dp_f', 'dp_f.id', '=', 'odp.detalle_id')
            ->join('pedidos as p_f', 'p_f.id', '=', 'dp_f.pedido_id')
            ->where('p_f.creado_en', '>=', $desdeUtc)
            ->where('p_f.creado_en', '<', $finExclusivoUtc)
            ->groupBy('odp.detalle_id')
            ->selectRaw('odp.detalle_id, SUM(odp.cantidad * odp.precio_unitario * dp_f.cantidad) AS extra_opciones');

        $filas = DB::table('detalles_pedido as dp')
            ->join('pedidos as p', 'p.id', '=', 'dp.pedido_id')
            ->join('variantes_producto as vp', 'vp.id', '=', 'dp.variante_id')
            ->join('productos as pr', 'pr.id', '=', 'vp.producto_id')
            ->join('categorias_producto as cp', 'cp.id', '=', 'pr.categoria_id')
            ->leftJoinSub($opcionesPorDetalle, 'odp_sum', 'odp_sum.detalle_id', '=', 'dp.id')
            ->where('p.creado_en', '>=', $desdeUtc)
            ->where('p.creado_en', '<', $finExclusivoUtc)
            ->whereIn('p.estado', $this->estadosPedidoValidos())
            ->groupBy('cp.id', 'cp.nombre')
            ->selectRaw(
                'cp.id AS categoria_id,
                 cp.nombre AS categoria_nombre,
                 COUNT(DISTINCT pr.id) AS productos_distintos,
                 SUM(dp.cantidad) AS unidades_vendidas,
                 COUNT(DISTINCT p.id) AS pedidos_cantidad,
                 COALESCE(SUM(dp.cantidad * (dp.precio_unitario - dp.descuento_unitario) + COALESCE(odp_sum.extra_opciones, 0)), 0) AS ventas_total',
            )
            ->orderByDesc('ventas_total')
            ->get();

        $sumaTotal = (float) $filas->sum('ventas_total');

        return $filas->map(static function (object $fila) use ($sumaTotal): array {
            $ventas = round((float) $fila->ventas_total, 2);

            return [
                'id' => (int) $fila->categoria_id,
                'category_id' => (int) $fila->categoria_id,
                'category' => (string) $fila->categoria_nombre,
                'product_count' => (int) $fila->productos_distintos,
                'units_sold' => (int) $fila->unidades_vendidas,
                'order_count' => (int) $fila->pedidos_cantidad,
                'sales_total' => $ventas,
                'share_pct' => $sumaTotal > 0 ? round(($ventas / $sumaTotal) * 100, 1) : 0.0,
            ];
        })->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function indicadoresReservasYSalon(string $desdeUtc, string $finExclusivoUtc): array
    {
        $reservasAgrupadas = DB::table('reservas')
            ->where('inicio_en', '>=', $desdeUtc)
            ->where('inicio_en', '<', $finExclusivoUtc)
            ->groupBy('estado')
            ->selectRaw('estado, COUNT(id) AS cantidad, COALESCE(SUM(personas), 0) AS personas_total')
            ->get()
            ->keyBy('estado');

        $porEstado = [];
        $totalReservas = 0;
        $cumplidas = 0;
        foreach (EstadoReserva::valores() as $estado) {
            $fila = $reservasAgrupadas->get($estado);
            $cantidad = (int) ($fila->cantidad ?? 0);
            $personas = (int) ($fila->personas_total ?? 0);
            $totalReservas += $cantidad;
            if (in_array($estado, [EstadoReserva::Confirmada->value, EstadoReserva::Atendida->value, EstadoReserva::Finalizada->value], true)) {
                $cumplidas += $cantidad;
            }
            $porEstado[] = [
                'estado' => $estado,
                'cantidad' => $cantidad,
                'personas_total' => $personas,
            ];
        }

        $mesasAgrupadas = DB::table('mesas')
            ->groupBy('estado')
            ->selectRaw('estado, COUNT(id) AS cantidad')
            ->pluck('cantidad', 'estado');

        $libres = (int) ($mesasAgrupadas[EstadoMesa::Libre->value] ?? 0);
        $ocupadas = (int) ($mesasAgrupadas[EstadoMesa::Ocupada->value] ?? 0);
        $porLimpiar = (int) ($mesasAgrupadas[EstadoMesa::PorLimpiar->value] ?? 0);
        $inactivas = (int) ($mesasAgrupadas[EstadoMesa::Inactiva->value] ?? 0);
        $operativas = $libres + $ocupadas + $porLimpiar;

        $ocupacionesFila = DB::table('ocupaciones_mesa')
            ->where('inicio_en', '>=', $desdeUtc)
            ->where('inicio_en', '<', $finExclusivoUtc)
            ->selectRaw(
                'COUNT(id) AS total_ocupaciones,
                 AVG(CASE WHEN fin_en IS NOT NULL THEN TIMESTAMPDIFF(SECOND, inicio_en, fin_en) / 60.0 ELSE NULL END) AS duracion_promedio_min',
            )
            ->first();

        return [
            'total_reservas' => $totalReservas,
            'reservas_efectivas' => $cumplidas,
            'tasa_efectividad_pct' => $totalReservas > 0 ? round(($cumplidas / $totalReservas) * 100, 1) : 0.0,
            'por_estado' => $porEstado,
            'mesas' => [
                'operativas' => $operativas,
                'libres' => $libres,
                'ocupadas' => $ocupadas,
                'por_limpiar' => $porLimpiar,
                'inactivas' => $inactivas,
                'tasa_ocupacion_actual_pct' => $operativas > 0 ? round(($ocupadas / $operativas) * 100, 1) : 0.0,
            ],
            'ocupaciones_periodo' => (int) ($ocupacionesFila->total_ocupaciones ?? 0),
            'duracion_promedio_minutos' => round((float) ($ocupacionesFila->duracion_promedio_min ?? 0), 2),
        ];
    }

    /**
     * Calcula los tiempos promedio de preparación (`inicio_en` a `fin_en`) por cada estación activa.
     *
     * @return list<array<string, mixed>>
     */
    private function tiemposPreparacionPorEstacion(string $desdeUtc, string $finExclusivoUtc): array
    {
        $estadosPendientes = [
            EstadoPreparacion::Registrada->value,
            EstadoPreparacion::Aceptada->value,
            EstadoPreparacion::EnPreparacion->value,
        ];
        $placeholdersPend = implode(',', array_fill(0, count($estadosPendientes), '?'));

        $agregadosPorEstacion = DB::table('preparaciones as prep')
            ->join('detalles_pedido as dp', 'dp.id', '=', 'prep.detalle_id')
            ->join('pedidos as p', 'p.id', '=', 'dp.pedido_id')
            ->whereRaw('COALESCE(prep.inicio_en, p.creado_en) >= ?', [$desdeUtc])
            ->whereRaw('COALESCE(prep.inicio_en, p.creado_en) < ?', [$finExclusivoUtc])
            ->where('prep.estado', '<>', EstadoPreparacion::Cancelada->value)
            ->groupBy('prep.estacion_id')
            ->selectRaw(
                "prep.estacion_id,
                 SUM(CASE WHEN prep.inicio_en IS NOT NULL AND prep.fin_en IS NOT NULL THEN 1 ELSE 0 END) AS completadas,
                 SUM(CASE WHEN prep.estado IN ({$placeholdersPend}) THEN 1 ELSE 0 END) AS pendientes,
                 AVG(CASE WHEN prep.inicio_en IS NOT NULL AND prep.fin_en IS NOT NULL THEN TIMESTAMPDIFF(MICROSECOND, prep.inicio_en, prep.fin_en) / 1000000.0 ELSE NULL END) AS promedio_seg",
                $estadosPendientes,
            )
            ->get()
            ->keyBy('estacion_id');

        $estaciones = DB::table('estaciones_preparacion')
            ->where('activa', 1)
            ->orderBy('id')
            ->get(['id', 'nombre']);

        $resultado = [];
        foreach ($estaciones as $estacion) {
            $metrica = $agregadosPorEstacion->get($estacion->id);
            $promedioSegundos = round((float) ($metrica->promedio_seg ?? 0), 2);
            $resultado[] = [
                'estacion_id' => (int) $estacion->id,
                'estacion_nombre' => (string) $estacion->nombre,
                'preparaciones_completadas' => (int) ($metrica->completadas ?? 0),
                'preparaciones_pendientes' => (int) ($metrica->pendientes ?? 0),
                'promedio_segundos' => $promedioSegundos,
                'promedio_minutos' => round($promedioSegundos / 60, 2),
            ];
        }

        return $resultado;
    }

    /**
     * @param  list<array<string, mixed>>  $tiemposEstaciones
     */
    private function promedioGeneralPreparacion(array $tiemposEstaciones): float
    {
        $totalCompletadas = 0;
        $sumaPonderadaSegundos = 0.0;
        foreach ($tiemposEstaciones as $fila) {
            $completadas = (int) $fila['preparaciones_completadas'];
            $totalCompletadas += $completadas;
            $sumaPonderadaSegundos += $completadas * (float) $fila['promedio_segundos'];
        }

        if ($totalCompletadas === 0) {
            return 0.0;
        }

        return round(($sumaPonderadaSegundos / $totalCompletadas) / 60, 2);
    }

    /**
     * Calcula los cobros aprobados por medio de pago y detecta pagos pendientes de conciliar.
     *
     * @return array<string, mixed>
     */
    private function cobrosYConciliacion(string $desdeUtc, string $finExclusivoUtc): array
    {
        $reembolsosPorPago = DB::table('reembolsos')
            ->where('estado', EstadoReembolso::Confirmado->value)
            ->groupBy('pago_id')
            ->selectRaw('pago_id, SUM(monto) AS monto_reembolsado');

        $etiquetasMedio = [
            MedioPago::TarjetaNiubiz->value => 'Tarjeta (Niubiz)',
            MedioPago::Efectivo->value => 'Efectivo',
            MedioPago::Yape->value => 'Yape',
            MedioPago::Plin->value => 'Plin',
            MedioPago::Pos->value => 'POS físico',
            MedioPago::Transferencia->value => 'Transferencia',
        ];

        $filasMedio = DB::table('pagos as pg')
            ->leftJoinSub($reembolsosPorPago, 'rb', 'rb.pago_id', '=', 'pg.id')
            ->where('pg.creado_en', '>=', $desdeUtc)
            ->where('pg.creado_en', '<', $finExclusivoUtc)
            ->whereIn('pg.estado', [EstadoPago::Aprobado->value, EstadoPago::Reembolsado->value])
            ->groupBy('pg.medio')
            ->selectRaw(
                'pg.medio,
                 COUNT(pg.id) AS operaciones,
                 COALESCE(SUM(pg.monto), 0) AS cobros_brutos,
                 COALESCE(SUM(COALESCE(rb.monto_reembolsado, 0)), 0) AS reembolsos_confirmados',
            )
            ->orderByDesc('cobros_brutos')
            ->get();

        $totalCobrosAprobados = 0.0;
        $totalReembolsos = 0.0;
        $totalOperaciones = 0;
        $porMedioPreliminar = [];

        foreach ($filasMedio as $fila) {
            $cobros = round((float) $fila->cobros_brutos, 2);
            $reembolsos = round((float) $fila->reembolsos_confirmados, 2);
            $neto = round(max(0.0, $cobros - $reembolsos), 2);
            $operaciones = (int) $fila->operaciones;

            $totalCobrosAprobados += $cobros;
            $totalReembolsos += $reembolsos;
            $totalOperaciones += $operaciones;

            $medio = (string) $fila->medio;
            $porMedioPreliminar[] = [
                'medio' => $medio,
                'method' => $etiquetasMedio[$medio] ?? ucfirst($medio),
                'operations' => $operaciones,
                'payments' => $cobros,
                'refunds' => $reembolsos,
                'net_total' => $neto,
            ];
        }

        $totalNetoMedios = max(0.0, $totalCobrosAprobados - $totalReembolsos);
        $porMedio = array_map(static function (array $item) use ($totalNetoMedios): array {
            $item['share_pct'] = $totalNetoMedios > 0 ? round(($item['net_total'] / $totalNetoMedios) * 100, 1) : 0.0;

            return $item;
        }, $porMedioPreliminar);

        $sinConciliarConsulta = DB::table('pagos as pg')
            ->where('pg.estado', EstadoPago::Aprobado->value)
            ->where('pg.creado_en', '>=', $desdeUtc)
            ->where('pg.creado_en', '<', $finExclusivoUtc)
            ->whereNotExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('conciliacion_detalles as cd')
                    ->whereColumn('cd.pago_id', 'pg.id')
                    ->where('cd.resultado', ResultadoConciliacion::Conciliado->value);
            });

        $resumenSinConciliar = (clone $sinConciliarConsulta)
            ->selectRaw('COUNT(pg.id) AS cantidad, COALESCE(SUM(pg.monto), 0) AS monto_total')
            ->first();

        $listadoSinConciliar = (clone $sinConciliarConsulta)
            ->orderByDesc('pg.creado_en')
            ->limit(50)
            ->get(['pg.id', 'pg.cuenta_id', 'pg.pedido_id', 'pg.reserva_id', 'pg.medio', 'pg.monto', 'pg.creado_en'])
            ->map(static fn (object $p): array => [
                'id' => (int) $p->id,
                'cuenta_id' => $p->cuenta_id !== null ? (int) $p->cuenta_id : null,
                'pedido_id' => $p->pedido_id !== null ? (int) $p->pedido_id : null,
                'reserva_id' => $p->reserva_id !== null ? (int) $p->reserva_id : null,
                'medio' => (string) $p->medio,
                'monto' => round((float) $p->monto, 2),
                'creado_en' => CarbonImmutable::parse((string) $p->creado_en, 'UTC')->toIso8601String(),
            ])
            ->values()
            ->all();

        $pagosEnVerificacion = DB::table('pagos')
            ->where('estado', EstadoPago::Pendiente->value)
            ->where('creado_en', '>=', $desdeUtc)
            ->where('creado_en', '<', $finExclusivoUtc)
            ->selectRaw('COUNT(id) AS cantidad, COALESCE(SUM(monto), 0) AS monto_total')
            ->first();

        $conciliacionesAbiertas = (int) DB::table('conciliaciones')
            ->where('estado', EstadoConciliacion::Abierta->value)
            ->count();

        return [
            'cobros_aprobados_total' => round($totalCobrosAprobados, 2),
            'reembolsos_confirmados_total' => round($totalReembolsos, 2),
            'cobros_netos_total' => round($totalNetoMedios, 2),
            'operaciones_aprobadas' => $totalOperaciones,
            'por_medio' => $porMedio,
            'sin_conciliar_cantidad' => (int) ($resumenSinConciliar->cantidad ?? 0),
            'sin_conciliar_monto' => round((float) ($resumenSinConciliar->monto_total ?? 0), 2),
            'pagos_pendientes_verificacion_cantidad' => (int) ($pagosEnVerificacion->cantidad ?? 0),
            'pagos_pendientes_verificacion_monto' => round((float) ($pagosEnVerificacion->monto_total ?? 0), 2),
            'conciliaciones_abiertas' => $conciliacionesAbiertas,
            'listado_sin_conciliar' => $listadoSinConciliar,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function demandaPorHora(string $desdeUtc, string $finExclusivoUtc, float $ventasTotales): array
    {
        $exprTotal = $this->expresionTotalPedido();
        $filas = $this->consultaPedidosConTotales($desdeUtc, $finExclusivoUtc)
            ->whereIn('p.estado', $this->estadosPedidoValidos())
            ->selectRaw("HOUR(DATE_SUB(p.creado_en, INTERVAL 5 HOUR)) AS hora, COUNT(p.id) AS cantidad, COALESCE(SUM({$exprTotal}), 0) AS ventas")
            ->groupByRaw('HOUR(DATE_SUB(p.creado_en, INTERVAL 5 HOUR))')
            ->orderBy('hora')
            ->get();

        return $filas->map(static function (object $fila) use ($ventasTotales): array {
            $hora = (int) $fila->hora;
            $cantidad = (int) $fila->cantidad;
            $ventas = round((float) $fila->ventas, 2);
            $franja = sprintf('%02d:00 - %02d:59', $hora, $hora);

            return [
                'hour' => $hora,
                'hour_slot' => $franja,
                'order_count' => $cantidad,
                'sales_total' => $ventas,
                'average_ticket' => $cantidad > 0 ? round($ventas / $cantidad, 2) : 0.0,
                'share_pct' => $ventasTotales > 0 ? round(($ventas / $ventasTotales) * 100, 1) : 0.0,
            ];
        })->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rendimientoPorDiaSemana(string $desdeUtc, string $finExclusivoUtc): array
    {
        $exprTotal = $this->expresionTotalPedido();
        $filas = $this->consultaPedidosConTotales($desdeUtc, $finExclusivoUtc)
            ->whereIn('p.estado', $this->estadosPedidoValidos())
            ->selectRaw("DAYOFWEEK(DATE_SUB(p.creado_en, INTERVAL 5 HOUR)) AS dia_idx, COUNT(p.id) AS cantidad, COALESCE(SUM({$exprTotal}), 0) AS ventas")
            ->groupByRaw('DAYOFWEEK(DATE_SUB(p.creado_en, INTERVAL 5 HOUR))')
            ->get()
            ->keyBy('dia_idx');

        $ordenIso = [2, 3, 4, 5, 6, 7, 1];
        $resultado = [];
        foreach ($ordenIso as $diaIdx) {
            $registro = $filas->get($diaIdx);
            $cantidad = (int) ($registro->cantidad ?? 0);
            $ventas = round((float) ($registro->ventas ?? 0), 2);
            $resultado[] = [
                'weekday_index' => $diaIdx,
                'weekday_name' => self::DIAS_SEMANA[$diaIdx],
                'order_count' => $cantidad,
                'sales_total' => $ventas,
                'average_ticket' => $cantidad > 0 ? round($ventas / $cantidad, 2) : 0.0,
            ];
        }

        return $resultado;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function clientesFrecuentes(string $desdeUtc, string $finExclusivoUtc): array
    {
        $exprTotal = $this->expresionTotalPedido();

        return $this->consultaPedidosConTotales($desdeUtc, $finExclusivoUtc)
            ->join('clientes as c', 'c.id', '=', 'p.cliente_id')
            ->whereIn('p.estado', $this->estadosPedidoValidos())
            ->groupBy('c.id', 'c.nombre')
            ->selectRaw("c.id AS cliente_id, c.nombre AS cliente_nombre, COUNT(p.id) AS pedidos_cantidad, COALESCE(SUM({$exprTotal}), 0) AS consumo_total")
            ->orderByDesc('consumo_total')
            ->limit(6)
            ->get()
            ->map(static function (object $fila): array {
                $cantidad = (int) $fila->pedidos_cantidad;
                $consumo = round((float) $fila->consumo_total, 2);

                return [
                    'customer_id' => (int) $fila->cliente_id,
                    'customer_name' => (string) $fila->cliente_nombre,
                    'orders_count' => $cantidad,
                    'total_spent' => $consumo,
                    'average_ticket' => $cantidad > 0 ? round($consumo / $cantidad, 2) : 0.0,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{cantidad: int, importe_total: float}
     */
    private function resumenComprobantes(string $desdeUtc, string $finExclusivoUtc): array
    {
        $fila = DB::table('comprobantes')
            ->where('estado', EstadoComprobante::Emitido->value)
            ->whereNotNull('emitido_en')
            ->where('emitido_en', '>=', $desdeUtc)
            ->where('emitido_en', '<', $finExclusivoUtc)
            ->selectRaw('COUNT(id) AS cantidad, COALESCE(SUM(importe), 0) AS importe_total')
            ->first();

        return [
            'cantidad' => (int) ($fila->cantidad ?? 0),
            'importe_total' => round((float) ($fila->importe_total ?? 0), 2),
        ];
    }

    private function exigirPermiso(Actor $actor): void
    {
        abort_unless($actor->puede(Permiso::ReporteVer), 403);
    }
}
