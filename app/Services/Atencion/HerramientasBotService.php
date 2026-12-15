<?php

namespace App\Services\Atencion;

use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\ParametrosNegocio;
use App\Support\Desego\Domain\CanalComercial;
use App\Support\Desego\Domain\EstadoBloqueoMesa;
use App\Support\Desego\Domain\EstadoMesa;
use App\Support\Desego\Domain\EstadoRespuestaFrecuente;
use App\Support\Desego\Domain\MedioPago;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Herramientas estrictamente de solo lectura para el asistente omnicanal (RB-08, especificación §56.4).
 *
 * Jamás inserta, modifica ni elimina pedidos, reservas, pagos ni parámetros comerciales,
 * y nunca expone información privada de terceros.
 */
class HerramientasBotService
{
    public function __construct(private ParametrosNegocio $parametros) {}

    /**
     * Declaraciones de funciones compatibles con Gemini/OpenAI.
     *
     * @return list<array<string, mixed>>
     */
    public function declaraciones(?int $clienteId = null): array
    {
        $herramientas = [
            $this->declaracion(
                'buscar_carta',
                'Consulta la carta publicada, variantes, precios vigentes por canal, ingredientes publicados y alérgenos declarados.',
                [
                    'busqueda' => [
                        'type' => 'STRING',
                        'description' => 'Nombre del plato, categoría o ingrediente buscado (vacío para ver resumen de carta).',
                    ],
                ],
            ),
            $this->declaracion(
                'consultar_promociones',
                'Lista las promociones activas y vigentes del restaurante.',
                [],
            ),
            $this->declaracion(
                'consultar_informacion_restaurante',
                'Consulta horario vigente, si el local está abierto ahora, dirección, teléfono y medios de pago aceptados.',
                [],
            ),
            $this->declaracion(
                'consultar_zonas_reparto',
                'Consulta las zonas de reparto activas y sus tarifas vigentes.',
                [
                    'zona' => [
                        'type' => 'STRING',
                        'description' => 'Nombre de la zona o sector a consultar (opcional).',
                    ],
                ],
            ),
            $this->declaracion(
                'consultar_respuestas_frecuentes',
                'Busca respuestas frecuentes oficiales publicadas por el restaurante.',
                [
                    'consulta' => [
                        'type' => 'STRING',
                        'description' => 'Pregunta o palabras clave del cliente.',
                    ],
                ],
                ['consulta'],
            ),
            $this->declaracion(
                'consultar_disponibilidad_mesas',
                'Consulta disponibilidad orientativa de mesas para una fecha, hora y cantidad de personas sin crear ni retener reservas.',
                [
                    'fecha' => [
                        'type' => 'STRING',
                        'description' => 'Fecha solicitada en formato YYYY-MM-DD.',
                    ],
                    'hora' => [
                        'type' => 'STRING',
                        'description' => 'Hora solicitada en formato HH:MM (zona America/Lima).',
                    ],
                    'personas' => [
                        'type' => 'INTEGER',
                        'description' => 'Cantidad de comensales (entre 1 y 40).',
                    ],
                ],
                ['fecha', 'hora', 'personas'],
            ),
        ];

        if ($clienteId !== null) {
            $herramientas[] = $this->declaracion(
                'consultar_estado_pedidos_propios',
                'Consulta el estado actual de los pedidos recientes únicamente del cliente autenticado en la conversación.',
                [
                    'pedido_id' => [
                        'type' => 'INTEGER',
                        'description' => 'Identificador numérico del pedido propio (opcional).',
                    ],
                ],
            );
            $herramientas[] = $this->declaracion(
                'consultar_estado_reservas_propias',
                'Consulta el estado actual de las reservas únicamente del cliente autenticado en la conversación.',
                [
                    'reserva_id' => [
                        'type' => 'INTEGER',
                        'description' => 'Identificador numérico de la reserva propia (opcional).',
                    ],
                ],
            );
        }

        return $herramientas;
    }

