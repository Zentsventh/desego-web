<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class Noviembre2026Seeder extends Seeder
{
    public function run(): void
    {
        $force = (bool) ($this->command?->option('force') ?? false);
        if (app()->environment('production') && ! $force) {
            throw new RuntimeException('En producción, este lote educativo requiere la opción --force.');
        }

        $productos = DB::table('variantes_producto as v')
            ->join('productos as p', 'p.id', '=', 'v.producto_id')
            ->where('v.activa', 1)->where('p.activo', 1)->where('p.disponible', 1)
            ->select('v.id', 'p.nombre', 'p.estacion_id')->orderBy('v.id')->get();
        $mesas = DB::table('mesas')->orderBy('id')->pluck('id')->all();
        $zonas = DB::table('zonas_reparto')->where('activa', 1)->orderBy('id')->get();
        $administradorId = DB::table('usuarios_roles as ur')
            ->join('roles as r', 'r.id', '=', 'ur.rol_id')
            ->where('r.codigo', 'administrador')->value('ur.usuario_id');

        if ($productos->isEmpty() || $mesas === [] || $zonas->isEmpty() || $administradorId === null) {
            throw new RuntimeException('Primero siembra usuarios, datos operativos y catálogo.');
        }

        DB::transaction(function () use ($productos, $mesas, $zonas, $administradorId): void {
            $nombres = ['Lucía Ramos', 'Andrés Salazar', 'Camila Flores', 'Diego Torres', 'Valeria Rojas', 'Mateo Vargas', 'Mariana Castro', 'Joaquín Medina', 'Sofía Paredes', 'Gabriel Chávez', 'Daniela Mendoza', 'Sebastián León', 'Fernanda Huamán', 'Rodrigo Campos', 'Paula Vega', 'Renato Silva', 'Alejandra Reyes', 'Nicolás Herrera', 'Carolina Ruiz', 'Luis Cabrera', 'Andrea Navarro', 'Miguel Cárdenas', 'Isabel Peña', 'Franco Arias', 'Natalia Soto', 'Ricardo Molina', 'Elena Fuentes', 'Pablo Aguilar', 'Claudia Espinoza', 'Hugo Valdez'];
            $clientes = [];
            foreach ($nombres as $indice => $nombre) {
                $correo = sprintf('cliente.noviembre.%02d@example.test', $indice + 1);
                $clienteId = DB::table('clientes')->where('correo', $correo)->value('id');
                if ($clienteId === null) {
                    $clienteId = DB::table('clientes')->insertGetId(['nombre' => $nombre, 'correo' => $correo, 'creado_en' => $this->fechaUtc(1, 10, 0), 'canal_contacto_preferido' => 'whatsapp', 'estado' => 'activo']);
                }
                $clientes[] = (int) $clienteId;
            }

            for ($dia = 1; $dia <= 30; $dia++) {
                $esFinDeSemana = CarbonImmutable::create(2026, 11, $dia, 12, 0, 0, 'America/Lima')->isWeekend();
                $cantidadPedidos = ($esFinDeSemana ? 10 : 6) + ($dia % 3);
                $indiceReserva = ($dia * 7) % count($clientes);
                DB::table('reservas')->updateOrInsert(
                    ['cliente_id' => $clientes[$indiceReserva], 'inicio_en' => $this->fechaUtc($dia, 13, 0)],
                    ['contacto_nombre' => $nombres[$indiceReserva], 'contacto_telefono' => sprintf('000000%03d', $dia), 'personas' => 2 + ($dia % 4), 'fin_en' => $this->fechaUtc($dia, 15, 0), 'anticipo_requerido' => 0, 'estado' => 'finalizada', 'creada_en' => $this->fechaUtc(max(1, $dia - 1), 11, 0)],
                );

                if (! DB::table('mensajes')->where('id_externo', 'semilla-edu-nov2026-chat-'.$dia)->exists()) {
                    $conversacionId = DB::table('conversaciones')->insertGetId([
                        'cliente_id' => $clientes[$indiceReserva],
                        'canal' => $dia % 2 === 0 ? 'whatsapp' : 'web',
                        'estado' => 'cerrada',
                        'iniciada_en' => $this->fechaUtc($dia, 11, 15),
                    ]);
                    DB::table('mensajes')->insert([
                        ['conversacion_id' => $conversacionId, 'autor_tipo' => 'cliente', 'contenido' => ['¿Tienen ceviche disponible hoy?', '¿Cuál es el horario de atención?', '¿Hacen delivery a Huaycán?'][$dia % 3], 'id_externo' => 'semilla-edu-nov2026-chat-'.$dia, 'enviado_en' => $this->fechaUtc($dia, 11, 15)],
                        ['conversacion_id' => $conversacionId, 'autor_tipo' => 'bot', 'contenido' => ['Sí, puedes consultar los platos disponibles en el menú.', 'Puedes revisar el horario actualizado en nuestra página.', 'Sí, atendemos las zonas de reparto habilitadas en la tienda.'][$dia % 3], 'id_externo' => null, 'enviado_en' => $this->fechaUtc($dia, 11, 16)],
                    ]);
                }

                for ($numero = 1; $numero <= $cantidadPedidos; $numero++) {
                    $clave = sprintf('semilla-edu-nov2026-%02d-%02d', $dia, $numero);
                    if (DB::table('pedidos')->where('clave_idempotencia', $clave)->exists()) {
                        continue;
                    }
                    $clienteId = $clientes[($dia * 11 + $numero * 3) % count($clientes)];
                    $modalidad = match ($numero % 4) {
                        0 => 'delivery', 1 => 'salon', default => 'recojo'
                    };
                    $canal = $modalidad === 'salon' ? 'qr' : ($numero % 2 === 0 ? 'web' : 'app');
                    $hora = $numero <= intdiv($cantidadPedidos, 2) ? 12 + ($numero % 3) : 19 + ($numero % 3);
                    $creadoEn = $this->fechaUtc($dia, $hora, ($numero * 13 + $dia * 7) % 60);
                    $cerradoEn = CarbonImmutable::parse($creadoEn)->addMinutes(55)->toDateTimeString();
                    $sesionId = null;
                    if ($modalidad === 'salon') {
                        $sesionId = DB::table('sesiones_consumo')->insertGetId(['abierta_por' => $administradorId, 'estado' => 'cerrada', 'abierta_en' => $creadoEn, 'cerrada_en' => $cerradoEn]);
                        DB::table('ocupaciones_mesa')->insert(['sesion_id' => $sesionId, 'mesa_id' => $mesas[($dia + $numero) % count($mesas)], 'validada_por' => $administradorId, 'inicio_en' => $creadoEn, 'fin_en' => $cerradoEn]);
                    }
                    $cuentaId = DB::table('cuentas')->insertGetId(['sesion_id' => $sesionId, 'cliente_id' => $clienteId, 'estado' => 'pagada', 'abierta_en' => $creadoEn, 'cerrada_en' => $cerradoEn]);
                    $pedidoId = DB::table('pedidos')->insertGetId(['cuenta_id' => $cuentaId, 'cliente_id' => $clienteId, 'creado_por' => $modalidad === 'salon' ? $administradorId : null, 'canal' => $canal, 'modalidad' => $modalidad, 'estado' => 'entregado', 'clave_idempotencia' => $clave, 'creado_en' => $creadoEn, 'confirmado_en' => CarbonImmutable::parse($creadoEn)->addMinutes(3)->toDateTimeString()]);

                    $totalCentimos = 0;
                    for ($linea = 0; $linea < 2 + ($numero % 2); $linea++) {
                        $producto = $productos[($dia * 5 + $numero * 7 + $linea * 11) % $productos->count()];
                        $precio = DB::table('precios_variante')->where('variante_id', $producto->id)->where('canal', $canal)->orderByDesc('valido_desde')->value('precio');
                        if ($precio === null) {
                            throw new RuntimeException('Falta precio de una variante del catálogo.');
                        }
                        $cantidad = $linea === 0 && $numero % 3 === 0 ? 2 : 1;
                        $totalCentimos += (int) round((float) $precio * 100) * $cantidad;
                        $detalleId = DB::table('detalles_pedido')->insertGetId(['pedido_id' => $pedidoId, 'variante_id' => $producto->id, 'descripcion_snapshot' => $producto->nombre, 'cantidad' => $cantidad, 'precio_unitario' => $precio, 'descuento_unitario' => 0]);
                        DB::table('preparaciones')->insert(['detalle_id' => $detalleId, 'estacion_id' => $producto->estacion_id, 'cantidad' => $cantidad, 'estado' => 'servida', 'inicio_en' => CarbonImmutable::parse($creadoEn)->addMinutes(5)->toDateTimeString(), 'fin_en' => CarbonImmutable::parse($creadoEn)->addMinutes(28)->toDateTimeString()]);
                    }
                    foreach (['confirmado', 'en_preparacion', 'listo', 'entregado'] as $indice => $estado) {
                        DB::table('eventos_pedido')->insert(['pedido_id' => $pedidoId, 'usuario_id' => $administradorId, 'estado_anterior' => [null, 'confirmado', 'en_preparacion', 'listo'][$indice], 'estado_nuevo' => $estado, 'ocurrido_en' => CarbonImmutable::parse($creadoEn)->addMinutes([3, 5, 30, 48][$indice])->toDateTimeString()]);
                    }

                    $despachoId = null;
                    if ($modalidad === 'delivery') {
                        $zona = $zonas[($dia + $numero) % $zonas->count()];
                        $despachoId = DB::table('despachos')->insertGetId(['pedido_id' => $pedidoId, 'zona_id' => $zona->id, 'direccion_snapshot' => 'Punto de entrega ficticio, lote educativo '.$numero, 'estado' => 'entregado', 'salida_en' => CarbonImmutable::parse($creadoEn)->addMinutes(32)->toDateTimeString(), 'tarifa_aplicada' => $zona->tarifa, 'entrega_confirmada_por' => $administradorId, 'entregado_en' => CarbonImmutable::parse($creadoEn)->addMinutes(48)->toDateTimeString()]);
                        $totalCentimos += (int) round((float) $zona->tarifa * 100);
                    }
                    DB::table('pagos')->insert(['cuenta_id' => $cuentaId, 'pedido_id' => $pedidoId, 'medio' => ['efectivo', 'yape', 'plin', 'pos'][$numero % 4], 'monto' => number_format($totalCentimos / 100, 2, '.', ''), 'moneda' => 'PEN', 'estado' => 'aprobado', 'clave_idempotencia' => $clave.'-pago', 'verificado_en' => $cerradoEn, 'registrado_por' => $administradorId, 'despacho_id' => $despachoId, 'creado_en' => $cerradoEn]);
                }
            }
        });
    }

    private function fechaUtc(int $dia, int $hora, int $minuto): string
    {
        return CarbonImmutable::create(2026, 11, $dia, $hora, $minuto, 0, 'America/Lima')->utc()->toDateTimeString();
    }
}
