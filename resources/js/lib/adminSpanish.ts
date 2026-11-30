const states: Record<string, string> = {
    active: "Activo",
    inactive: "Inactivo",
    available: "Disponible",
    unavailable: "No disponible",
    occupied: "Ocupada",
    reserved: "Reservada",
    maintenance: "En mantenimiento",
    pending: "Pendiente",
    approved: "Aprobado",
    rejected: "Rechazado",
    open: "Abierto",
    closed: "Cerrado",
    completed: "Completado",
    failed: "Fallido",
    deleted: "Eliminado",
    valid: "Válido",
    invalid: "No válido",
    not_available: "No disponible",
    unverified: "Sin verificar",
    draft: "Borrador",
    sent: "Enviado",
    partially_received: "Recibido parcialmente",
    received: "Recibido",
    cancelled: "Cancelado",
    canceled: "Cancelado",
    scheduled: "Programado",
    in_progress: "En curso",
    waiting_user: "En espera del usuario",
    resolved: "Resuelto",
    paid: "Pagado",
    refunded: "Reembolsado",
    revoked: "Revocado",
    issued: "Emitido",
    voided: "Anulado",
    used: "Utilizado",
    success: "Correcto",
    warning: "Advertencia",
    error: "Error",
    info: "Información",
    not_checked: "Sin verificar",
    configured: "Configurado",
    needs_configuration: "Requiere configuración",
    SIN_DOCUMENTO: "Sin documento",
    CONFIRMED: "Confirmada",
    CHECKED_IN: "En recepción",
    IN_SERVICE: "En mesa / Servicio",
    NO_SHOW: "No asistió",
    COMPLETED: "Completada",
    CANCELLED: "Cancelada",
    PENDING_PAYMENT: "Pendiente de anticipo",
    PAID: "Pagado",
    PARTIALLY_REFUNDED: "Devolución parcial",
    REFUND_PENDING: "Devolución pendiente",
    RETAINED: "Retenido por inasistencia",
    REFUNDED: "Reembolsado",
    EXPIRED: "Expirado",
    activo: "Activo",
    inactivo: "Inactivo",
    bloqueado: "Bloqueado",
    libre: "Disponible",
    ocupada: "Ocupada",
    por_limpiar: "Por limpiar",
    inactiva: "Inactiva",
    borrador: "Borrador",
    pendiente_confirmacion: "Pendiente de confirmación",
    confirmado: "Confirmado",
    en_preparacion: "En preparación",
    listo: "Listo",
    entregado: "Entregado",
    cancelado: "Cancelado",
    rechazado: "Rechazado",
    retenida: "Retenida",
    confirmada: "Confirmada",
    atendida: "En mesa / Atendida",
    finalizada: "Finalizada",
    expirada: "Expirada",
    cancelada: "Cancelada",
    registrada: "Registrada",
    aceptada: "Aceptada",
    lista: "Lista",
    servida: "Servida",
    pendiente: "Pendiente",
    empaquetado: "Empaquetado",
    en_ruta: "En reparto",
    incidencia: "Incidencia",
    creado: "Creado",
    aprobado: "Aprobado",
    abierta: "Abierta",
    cuenta_solicitada: "Cuenta solicitada",
    pagada: "Pagada",
    cerrada: "Cerrada",
    bot: "Asistente IA",
    derivada: "Derivada a asesor",
    atencion_humana: "Atención humana",
};