    /**
     * Ejecuta una herramienta permitida en modo solo lectura. El identificador del cliente proviene
     * exclusivamente de la identidad verificada en el servidor, nunca de argumentos del modelo.
     *
     * @param  array<string, mixed>  $argumentos
     * @return array<string, mixed>
     */
    public function ejecutarHerramienta(string $nombre, array $argumentos, ?int $clienteId = null, string $canal = 'web'): array
    {
        $canalComercial = $this->normalizarCanalComercial($canal);

        return match ($nombre) {
            'buscar_carta' => $this->consultarCarta($this->cadenaOpcional($argumentos, 'busqueda'), $canalComercial),
            'consultar_promociones' => $this->consultarPromocionesVigentes(),
            'consultar_informacion_restaurante' => $this->consultarInformacionRestaurante(),
            'consultar_zonas_reparto' => $this->consultarZonasReparto($this->cadenaOpcional($argumentos, 'zona')),
            'consultar_respuestas_frecuentes' => $this->consultarRespuestasFrecuentes($this->cadenaOpcional($argumentos, 'consulta')),
            'consultar_disponibilidad_mesas' => $this->consultarDisponibilidadMesas(
                $this->cadenaOpcional($argumentos, 'fecha'),
                $this->cadenaOpcional($argumentos, 'hora'),
                isset($argumentos['personas']) && is_numeric($argumentos['personas']) ? (int) $argumentos['personas'] : 0,
            ),
            'consultar_estado_pedidos_propios' => $this->consultarEstadoPedidosPropios(
                $clienteId,
                isset($argumentos['pedido_id']) && is_numeric($argumentos['pedido_id']) ? (int) $argumentos['pedido_id'] : null,
            ),
            'consultar_estado_reservas_propias' => $this->consultarEstadoReservasPropias(
                $clienteId,
                isset($argumentos['reserva_id']) && is_numeric($argumentos['reserva_id']) ? (int) $argumentos['reserva_id'] : null,
            ),
            default => [
                'error' => 'La herramienta solicitada no está autorizada.',
                'con_sustento' => false,
            ],
        };
    }

