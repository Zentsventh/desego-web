<?php

use App\Services\Admin\Secciones\AlergenosSeccion;
use App\Services\Admin\Secciones\AuditoriaSeccion;
use App\Services\Admin\Secciones\CajaSeccion;
use App\Services\Admin\Secciones\CartaSeccion;
use App\Services\Admin\Secciones\CategoriasSeccion;
use App\Services\Admin\Secciones\ChatbotSeccion;
use App\Services\Admin\Secciones\ClientesSeccion;
use App\Services\Admin\Secciones\CocinaSeccion;
use App\Services\Admin\Secciones\ConciliacionSeccion;
use App\Services\Admin\Secciones\ConfiguracionSeccion;
use App\Services\Admin\Secciones\DashboardSeccion;
use App\Services\Admin\Secciones\DeliverySeccion;
use App\Services\Admin\Secciones\EquipoSeccion;
use App\Services\Admin\Secciones\IntegracionesSeccion;
use App\Services\Admin\Secciones\PedidosSeccion;
use App\Services\Admin\Secciones\PromocionesSeccion;
use App\Services\Admin\Secciones\ReportesSeccion;
use App\Services\Admin\Secciones\ReservasSeccion;
use App\Services\Admin\Secciones\RolesSeccion;
use App\Services\Admin\Secciones\SalonSeccion;
use App\Services\Admin\Secciones\UsuariosSeccion;

return [
    'secciones' => [
        DashboardSeccion::class,
        SalonSeccion::class,
        PedidosSeccion::class,
        CocinaSeccion::class,
        DeliverySeccion::class,
        ReservasSeccion::class,
        CajaSeccion::class,
        ConciliacionSeccion::class,
        CartaSeccion::class,
        CategoriasSeccion::class,
        AlergenosSeccion::class,
        PromocionesSeccion::class,
        ClientesSeccion::class,
        ChatbotSeccion::class,
        ReportesSeccion::class,
        EquipoSeccion::class,
        ConfiguracionSeccion::class,
        IntegracionesSeccion::class,
        UsuariosSeccion::class,
        RolesSeccion::class,
        AuditoriaSeccion::class,
    ],
];