const codedFields: Record<string, Record<string, string>> = {
    priority: {
        low: "Baja",
        normal: "Normal",
        medium: "Media",
        high: "Alta",
        urgent: "Urgente",
    },
    order_type: {
        Delivery: "Entrega a domicilio",
        delivery: "Entrega a domicilio",
        takeaway: "Para llevar",
        pickup: "Para llevar",
        dine_in: "En mesa",
        online: "En línea",
        reservation: "Reserva",
    },
    role_name: {
        admin: "Administrador",
        Admin: "Administrador",
        administrador: "Administrador",
        customer: "Cliente",
        Customer: "Cliente",
        cliente: "Cliente",
        mozo: "Mozo",
        recepcion: "Recepción",
        cocina_barra: "Cocina y barra",
        caja: "Caja",
        despacho: "Despacho",
        limpieza: "Limpieza",
        agente_atencion: "Agente de atención",
        responsable_personal: "Responsable de personal",
        owner: "Dueño",
        Owner: "Dueño",
        collaborator: "Colaborador",
        cashier: "Cajero",
        waiter: "Mesero",
        cook: "Cocinero",
        courier: "Repartidor",
        manager: "Supervisor",
    },
    unit: {
        unit: "unidad",
        units: "unidades",
        unid: "unid.",
        piece: "pieza",
        pieces: "piezas",
        pack: "paquete",
        bottle: "botella",
        liter: "litro",
        liters: "litros",
        kilogram: "kilogramo",
        kg: "kg",
        lt: "L",
        porcion: "porción",
        atado: "atado",
    },
    movement_type: {
        initial: "Inicial",
        entry: "Entrada",
        exit: "Salida",
        adjustment: "Ajuste",
        waste: "Merma",
        sale: "Venta",
        purchase: "Compra",
        income: "Ingreso",
        expense: "Egreso",
    },
    employment_type: {
        full_time: "Tiempo completo",
        part_time: "Tiempo parcial",
        temporary: "Temporal",
        contractor: "Contratista",
        hourly: "Por horas",
    },
    backup_kind: {
        manual: "Manual",
        automatic: "Automática",
        pre_restore: "Antes de restaurar",
    },
    order_channel: {
        admin: "Administración",
        pos: "Salón / POS",
        web: "Tienda en línea",
        mobile: "App Móvil",
    },
    payment_method: {
        cash: "Efectivo",
        card: "Tarjeta",
        transfer: "Transferencia",
        wallet: "Yape / Plin",
    },
    payment_preference: {
        cash: "Efectivo",
        card: "Tarjeta",
        transfer: "Transferencia",
        wallet: "Yape / Plin",
    },
    promotion_type: {
        automatic: "Automática",
        coupon: "Cupón",
    },
    discount_type: {
        percentage: "Porcentaje (%)",
        fixed: "Monto fijo (S/)",
    },
    reward_type: {
        discount_soles: "Descuento en soles",
        percentage: "Descuento porcentual",
        free_product: "Producto de cortesía",
    },
    tier: {
        bronze: "Bronce",
        silver: "Plata",
        gold: "Oro",
        platinum: "Platino",
    },
    costing_method: {
        average: "Costo promedio ponderado",
        fifo: "PEPS (FIFO)",
    },
};

const eventModules: Record<string, string> = {
    auth: "Autenticación",
    backup: "Copia de seguridad",
    cash: "Caja",
    categories: "Categorías",
    customers: "Clientes",
    delivery: "Entregas",
    ingredients: "Ingredientes",
    inventory: "Inventario",
    invoice: "Comprobante",
    kitchen: "Cocina",
    loyalty: "Fidelización",
    orders: "Pedidos",
    product: "Producto",
    products: "Productos",
    product_review: "Reseña del producto",
    profile: "Perfil",
    promotion: "Promoción",
    purchase_order: "Orden de compra",
    reservation: "Reserva",
    reservations: "Reservas",
    retention: "Retención de datos",
    roles: "Roles",
    storefront: "Tienda",
    supplier: "Proveedor",
    table: "Mesa",
    users: "Usuarios",
};

const eventActions: Record<string, string> = {
    login: "Inicio de sesión",
    login_failed: "Inicio de sesión fallido",
    login_blocked: "Acceso bloqueado",
    logout: "Cierre de sesión",
    register: "Registro",
    password_reset_completed: "Contraseña restablecida",
    password_reset_requested: "Recuperación de contraseña solicitada",
    created: "Registro creado",
    create: "Registro creado",
    updated: "Registro actualizado",
    update: "Registro actualizado",
    deleted: "Registro eliminado",
    downloaded: "Archivo descargado",
    failed: "Operación fallida",
    restored: "Restauración realizada",
    verified: "Integridad verificada",
    closed: "Cierre realizado",
    opened: "Apertura realizada",
    movement_registered: "Movimiento registrado",
    status_changed: "Estado actualizado",
    status: "Estado actualizado",
    address_default: "Dirección predeterminada actualizada",
    address_status: "Estado de dirección actualizado",
    details_saved: "Detalles guardados",
    adjusted: "Existencias ajustadas",
    costing_method_changed: "Método de valoración actualizado",
    issued_internal: "Comprobante emitido",
    voided_internal: "Comprobante anulado",
    points_adjusted: "Puntos ajustados",
    redemption_status_changed: "Estado del canje actualizado",
    reward_redeemed: "Recompensa canjeada",
    reward_status_changed: "Estado de recompensa actualizado",
    settings_updated: "Configuración actualizada",
    cancelled: "Cancelado",
    customer_cancelled: "Cancelado por el cliente",
    paid: "Pago registrado",
    refunded: "Reembolso realizado",
    moderated: "Reseña moderada",
    password_change_failed: "Cambio de contraseña fallido",
    password_changed: "Contraseña actualizada",
    preferences_updated: "Preferencias actualizadas",
    marked_sent_manual: "Envío registrado manualmente",
    received: "Recepción registrada",
    sent: "Enviado",
    store_created: "Reserva creada desde la tienda",
    applied: "Aplicado",
    favorite_toggled: "Favoritos actualizados",
    order_created: "Pedido creado",
    review_submitted: "Reseña enviada",
};