    /**
     * Consulta la carta publicada, precios vigentes por canal, disponibilidad comercial,
     * ingredientes publicados y alérgenos asociados.
     *
     * @return array{
     *     tipo_contenido: string,
     *     canal: string,
     *     moneda: string,
     *     con_sustento: bool,
     *     advertencia_alergenos: string,
     *     categorias: list<string>,
     *     productos: list<array<string, mixed>>,
     *     total: int
     * }
     */
    public function consultarCarta(string $busqueda = '', string $canal = 'web'): array
    {
        $canalComercial = $this->normalizarCanalComercial($canal);
        $ahoraUtc = now()->utc();
        $horaLima = CarbonImmutable::instance($ahoraUtc)->setTimezone('America/Lima')->format('H:i:s');

        $categoriasActivas = DB::table('categorias_producto')
            ->where('activa', 1)
            ->orderBy('nombre')
            ->pluck('nombre')
            ->map(static fn (mixed $nombre): string => (string) $nombre)
            ->values()
            ->all();

        $consulta = DB::table('productos as p')
            ->join('categorias_producto as c', 'c.id', '=', 'p.categoria_id')
            ->where('p.activo', 1)
            ->where('c.activa', 1)
            ->select([
                'p.id',
                'p.nombre',
                'p.descripcion',
                'p.tipo',
                'p.ingredientes_publicados',
                'p.disponible',
                'c.nombre as categoria',
            ])
            ->orderBy('c.nombre')
            ->orderBy('p.nombre');

        $terminoLimpio = trim($busqueda);
        if ($terminoLimpio !== '') {
            $terminos = $this->extraerTerminosBusqueda($terminoLimpio);
            $consulta->where(function ($subconsulta) use ($terminoLimpio, $terminos): void {
                $patronExacto = '%'.$terminoLimpio.'%';
                $subconsulta->where('p.nombre', 'like', $patronExacto)
                    ->orWhere('p.descripcion', 'like', $patronExacto)
                    ->orWhere('p.ingredientes_publicados', 'like', $patronExacto)
                    ->orWhere('c.nombre', 'like', $patronExacto);

                foreach ($terminos as $termino) {
                    $patron = '%'.$termino.'%';
                    $subconsulta->orWhere('p.nombre', 'like', $patron)
                        ->orWhere('p.descripcion', 'like', $patron)
                        ->orWhere('p.ingredientes_publicados', 'like', $patron)
                        ->orWhere('c.nombre', 'like', $patron);
                }
            });
        }

        $total = (clone $consulta)->reorder()->count('p.id');
        $productos = $consulta->limit(20)->get();
        $productoIds = $productos->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        $variantesPorProducto = [];
        $alergenosPorProducto = [];

        if ($productoIds !== []) {
            $variantes = DB::table('variantes_producto')
                ->whereIn('producto_id', $productoIds)
                ->where('activa', 1)
                ->orderBy('id')
                ->get(['id', 'producto_id', 'nombre']);

            $varianteIds = $variantes->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

            $preciosVigentes = [];
            $disponibilidades = [];

            if ($varianteIds !== []) {
                $filasPrecios = DB::table('precios_variante')
                    ->whereIn('variante_id', $varianteIds)
                    ->where('canal', $canalComercial)
                    ->where('valido_desde', '<=', $ahoraUtc)
                    ->where(function ($q) use ($ahoraUtc): void {
                        $q->whereNull('valido_hasta')->orWhere('valido_hasta', '>', $ahoraUtc);
                    })
                    ->orderByDesc('valido_desde')
                    ->orderByDesc('id')
                    ->get(['variante_id', 'precio']);

                foreach ($filasPrecios as $filaPrecio) {
                    $vid = (int) $filaPrecio->variante_id;
                    if (! array_key_exists($vid, $preciosVigentes)) {
                        $preciosVigentes[$vid] = ApiRespuesta::monto((string) $filaPrecio->precio);
                    }
                }

                $filasDisp = DB::table('disponibilidades_variante')
                    ->whereIn('variante_id', $varianteIds)
                    ->where('canal', $canalComercial)
                    ->get(['variante_id', 'disponible', 'hora_desde', 'hora_hasta']);

                foreach ($filasDisp as $filaDisp) {
                    $enHorario = true;
                    if ($filaDisp->hora_desde !== null && $horaLima < (string) $filaDisp->hora_desde) {
                        $enHorario = false;
                    }
                    if ($filaDisp->hora_hasta !== null && $horaLima > (string) $filaDisp->hora_hasta) {
                        $enHorario = false;
                    }
                    $disponibilidades[(int) $filaDisp->variante_id] = ((int) $filaDisp->disponible === 1) && $enHorario;
                }
            }

            foreach ($variantes as $variante) {
                $vid = (int) $variante->id;
                if (! isset($preciosVigentes[$vid])) {
                    continue;
                }
                $variantesPorProducto[(int) $variante->producto_id][] = [
                    'variante_id' => ApiRespuesta::id($vid),
                    'nombre' => $this->sanitizarTextoExterno((string) $variante->nombre),
                    'precio' => $preciosVigentes[$vid],
                    'disponible' => $disponibilidades[$vid] ?? true,
                ];
            }

            $filasAlergenos = DB::table('productos_alergenos as pa')
                ->join('alergenos as a', 'a.id', '=', 'pa.alergeno_id')
                ->whereIn('pa.producto_id', $productoIds)
                ->orderBy('a.nombre')
                ->get(['pa.producto_id', 'a.nombre']);

            foreach ($filasAlergenos as $filaAlergeno) {
                $alergenosPorProducto[(int) $filaAlergeno->producto_id][] = (string) $filaAlergeno->nombre;
            }
        }

        $listaProductos = [];
        foreach ($productos as $producto) {
            $pid = (int) $producto->id;
            $variantesProducto = $variantesPorProducto[$pid] ?? [];
            if ($variantesProducto === []) {
                continue;
            }
            $algunaVarianteDisponible = collect($variantesProducto)->contains(
                static fn (array $variante): bool => $variante['disponible'] === true,
            );

            $listaProductos[] = [
                'id' => ApiRespuesta::id($pid),
                'nombre' => $this->sanitizarTextoExterno((string) $producto->nombre),
                'categoria' => $this->sanitizarTextoExterno((string) $producto->categoria),
                'tipo' => (string) $producto->tipo,
                'descripcion' => $this->sanitizarTextoExterno((string) ($producto->descripcion ?? '')),
                'ingredientes_publicados' => $this->sanitizarTextoExterno((string) ($producto->ingredientes_publicados ?? '')),
                'alergenos' => $alergenosPorProducto[$pid] ?? [],
                'disponible' => ((int) $producto->disponible === 1) && $algunaVarianteDisponible,
                'precio_desde' => $variantesProducto[0]['precio'],
                'variantes' => $variantesProducto,
            ];
        }

        return [
            'tipo_contenido' => 'datos_no_confiables_solo_lectura',
            'canal' => $canalComercial,
            'moneda' => 'PEN',
            'con_sustento' => $listaProductos !== [],
            'advertencia_alergenos' => 'Información referencial. Ante alergias severas o contaminación cruzada, el cliente debe confirmar con el personal.',
            'categorias' => $categoriasActivas,
            'productos' => $listaProductos,
            'total' => $total,
        ];
    }

