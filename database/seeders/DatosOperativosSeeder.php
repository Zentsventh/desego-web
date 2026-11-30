<?php

namespace Database\Seeders;

use App\Services\Compartido\ParametrosNegocio;
use App\Services\Salon\SalonService;
use App\Support\Desego\Domain\EstadoRespuestaFrecuente;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatosOperativosSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(?int $administradorId = null): void
    {
        DB::transaction(function () use ($administradorId): void {
            foreach (['Cocina', 'Barra'] as $nombre) {
                DB::table('estaciones_preparacion')->insertOrIgnore(['nombre' => $nombre, 'activa' => 1]);
            }
            app(SalonService::class)->asegurarCodigosQr();

            $zonas = json_decode(file_get_contents(resource_path('js/data/deliveryZones.json')), true, 512, JSON_THROW_ON_ERROR);
            foreach ($zonas as $zona) {
                DB::table('zonas_reparto')->insertOrIgnore([
                    'id' => $zona['id'],
                    'nombre' => $zona['name'],
                    'tarifa' => $zona['delivery_fee'],
                    'activa' => 1,
                ]);
            }

            if ($administradorId !== null) {
                $parametros = app(ParametrosNegocio::class);
                foreach ([
                    'restaurante.datos' => $parametros->datosRestaurante(),
                    'restaurante.horario' => $parametros->horario(),
                    'reservas.configuracion' => $parametros->reservas(),
                    'pedidos.configuracion' => $parametros->pedidos(),
                    'salon.configuracion' => $parametros->salon(),
                ] as $clave => $valor) {
                    DB::table('parametros_negocio')->insertOrIgnore([
                        'clave' => $clave,
                        'valor' => json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        'modificado_por' => $administradorId,
                        'modificado_en' => now()->utc(),
                    ]);
                }

                $ahora = now()->utc();
                foreach ([
                    ['¿Dónde está ubicado DESEGO Cevichería?', 'Estamos ubicados en Huaycán, Ate, Lima (UCV 19, Lote 13, Zona A). Contamos con atención en salón, recojo en tienda y delivery en zonas habilitadas.'],
                    ['¿Qué medios de pago aceptan?', 'Aceptamos tarjetas de crédito y débito mediante pasarela segura Niubiz en línea, así como efectivo, Yape, Plin y POS físico en el local o contraentrega.'],
                    ['¿Cómo funciona la reserva de mesas?', 'Puedes consultar disponibilidad y solicitar tu reserva desde la web o app. El anticipo se descuenta íntegramente de tu cuenta final en el restaurante.'],
                    ['¿Cómo realizo mi pedido desde la mesa con el código QR?', 'Escanea el código QR de tu mesa una vez que el mozo o recepción haya habilitado tu sesión de consumo para enviar tus platos directamente a cocina.'],
                ] as [$pregunta, $respuesta]) {
                    DB::table('respuestas_frecuentes')->insertOrIgnore([
                        'pregunta' => $pregunta,
                        'respuesta' => $respuesta,
                        'estado' => EstadoRespuestaFrecuente::Publicada->value,
                        'actualizada_en' => $ahora,
                        'actualizada_por' => $administradorId,
                    ]);
                }
            }
        });
    }
}