function lookup(
    dictionary: Record<string, string> | undefined,
    key: string,
): string | undefined {
    return dictionary && Object.hasOwn(dictionary, key)
        ? dictionary[key]
        : undefined;
}

export function adminText(value: unknown, field = "", section = ""): string {
    if (value === null || value === undefined || value === "") {
        return "—";
    }
    if (typeof value === "boolean") {
        return value ? "Sí" : "No";
    }
    if (
        [
            "status",
            "effective_status",
            "payment_status",
            "verification_status",
            "operational_status",
            "last_check_status",
            "delivery_status",
        ].includes(field)
    ) {
        if (section === "soporte") {
            const supportMap: Record<string, string> = {
                open: "Pendiente",
                in_progress: "En atención",
                waiting_user: "Esperando cliente",
                resolved: "Resuelto",
                closed: "Resuelto",
            };
            const lower = String(value).toLowerCase();
            const supportStatus =
                lookup(supportMap, String(value)) ?? lookup(supportMap, lower);
            if (supportStatus) {
                return supportStatus;
            }
        }
        return (
            lookup(states, String(value)) ??
            lookup(states, String(value).toLowerCase()) ??
            String(value)
        );
    }
    if (field === "event_code") {
        const [module, ...action] = String(value).split(".");
        return `${lookup(eventModules, module) ?? "Sistema"} · ${lookup(eventActions, action.join(".")) ?? "Actividad registrada"}`;
    }
    if (field === "category" && section === "soporte") {
        const supportCategories: Record<string, string> = {
            technical: "Problema técnico",
            orders: "Pedidos y ventas",
            reservations: "Reservas",
            loyalty: "Puntos y Club DeSego",
            inventory: "Inventario",
            billing: "Pagos y comprobantes",
            access: "Acceso y permisos",
            other: "Otro",
        };

        return lookup(supportCategories, String(value)) ?? String(value);
    }
    const rawValue = String(value);
    const resolved =
        lookup(codedFields[field], rawValue) ??
        lookup(codedFields[field], rawValue.toLowerCase()) ??
        lookup(states, rawValue) ??
        lookup(states, rawValue.toLowerCase());
    if (resolved) {
        return resolved;
    }
    if (field && field === rawValue && rawValue.includes("_")) {
        const cleaned = rawValue.replace(/_/g, " ").trim();
        return cleaned.charAt(0).toUpperCase() + cleaned.slice(1);
    }
    return rawValue;
}

export function adminModuleTitle(item: { key: string; title: string }): string {
    const moduleTitles: Record<string, string> = {
        delivery: "Entregas a domicilio",
        fidelizacion: "Fidelización",
        auditoria: "Auditoría",
    };

    return lookup(moduleTitles, item.key) ?? item.title;
}

export function adminDateTime(value: unknown): string {
    if (!value) {
        return "—";
    }
    const text = String(value);
    const instant = new Date(
        text.replace(" ", "T") + (/(Z|[+-]\d{2}:\d{2})$/.test(text) ? "" : "Z"),
    );
    return Number.isNaN(instant.getTime())
        ? text
        : new Intl.DateTimeFormat("es-PE", {
              timeZone: "America/Lima",
              dateStyle: "medium",
              timeStyle: "short",
          }).format(instant);
}