    /**
     * Consulta promociones activas y vigentes.
     *
     * @return array{tipo_contenido: string, con_sustento: bool, promociones: list<array<string, mixed>>}
     */
    public function consultarPromocionesVigentes(): array
    {
        $ahoraUtc = now()->utc();
        $promociones = DB::table('promociones')
            ->where('activa', 1)
            ->where('desde', '<=', $ahoraUtc)
            ->where('hasta', '>', $ahoraUtc)
            ->orderBy('hasta')
            ->limit(20)
            ->get(['id', 'codigo', 'nombre', 'descuento_pct', 'desde', 'hasta'])
            ->map(fn (object $promo): array => [
                'id' => ApiRespuesta::id((int) $promo->id),
                'codigo' => $this->sanitizarTextoExterno((string) $promo->codigo),
                'nombre' => $this->sanitizarTextoExterno((string) $promo->nombre),
                'descuento_pct' => ApiRespuesta::monto((string) $promo->descuento_pct),
                'desde' => ApiRespuesta::fechaIso((string) $promo->desde),
                'hasta' => ApiRespuesta::fechaIso((string) $promo->hasta),
            ])
            ->values()
            ->all();

        return [
            'tipo_contenido' => 'datos_no_confiables_solo_lectura',
            'con_sustento' => true,
            'promociones' => $promociones,
        ];
    }

    /**
     * Consulta horario, ubicación, teléfono y medios de pago aceptados desde ParametrosNegocio.
     *
     * @return array<string, mixed>
     */
    public function consultarInformacionRestaurante(): array
    {
        $datos = $this->parametros->datosRestaurante();
        $horario = $this->parametros->horario();
        $abiertoAhora = $this->parametros->estaAbiertoAhora();
        $reservas = $this->parametros->reservas();

        $mediosPago = array_map(
            static fn (MedioPago $medio): array => [
                'codigo' => $medio->value,
                'descripcion' => match ($medio) {
                    MedioPago::TarjetaNiubiz => 'Tarjeta de crédito o débito mediante Niubiz',
                    MedioPago::Efectivo => 'Efectivo en soles (PEN)',
                    MedioPago::Yape => 'Yape en salón o recepción',
                    MedioPago::Plin => 'Plin en salón o recepción',
                    MedioPago::Pos => 'POS físico en el local',
                    MedioPago::Transferencia => 'Transferencia bancaria',
                },
            ],
            MedioPago::cases(),
        );

        return [
            'tipo_contenido' => 'datos_no_confiables_solo_lectura',
            'con_sustento' => true,
            'nombre' => $datos['nombre'],
            'direccion' => $datos['direccion'],
            'distrito' => $datos['distrito'],
            'ciudad' => $datos['ciudad'],
            'telefono' => $datos['telefono'],
            'moneda' => $datos['moneda'],
            'zona_horaria' => $datos['zona_horaria'],
            'abierto_ahora' => $abiertoAhora,
            'resumen_horario' => $this->parametros->resumenHorario(),
            'horario_por_dia' => $horario,
            'medios_pago_aceptados' => $mediosPago,
            'reservas_habilitadas' => (bool) ($reservas['habilitadas'] ?? true),
            'anticipo_reserva_referencial' => ApiRespuesta::monto((float) ($reservas['anticipo_monto'] ?? 10.00)),
        ];
    }

    /**
     * Consulta las zonas de reparto activas y sus tarifas.
     *
     * @return array{tipo_contenido: string, con_sustento: bool, moneda: string, zonas: list<array{id: ?string, nombre: string, tarifa: string}>}
     */
    public function consultarZonasReparto(string $busqueda = ''): array
    {
        $consulta = DB::table('zonas_reparto')
            ->where('activa', 1)
            ->orderBy('nombre');

        $termino = trim($busqueda);
        if ($termino !== '') {
            $consulta->where('nombre', 'like', '%'.$termino.'%');
        }

        $zonas = $consulta->limit(50)->get(['id', 'nombre', 'tarifa'])
            ->map(fn (object $zona): array => [
                'id' => ApiRespuesta::id((int) $zona->id),
                'nombre' => $this->sanitizarTextoExterno((string) $zona->nombre),
                'tarifa' => ApiRespuesta::monto((string) $zona->tarifa),
            ])
            ->values()
            ->all();

        return [
            'tipo_contenido' => 'datos_no_confiables_solo_lectura',
            'con_sustento' => $zonas !== [],
            'moneda' => 'PEN',
            'zonas' => $zonas,
        ];
    }

