<?php

namespace App\Services\Admin;

use App\Support\Desego\Domain\EstadoPago;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ResumenPanelService
{
    /** @return array<string, mixed> */
    public function paraPanel(): array
    {
        $ahora = CarbonImmutable::now('America/Lima');
        $inicioHoy = $ahora->startOfDay()->utc();
        $inicioMes = $ahora->startOfMonth()->utc();
        $inicioSemana = $ahora->subDays(6)->startOfDay()->utc();
        $pagosVerificados = DB::table('pagos')->where('estado', EstadoPago::Aprobado->value)->whereNotNull('verificado_en');

        $pedidosRecientes = DB::table('pedidos as p')
            ->leftJoin('clientes as c', 'c.id', '=', 'p.cliente_id')
            ->leftJoin('despachos as d', 'd.pedido_id', '=', 'p.id')
            ->orderByDesc('p.creado_en')
            ->limit(8)
            ->get([
                'p.id',
                'p.canal',
                'p.modalidad',
                'p.estado',
                'p.creado_en',
                'c.nombre as cliente_nombre',
                'd.direccion_snapshot',
                'd.tarifa_aplicada',
            ]);
        $pedidoIds = $pedidosRecientes->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        $detalles = $pedidoIds === [] ? collect() : DB::table('detalles_pedido')->whereIn('pedido_id', $pedidoIds)->orderBy('id')->get();
        $detallesPorPedido = $detalles->groupBy('pedido_id');

        $recientes = $pedidosRecientes->map(static function (object $pedido) use ($detallesPorPedido): array {
            $lineas = $detallesPorPedido->get($pedido->id, collect())->map(static fn (object $linea): array => [
                'id' => (string) $linea->id,
                'product_name' => $linea->descripcion_snapshot,
                'quantity' => (int) $linea->cantidad,
                'unit_price' => number_format((float) $linea->precio_unitario, 2, '.', ''),
                'line_total' => number_format(((float) $linea->precio_unitario - (float) $linea->descuento_unitario) * (int) $linea->cantidad, 2, '.', ''),
            ])->values()->all();
            $subtotal = array_sum(array_map(static fn (array $linea): float => (float) $linea['line_total'], $lineas));

            return [
                'id' => (string) $pedido->id,
                'order_number' => 'PED-'.str_pad((string) $pedido->id, 6, '0', STR_PAD_LEFT),
                'customer_name' => $pedido->cliente_nombre ?? 'Cliente sin cuenta',
                'order_type' => $pedido->modalidad,
                'status' => $pedido->estado,
                'created_at' => CarbonImmutable::parse($pedido->creado_en, 'UTC')->toIso8601String(),
                'subtotal' => number_format($subtotal, 2, '.', ''),
                'discount' => '0.00',
                'total' => number_format($subtotal + (float) ($pedido->tarifa_aplicada ?? 0), 2, '.', ''),
                'address_line' => $pedido->direccion_snapshot,
                'items' => $lineas,
            ];
        })->all();

        $topProducts = DB::table('detalles_pedido as d')
            ->join('pedidos as p', 'p.id', '=', 'd.pedido_id')
            ->whereIn('p.estado', ['confirmado', 'en_preparacion', 'listo', 'entregado'])
            ->groupBy('d.variante_id', 'd.descripcion_snapshot')
            ->orderByDesc(DB::raw('SUM(d.cantidad)'))
            ->limit(5)
            ->get([
                'd.variante_id as product_id',
                'd.descripcion_snapshot as product_name',
                DB::raw('SUM(d.cantidad) as units_sold'),
                DB::raw('SUM(d.cantidad * (d.precio_unitario - d.descuento_unitario)) as revenue'),
            ])
            ->map(static fn (object $producto): array => [
                'product_id' => (string) $producto->product_id,
                'product_name' => $producto->product_name,
                'units_sold' => (int) $producto->units_sold,
                'revenue' => number_format((float) $producto->revenue, 2, '.', ''),
            ])->all();

        $porModalidad = DB::table('pedidos')
            ->groupBy('modalidad')
            ->orderBy('modalidad')
            ->get(['modalidad as order_type', DB::raw('COUNT(*) as total_orders')])
            ->map(static fn (object $modalidad): array => [
                'order_type' => $modalidad->order_type,
                'total_orders' => (int) $modalidad->total_orders,
                'total' => '0.00',
            ])->all();

        $ventasDiarias = (clone $pagosVerificados)
            ->where('verificado_en', '>=', $inicioSemana)
            ->get(['monto', 'verificado_en'])
            ->groupBy(static fn (object $pago): string => CarbonImmutable::parse($pago->verificado_en, 'UTC')->setTimezone('America/Lima')->toDateString())
            ->map(static fn ($pagos, string $fecha): array => [
                'date' => $fecha,
                'total' => (float) $pagos->sum(static fn (object $pago): float => (float) $pago->monto),
            ])->values()->all();

        return [
            'sales' => number_format((float) (clone $pagosVerificados)->where('verificado_en', '>=', $inicioHoy)->sum('monto'), 2, '.', ''),
            'monthly_sales' => number_format((float) (clone $pagosVerificados)->where('verificado_en', '>=', $inicioMes)->sum('monto'), 2, '.', ''),
            'orders_today' => DB::table('pedidos')->where('creado_en', '>=', $inicioHoy)->count(),
            'pending' => DB::table('pedidos')->whereIn('estado', ['pendiente_confirmacion', 'confirmado', 'en_preparacion', 'listo'])->count(),
            'pending_reservations' => DB::table('reservas')->whereIn('estado', ['retenida', 'confirmada'])->count(),
            'customers' => DB::table('clientes')->where('estado', 'activo')->count(),
            'recent_orders' => $recientes,
            'top_products' => $topProducts,
            'orders_by_modality' => $porModalidad,
            'upcoming_reservations' => [],
            'low_stock' => [],
            'daily_sales' => $ventasDiarias,
        ];
    }
}
