<?php

namespace App\Support\Desego\Domain;

/**
 * Permisos de la matriz RBAC (tabla permisos.codigo). La asignación por rol vive en {@see self::paraRol()}.
 */
enum Permiso: string
{
    case CatalogoVer = 'catalogo.ver';
    case CatalogoAdministrar = 'catalogo.administrar';
    case PedidoCrear = 'pedido.crear';
    case PedidoVer = 'pedido.ver';
    case PedidoCancelar = 'pedido.cancelar';
    case ReservaCrear = 'reserva.crear';
    case ReservaCancelar = 'reserva.cancelar';
    case ReservaVer = 'reserva.ver';
    case MesaAtender = 'mesa.atender';
    case MesaLimpiar = 'mesa.limpiar';
    case ComandaCrear = 'comanda.crear';
    case PreparacionActualizar = 'preparacion.actualizar';
    case DespachoActualizar = 'despacho.actualizar';
    case CajaCobrar = 'caja.cobrar';
    case CajaConciliar = 'caja.conciliar';
    case AtencionConsultar = 'atencion.consultar';
    case AtencionResponder = 'atencion.responder';
    case ClienteVerPropio = 'cliente.ver_propio';
    case ClienteVer = 'cliente.ver';
    case PersonalConsultar = 'personal.consultar';
    case PersonalAdministrar = 'personal.administrar';
    case ReporteVer = 'reporte.ver';
    case AuditoriaVer = 'auditoria.ver';
    case IntegracionSupervisar = 'integracion.supervisar';
    case RolesAdministrar = 'roles.administrar';
    case ConfiguracionAdministrar = 'configuracion.administrar';

    public function descripcion(): string
    {
        return match ($this) {
            self::CatalogoVer => 'Consultar la carta publicada.',
            self::CatalogoAdministrar => 'Administrar productos, variantes, precios, promociones y disponibilidad.',
            self::PedidoCrear => 'Crear y confirmar pedidos según el perfil autorizado.',
            self::PedidoVer => 'Consultar pedidos propios o asignados.',
            self::PedidoCancelar => 'Cancelar pedidos según estado y titularidad.',
            self::ReservaCrear => 'Registrar reservas y retenciones de mesa.',
            self::ReservaCancelar => 'Cancelar o reprogramar reservas según estado.',
            self::ReservaVer => 'Consultar el calendario y el detalle de reservas.',
            self::MesaAtender => 'Abrir sesiones de consumo, validar ocupación y atender mesas.',
            self::MesaLimpiar => 'Registrar la limpieza y liberar mesas.',
            self::ComandaCrear => 'Registrar comandas dentro de una sesión de mesa.',
            self::PreparacionActualizar => 'Actualizar el estado de preparaciones de la estación asignada.',
            self::DespachoActualizar => 'Actualizar entregas, salidas e incidencias de despacho.',
            self::CajaCobrar => 'Registrar cobros contra el saldo exigible de una cuenta.',
            self::CajaConciliar => 'Conciliar pagos, reembolsos y comprobantes.',
            self::AtencionConsultar => 'Usar el chatbot y consultar conversaciones propias.',
            self::AtencionResponder => 'Responder conversaciones derivadas a atención humana.',
            self::ClienteVerPropio => 'Ver y editar el perfil, direcciones y preferencias propias.',
            self::ClienteVer => 'Consultar fichas de clientes para atención.',
            self::PersonalConsultar => 'Consultar turnos, asistencias y ausencias.',
            self::PersonalAdministrar => 'Programar turnos y resolver solicitudes de ausencia.',
            self::ReporteVer => 'Ver indicadores e informes.',
            self::AuditoriaVer => 'Consultar la auditoría de eventos.',
            self::IntegracionSupervisar => 'Supervisar eventos externos y reintentos.',
            self::RolesAdministrar => 'Administrar usuarios, roles y permisos.',
            self::ConfiguracionAdministrar => 'Modificar los parámetros del negocio.',
        };
    }

    /**
     * @return list<self>
     */
    public static function paraRol(Rol $rol): array
    {
        return match ($rol) {
            Rol::Administrador => self::cases(),
            Rol::Cliente => [self::CatalogoVer, self::PedidoCrear, self::PedidoVer, self::PedidoCancelar, self::ReservaCrear, self::ReservaCancelar, self::ClienteVerPropio, self::AtencionConsultar],
            Rol::Mozo => [self::CatalogoVer, self::PedidoCrear, self::PedidoVer, self::MesaAtender, self::ComandaCrear, self::ReservaVer],
            Rol::Recepcion => [self::CatalogoVer, self::ReservaCrear, self::ReservaCancelar, self::ReservaVer, self::MesaAtender, self::PedidoVer, self::ClienteVer],
            Rol::CocinaBarra => [self::PedidoVer, self::PreparacionActualizar],
            Rol::Caja => [self::PedidoVer, self::ReservaVer, self::CajaCobrar, self::CajaConciliar, self::ReporteVer],
            Rol::Despacho => [self::PedidoVer, self::DespachoActualizar],
            Rol::Limpieza => [self::MesaLimpiar],
            Rol::AgenteAtencion => [self::AtencionConsultar, self::AtencionResponder, self::ClienteVer, self::PedidoVer, self::ReservaVer],
            Rol::ResponsablePersonal => [self::PersonalConsultar, self::PersonalAdministrar],
        };
    }

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