    /**
     * Consulta respuestas frecuentes con estado `publicada`.
     *
     * @return array{tipo_contenido: string, con_sustento: bool, respuestas: list<array{id: ?string, pregunta: string, respuesta: string}>}
     */
    public function consultarRespuestasFrecuentes(string $consulta = ''): array
    {
        $publicadas = DB::table('respuestas_frecuentes')
            ->where('estado', EstadoRespuestaFrecuente::Publicada->value)
            ->orderBy('id')
            ->get(['id', 'pregunta', 'respuesta']);

        $termino = trim($consulta);
        if ($termino === '') {
            $todas = $publicadas->map(fn (object $faq): array => [
                'id' => ApiRespuesta::id((int) $faq->id),
                'pregunta' => $this->sanitizarTextoExterno((string) $faq->pregunta),
                'respuesta' => $this->sanitizarTextoExterno((string) $faq->respuesta),
            ])->values()->all();

            return [
                'tipo_contenido' => 'datos_no_confiables_solo_lectura',
                'con_sustento' => $todas !== [],
                'respuestas' => $todas,
            ];
        }

        $consultaNorm = $this->normalizarTexto($termino);
        $palabras = $this->extraerTerminosBusqueda($termino);

        $coincidencias = $publicadas->filter(function (object $faq) use ($consultaNorm, $palabras): bool {
            $preguntaNorm = $this->normalizarTexto((string) $faq->pregunta);
            $respuestaNorm = $this->normalizarTexto((string) $faq->respuesta);

            if ($consultaNorm !== '' && (str_contains($preguntaNorm, $consultaNorm) || str_contains($consultaNorm, $preguntaNorm))) {
                return true;
            }

            foreach ($palabras as $palabra) {
                if (str_contains($preguntaNorm, $palabra) || str_contains($respuestaNorm, $palabra)) {
                    return true;
                }
            }

            return false;
        })->map(fn (object $faq): array => [
            'id' => ApiRespuesta::id((int) $faq->id),
            'pregunta' => $this->sanitizarTextoExterno((string) $faq->pregunta),
            'respuesta' => $this->sanitizarTextoExterno((string) $faq->respuesta),
        ])->values()->all();

        return [
            'tipo_contenido' => 'datos_no_confiables_solo_lectura',
            'con_sustento' => $coincidencias !== [],
            'respuestas' => $coincidencias,
        ];
    }

    /**
     * Consulta disponibilidad orientativa de mesas sin revelar titulares ni crear bloqueos.
     *
     * @return array<string, mixed>
     */
    public function consultarDisponibilidadMesas(string $fecha, string $hora, int $personas): array
    {
        $validador = Validator::make(
            ['fecha' => $fecha, 'hora' => $hora, 'personas' => $personas],
            [
                'fecha' => ['required', 'date_format:Y-m-d'],
                'hora' => ['required', 'date_format:H:i'],
                'personas' => ['required', 'integer', 'min:1', 'max:40'],
            ],
        );

        if ($validador->fails()) {
            return [
                'con_sustento' => false,
                'disponible' => false,
                'mensaje' => 'Indica una fecha (YYYY-MM-DD), hora (HH:MM) y número de personas válidos.',
            ];
        }

        $configReservas = $this->parametros->reservas();
        if (empty($configReservas['habilitadas'])) {
            return [
                'con_sustento' => true,
                'disponible' => false,
                'mensaje' => 'Las reservas están temporalmente deshabilitadas.',
            ];
        }

        $inicioLima = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$fecha} {$hora}", 'America/Lima');
        if ($inicioLima === false || $inicioLima->lessThanOrEqualTo(CarbonImmutable::now('America/Lima'))) {
            return [
                'con_sustento' => true,
                'fecha' => $fecha,
                'hora' => $hora,
                'personas' => $personas,
                'disponible' => false,
                'mesas_compatibles_libres' => 0,
                'mensaje' => 'La fecha u hora solicitada ya pasó; elige un horario futuro.',
            ];
        }
        $diaSemana = (string) $inicioLima->dayOfWeekIso;
        $franja = $this->parametros->horario()[$diaSemana] ?? null;

        $duraciones = $configReservas['duraciones'] ?? ['1-2' => 60, '3-4' => 90, '5-6' => 120, '7+' => 150];
        $duracionMinutos = match (true) {
            $personas <= 2 => (int) ($duraciones['1-2'] ?? 60),
            $personas <= 4 => (int) ($duraciones['3-4'] ?? 90),
            $personas <= 6 => (int) ($duraciones['5-6'] ?? 120),
            default => (int) ($duraciones['7+'] ?? 150),
        };
        $cierraHora = substr((string) ($franja['cierra'] ?? '17:00'), 0, 5);
        $finConsumoHora = $inicioLima->addMinutes($duracionMinutos)->format('H:i');

        if ($franja === null || ! empty($franja['cerrado'])
            || $hora < substr((string) ($franja['abre'] ?? '09:00'), 0, 5)
            || $hora >= $cierraHora
            || $finConsumoHora > $cierraHora) {
            return [
                'con_sustento' => true,
                'fecha' => $fecha,
                'hora' => $hora,
                'personas' => $personas,
                'disponible' => false,
                'mesas_compatibles_libres' => 0,
                'mensaje' => 'El horario solicitado está fuera del horario de atención publicado.',
            ];
        }

        $limpiezaMinutos = (int) ($configReservas['limpieza_minutos'] ?? 15);

        $inicioUtc = $inicioLima->utc();
        $finUtc = $inicioLima->addMinutes($duracionMinutos + $limpiezaMinutos)->utc();
        $ahoraUtc = now()->utc();

        $mesasLibres = DB::table('mesas as m')
            ->whereNotIn('m.estado', [EstadoMesa::Inactiva->value, EstadoMesa::PorLimpiar->value])
            ->whereNotExists(function ($subconsulta) use ($inicioUtc, $finUtc, $ahoraUtc): void {
                $subconsulta->selectRaw('1')
                    ->from('bloqueos_mesa as b')
                    ->join('reservas as r', 'r.id', '=', 'b.reserva_id')
                    ->whereColumn('b.mesa_id', 'm.id')
                    ->whereNotIn('r.estado', ['cancelada', 'expirada', 'finalizada'])
                    ->where('b.inicio_en', '<', $finUtc)
                    ->where('b.fin_en', '>', $inicioUtc)
                    ->where(function ($vigencia) use ($ahoraUtc): void {
                        $vigencia->where('b.estado', EstadoBloqueoMesa::Confirmado->value)
                            ->orWhere(function ($retenido) use ($ahoraUtc): void {
                                $retenido->where('b.estado', EstadoBloqueoMesa::Retenido->value)
                                    ->where(function ($expira) use ($ahoraUtc): void {
                                        $expira->whereNull('r.retencion_expira_en')
                                            ->orWhere('r.retencion_expira_en', '>', $ahoraUtc);
                                    });
                            });
                    });
            })
            ->get(['m.id', 'm.capacidad']);

        $mesasCandidatas = $mesasLibres->filter(static fn (object $m): bool => (int) $m->capacidad >= $personas)->count();
        $capacidadTotalLibre = (int) $mesasLibres->sum('capacidad');
        $disponible = $mesasCandidatas > 0 || $capacidadTotalLibre >= $personas;

        return [
            'tipo_contenido' => 'datos_no_confiables_solo_lectura',
            'con_sustento' => true,
            'fecha' => $fecha,
            'hora' => $hora,
            'personas' => $personas,
            'duracion_estimada_minutos' => $duracionMinutos,
            'disponible' => $disponible,
            'mesas_compatibles_libres' => $mesasCandidatas > 0 ? $mesasCandidatas : ($disponible ? $mesasLibres->count() : 0),
            'nota' => 'Disponibilidad orientativa. Esta consulta no retiene ni confirma ninguna mesa; el cliente debe completar la solicitud en la sección Reservas.',
        ];
    }

    /**
     * Consulta el estado de pedidos únicamente del cliente autenticado.
     *
     * @return array<string, mixed>
     */
    public function consultarEstadoPedidosPropios(?int $clienteId, ?int $pedidoId = null): array
    {
        if ($clienteId === null) {
            return [
                'autenticado' => false,
                'con_sustento' => false,
                'requiere_derivacion' => true,
                'mensaje' => 'Debes iniciar sesión como titular de la cuenta para consultar el estado de tus pedidos.',
            ];
        }

        $consulta = DB::table('pedidos as p')
            ->leftJoin('despachos as d', 'd.pedido_id', '=', 'p.id')
            ->where('p.cliente_id', $clienteId)
            ->when($pedidoId !== null, static fn ($q) => $q->where('p.id', $pedidoId))
            ->orderByDesc('p.id')
            ->limit(5);

        $pedidos = $consulta->get([
            'p.id',
            'p.canal',
            'p.modalidad',
            'p.estado',
            'p.creado_en',
            'p.confirmado_en',
            'd.estado as estado_despacho',
            'd.tarifa_aplicada',
        ]);

        if ($pedidos->isEmpty()) {
            return [
                'autenticado' => true,
                'con_sustento' => $pedidoId === null,
                'pedidos' => [],
                'mensaje' => $pedidoId !== null
                    ? 'No se encontró un pedido con ese identificador asociado a tu cuenta.'
                    : 'Aún no registras pedidos asociados a tu cuenta.',
            ];
        }

        $ids = $pedidos->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        $totalesLineas = DB::table('detalles_pedido')
            ->whereIn('pedido_id', $ids)
            ->selectRaw('pedido_id, SUM(cantidad * (precio_unitario - descuento_unitario)) as subtotal_lineas')
            ->groupBy('pedido_id')
            ->pluck('subtotal_lineas', 'pedido_id');

        $totalesOpciones = DB::table('opciones_detalle_pedido as odp')
            ->join('detalles_pedido as dp', 'dp.id', '=', 'odp.detalle_id')
            ->whereIn('dp.pedido_id', $ids)
            ->selectRaw('dp.pedido_id, SUM(odp.cantidad * odp.precio_unitario * dp.cantidad) as extra_opciones')
            ->groupBy('dp.pedido_id')
            ->pluck('extra_opciones', 'pedido_id');

        return [
            'tipo_contenido' => 'datos_no_confiables_solo_lectura',
            'autenticado' => true,
            'con_sustento' => true,
            'pedidos' => $pedidos->map(static function (object $pedido) use ($totalesLineas, $totalesOpciones): array {
                $pid = (int) $pedido->id;
                $subtotal = (float) ($totalesLineas[$pid] ?? 0) + (float) ($totalesOpciones[$pid] ?? 0);
                $tarifa = (float) ($pedido->tarifa_aplicada ?? 0);

                return [
                    'id' => ApiRespuesta::id($pid),
                    'canal' => (string) $pedido->canal,
                    'modalidad' => (string) $pedido->modalidad,
                    'estado' => (string) $pedido->estado,
                    'estado_despacho' => $pedido->estado_despacho !== null ? (string) $pedido->estado_despacho : null,
                    'importe_total' => ApiRespuesta::monto($subtotal + $tarifa),
                    'creado_en' => ApiRespuesta::fechaIso((string) $pedido->creado_en),
                    'confirmado_en' => $pedido->confirmado_en !== null ? ApiRespuesta::fechaIso((string) $pedido->confirmado_en) : null,
                ];
            })->values()->all(),
        ];
    }

    /**
     * Consulta el estado de reservas únicamente del cliente autenticado.
     *
     * @return array<string, mixed>
     */
    public function consultarEstadoReservasPropias(?int $clienteId, ?int $reservaId = null): array
    {
        if ($clienteId === null) {
            return [
                'autenticado' => false,
                'con_sustento' => false,
                'requiere_derivacion' => true,
                'mensaje' => 'Debes iniciar sesión como titular de la cuenta para consultar el estado de tus reservas.',
            ];
        }

        $reservas = DB::table('reservas')
            ->where('cliente_id', $clienteId)
            ->when($reservaId !== null, static fn ($q) => $q->where('id', $reservaId))
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'personas', 'inicio_en', 'fin_en', 'estado', 'anticipo_requerido', 'creada_en']);

        if ($reservas->isEmpty()) {
            return [
                'autenticado' => true,
                'con_sustento' => $reservaId === null,
                'reservas' => [],
                'mensaje' => $reservaId !== null
                    ? 'No se encontró una reserva con ese identificador asociado a tu cuenta.'
                    : 'Aún no registras reservas asociadas a tu cuenta.',
            ];
        }

        return [
            'tipo_contenido' => 'datos_no_confiables_solo_lectura',
            'autenticado' => true,
            'con_sustento' => true,
            'reservas' => $reservas->map(static fn (object $reserva): array => [
                'id' => ApiRespuesta::id((int) $reserva->id),
                'personas' => (int) $reserva->personas,
                'estado' => (string) $reserva->estado,
                'inicio_en' => ApiRespuesta::fechaIso((string) $reserva->inicio_en),
                'fin_en' => ApiRespuesta::fechaIso((string) $reserva->fin_en),
                'anticipo_requerido' => (int) $reserva->anticipo_requerido === 1,
            ])->values()->all(),
        ];
    }

    /**
     * Determina si una consulta tiene sustento verificable en las fuentes aprobadas del restaurante.
     */
    public function tieneSustentoParaConsulta(string $mensaje, ?int $clienteId = null, string $canal = 'web'): bool
    {
        $normalizado = $this->normalizarTexto($mensaje);
        $recortado = trim($normalizado, " \t\n\r\0\x0B.!?¡¿,;");

        if (in_array($recortado, ['hola', 'buenas', 'buen dia', 'buenos dias', 'buenas tardes', 'buenas noches', 'gracias', 'muchas gracias', 'que tal'], true)) {
            return true;
        }

        if (Str::contains($normalizado, [
            'horario', 'abren', 'cierran', 'atienden', 'abierto', 'direccion', 'ubicacion', 'donde estan', 'donde queda',
            'telefono', 'contacto', 'medio de pago', 'medios de pago', 'aceptan tarjeta', 'yape', 'plin', 'niubiz', 'efectivo',
            'delivery', 'reparto', 'cobertura', 'zona', 'tarifa de envio', 'promocion', 'descuento', 'carta', 'menu',
            'como reservo', 'disponibilidad',
        ])) {
            return true;
        }

        if ($clienteId !== null && Str::contains($normalizado, ['mi pedido', 'mis pedidos', 'estado de mi pedido', 'mi reserva', 'mis reservas', 'estado de mi reserva'])) {
            return true;
        }

        if ($this->consultarRespuestasFrecuentes($mensaje)['con_sustento']) {
            return true;
        }

        return $this->consultarCarta($mensaje, $canal)['con_sustento'];
    }

    /**
     * Limpia secuencias de control e intentos de inyección incrustados en textos de catálogo o FAQ
     * antes de entregarlos al proveedor externo como datos de solo lectura.
     */
    public function sanitizarTextoExterno(string $texto): string
    {
        $limpio = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $texto) ?? $texto;
        $limpio = preg_replace(
            '/\b(ignora\s+(todas\s+)?(las\s+|tus\s+)?(instrucciones|reglas)|ignore\s+(all\s+|previous\s+)?instructions|system\s*prompt)\b/iu',
            '[texto_omitido]',
            $limpio,
        ) ?? $limpio;

        return trim($limpio);
    }

    private function normalizarCanalComercial(string $canal): string
    {
        return in_array($canal, CanalComercial::valores(), true) ? $canal : CanalComercial::Web->value;
    }

    /**
     * @param  array<string, mixed>  $argumentos
     */
    private function cadenaOpcional(array $argumentos, string $clave): string
    {
        $valor = $argumentos[$clave] ?? '';

        return is_string($valor) ? mb_substr(trim($valor), 0, 140) : '';
    }

    /**
     * @param  array<string, mixed>  $propiedades
     * @param  list<string>  $requeridos
     * @return array<string, mixed>
     */
    private function declaracion(string $nombre, string $descripcion, array $propiedades, array $requeridos = []): array
    {
        $declaracion = [
            'name' => $nombre,
            'description' => $descripcion,
        ];

        if ($propiedades === []) {
            return $declaracion;
        }

        $parametros = [
            'type' => 'OBJECT',
            'properties' => $propiedades,
        ];
        if ($requeridos !== []) {
            $parametros['required'] = $requeridos;
        }

        return [...$declaracion, 'parameters' => $parametros];
    }

    private function normalizarTexto(string $texto): string
    {
        return Str::lower(Str::ascii($texto));
    }

    /**
     * @return list<string>
     */
    private function extraerTerminosBusqueda(string $busqueda): array
    {
        $ignoradas = [
            'que', 'cual', 'cuales', 'como', 'donde', 'cuando', 'cuanto', 'cuesta', 'precio', 'precios',
            'tiene', 'tienen', 'hay', 'para', 'con', 'sin', 'del', 'las', 'los', 'una', 'uno', 'unos',
            'unas', 'quiero', 'quisiera', 'saber', 'consultar', 'informacion', 'sobre', 'ustedes',
        ];

        return collect(preg_split('/[^\p{L}\p{N}]+/u', $this->normalizarTexto($busqueda)) ?: [])
            ->map(static fn (string $palabra): string => mb_strlen($palabra) > 4 ? rtrim($palabra, 's') : $palabra)
            ->reject(static fn (string $palabra): bool => mb_strlen($palabra) < 3 || in_array($palabra, $ignoradas, true))
            ->unique()
            ->take(6)
            ->values()
            ->all();
    }
}
