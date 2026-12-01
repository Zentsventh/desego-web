import React, {
    lazy,
    Suspense,
    useEffect,
    useMemo,
    useRef,
    useState,
} from "react";
import { Head, Link, router, usePage } from "@inertiajs/react";
import {
    AlertTriangle,
    Award,
    BarChart3,
    Bell,
    CalendarDays,
    CircleDollarSign,
    Clock3,
    ClipboardList,
    ArrowUpRight,
    Check,
    Flame,
    Gift,
    LayoutGrid,
    LogOut,
    MapPin,
    Menu,
    Package,
    PanelLeftClose,
    PanelLeftOpen,
    PanelsTopLeft,
    Plus,
    RefreshCw,
    Search,
    Smartphone,
    Sparkles,
    Store,
    Truck,
    UsersRound,
    UtensilsCrossed,
} from "lucide-react";
import {
    availableTouchStations,
    readTouchModePreference,
    resolveTouchStation,
    saveTouchModePreference,
    TOUCH_STATIONS,
    type TouchStation,
    type TouchStationMeta,
} from "../../lib/touchMode";
import AdminSubTabs, {
    type AdminSubTab,
} from "../../Components/Admin/AdminSubTabs";
import { money } from "../../Components/Restaurant/ShopParts";
import AdminNavigation, {
    AdminTools,
} from "../../Components/Restaurant/AdminNavigation";
import { adminModuleTitle, adminText } from "../../lib/adminSpanish";
import type {
    AdminPageProps,
    AdminRow,
} from "../../Components/Admin/adminTypes";
import AdminRecordTable from "../../Components/Admin/AdminRecordTable";
import AdminOrdersWorkspace from "../../Components/Admin/AdminOrdersWorkspace";
import AdminStatusBadge from "../../Components/Admin/AdminStatusBadge";
import { AdminRecordDetailModal } from "../../Components/Admin/AdminRecordDetailModal";
import { display } from "../../Components/Admin/adminDisplay";
import {
    buildWeek,
    SalesChart,
    StatusDonut,
} from "../../Components/Admin/AdminDashboardCharts";
import "../../../css/restaurant-glass.css";
import "../../../css/touch-stations.css";
import "../../../css/admin-saas-upgrade.css";

const TouchKitchenBoard = lazy(
    () => import("../../Components/Admin/Touch/TouchKitchenBoard"),
);
const TouchWaiterBoard = lazy(
    () => import("../../Components/Admin/Touch/TouchWaiterBoard"),
);
const TouchCleaningBoard = lazy(
    () => import("../../Components/Admin/Touch/TouchCleaningBoard"),
);
const TouchCashierBoard = lazy(
    () => import("../../Components/Admin/Touch/TouchCashierBoard"),
);
const TouchDeliveryBoard = lazy(
    () => import("../../Components/Admin/Touch/TouchDeliveryBoard"),
);
const TouchHostBoard = lazy(
    () => import("../../Components/Admin/Touch/TouchHostBoard"),
);
const TouchStationHub = lazy(
    () => import("../../Components/Admin/Touch/TouchStationHub"),
);

type AdminSectionErrorBoundaryProps = {
    section: string;
    children: React.ReactNode;
};
type AdminSectionErrorBoundaryState = { error: Error | null };
const AdminReservationTables = lazy(
    () => import("../../Components/Restaurant/AdminReservationTables"),
);
const AdminEditor = lazy(() => import("../../Components/Admin/AdminEditor"));
const DiningFloor = lazy(
    () => import("../../Components/Restaurant/DiningFloor"),
);
const AdminRoles = lazy(() => import("../../Components/Restaurant/AdminRoles"));
const AdminChatHistory = lazy(
    () => import("../../Components/Restaurant/AdminChatHistory"),
);
const AdminSettingsPanel = lazy(
    () => import("../../Components/Restaurant/AdminSettingsPanel"),
);
const AdminDeliveryZones = lazy(
    () => import("../../Components/Restaurant/AdminDeliveryZones"),
);
const AdminReservationCalendar = lazy(
    () => import("../../Components/Restaurant/AdminReservationCalendar"),
);
const AdminReportsDashboard = lazy(
    () => import("../../Components/Admin/AdminReportsDashboard"),
);

const COLUMN_LABELS: Record<string, string> = {
    id: "ID",
    ticket_number: "N.° Ticket",
    creator_name: "Cliente",
    creator_email: "Correo",
    subject: "Asunto",
    priority: "Prioridad",
    attachment_url: "Adjunto / Evidencia",
    message_count: "Mensajes",
    order_number: "Pedido",
    item_summary: "Productos",
    customer_name: "Cliente",
    order_type: "Canal",
    order_channel: "Origen",
    payment_status: "Estado de pago",
    payment_method: "Medio de pago",
    payment_preference: "Preferencia de pago",
    subtotal: "Subtotal",
    discount: "Descuento",
    delivery_fee: "Envío",
    total: "Total",
    created_at: "Fecha",
    updated_at: "Actualizado",
    paid_at: "Fecha de cobro",
    name: "Nombre",
    full_name: "Nombre completo",
    reviewer_name: "Cliente",
    moderator_name: "Moderador",
    product_name: "Producto",
    supplier_name: "Proveedor",
    branch_name: "Sucursal",
    employee_name: "Colaborador",
    user_name: "Usuario",
    actor_name: "Usuario",
    price: "Precio",
    category: "Categoría",
    stock_quantity: "Existencia",
    unit: "Unidad",
    min_stock: "Stock mínimo",
    cost_per_unit: "Costo unitario",
    unit_cost: "Costo unitario",
    status: "Estado",
    operational_status: "Estado operativo",
    effective_status: "Estado actual",
    last_check_status: "Última verificación",
    phone: "Celular",
    customer_phone: "Celular",
    email: "Correo",
    customer_email: "Correo",
    reservation_code: "Reserva",
    guest_count: "Personas",
    reservation_at: "Fecha de reserva",
    duration_minutes: "Duración (min)",
    table_label: "Mesa",
    table_number: "N.° Mesa",
    zone: "Zona",
    capacity: "Capacidad",
    advance_amount: "Anticipo",
    applied_credit_amount: "Crédito aplicado",
    arrival_deadline: "Límite tolerancia",
    checked_in_at: "Llegada cliente",
    seating: "Distribución mesas",
    customer_code: "Código cliente",
    document_type: "Tipo doc.",
    document_number: "N.° documento",
    orders_count: "Pedidos",
    total_spent: "Consumo total",
    role_name: "Rol",
    code: "Código",
    description: "Descripción",
    event_code: "Evento",
    ip_address: "Dirección IP",
    file_name: "Archivo",
    size_bytes: "Tamaño",
    verification_status: "Integridad",
    employee_code: "Código",
    job_title: "Puesto",
    employment_type: "Tipo de contrato",
    hire_date: "Contratación",
    hourly_rate: "Tarifa / hora",
    opened_at: "Apertura",
    closed_at: "Cierre",
    opening_amount: "Monto inicial",
    expected_closing: "Esperado",
    counted_closing: "Contado",
    difference_amount: "Diferencia",
    movement_type: "Movimiento",
    quantity_delta: "Variación",
    previous_quantity: "Stock anterior",
    new_quantity: "Nuevo stock",
    reference: "Referencia",
    notes: "Notas",
    discount_type: "Tipo descuento",
    discount_value: "Valor descuento",
    promotion_type: "Tipo promoción",
    per_customer_limit: "Usos por cliente",
    usage_count: "Usos realizados",
    usage_limit: "Límite total",
    max_discount: "Descuento máximo",
    min_subtotal: "Compra mínima",
    points_cost: "Puntos requeridos",
    points_balance: "Saldo puntos",
    tier: "Nivel",
    reward_type: "Tipo beneficio",
    reward_value: "Valor beneficio",
    contact_name: "Contacto",
    tax_id: "RUC",
    recipient_phone: "Celular destinatario",
    address_line: "Dirección",
    courier_user_id: "ID Motorizado",
    delivery_status: "Estado de envío",
    estimated_delivery_at: "Entrega estimada",
    picked_up_at: "Recogido",
    delivered_at: "Entregado",
    incident_notes: "Incidencias",
    courier_name: "Motorizado",
    elapsed_minutes: "Minutos transcurridos",
    customer_id: "ID Cliente",
    lifetime_earned: "Puntos acumulados",
    lifetime_redeemed: "Puntos canjeados",
    paid_orders: "Pedidos pagados",
    soles_per_point: "Soles por punto",
    minimum_eligible_amount: "Compra mínima elegible",
    points_expiry_days: "Días de vigencia",
    supplier_id: "ID Proveedor",
    supplier_email: "Correo proveedor",
    supplier_phone: "Teléfono proveedor",
    created_by_name: "Creado por",
    opened_by_name: "Abierto por",
    order_date: "Fecha de orden",
    expected_date: "Fecha esperada",
    received_at: "Fecha de recepción",
    payment_due_date: "Vencimiento de pago",
    invoice_reference: "Ref. Comprobante",
    item_count: "N.° Ítems",
    received_progress: "Progreso recepción",
    address: "Dirección",
    payment_terms_days: "Plazo pago (días)",
    purchase_orders_count: "Órdenes de compra",
    total_purchased: "Total comprado",
    branch_id: "ID Sucursal",
    user_id: "ID Usuario",
    emergency_contact_name: "Contacto emergencia",
    emergency_contact_phone: "Tel. emergencia",
    linked_user_name: "Usuario vinculado",
    linked_user_email: "Correo vinculado",
    backup_kind: "Tipo de respaldo",
    checksum_sha256: "Firma SHA-256",
    storage_targets: "Destino",
    verified_at: "Verificado el",
    restored_at: "Restaurado el",
    error_message: "Mensaje de error",
    assigned_to_user_id: "ID Asignado",
    closed_by_user_id: "ID Cerrado por",
    resolution_notes: "Notas de resolución",
    assigned_to_name: "Asignado a",
    last_message_at: "Último mensaje",
    sales_total: "Ventas totales",
    sales_today: "Ventas de hoy",
    monthly_sales: "Ventas del mes",
    net_sales: "Ventas netas",
    orders_total: "Total pedidos",
    orders_today: "Pedidos de hoy",
    pending_orders: "Pedidos pendientes",
    average_ticket: "Ticket promedio",
    active_tables: "Mesas activas",
    available_tables: "Mesas disponibles",
    occupied_tables: "Mesas ocupadas",
    reserved_tables: "Mesas reservadas",
    low_stock_count: "Alertas de stock",
    active_promotions: "Promociones activas",
    active_rewards: "Beneficios activos",
    open_tickets: "Tickets abiertos",
    total_backups: "Copias totales",
    valid_backups: "Copias válidas",
    costing_method: "Método de costeo",
    inventory_value: "Valor de inventario",
    amount: "Monto",
    net_total: "Total neto",
    cash_net: "Efectivo neto",
    digital_net: "Digital neto",
    payments_total: "Total cobros",
    refunds_total: "Total devoluciones",
    incomes: "Ingresos manuales",
    expenses: "Egresos de caja",
    opening_notes: "Notas de apertura",
    closing_notes: "Notas de cierre",
    open_orders: "Órdenes abiertas",
    pending_receipts: "Recepciones pendientes",
    month_spend: "Compras del mes",
    active_suppliers: "Proveedores activos",
    stock_value: "Valor en stock",
    items_count: "N.° de insumos",
    pending_quantity: "Cantidad pendiente",
    total_amount: "Importe total",
    tax_rate: "Tasa IGV (%)",
    tax_amount: "Impuestos (IGV)",
    shipping_cost: "Costo de envío",
    layered_value: "Valor en capas FIFO",
    layer_count: "Capas activas",
    previous_unit_cost: "Costo unit. anterior",
    new_unit_cost: "Nuevo costo unit.",
    quantity_received: "Cantidad recibida",
    reason: "Motivo",
    customers_total: "Total clientes",
    customers_with_points: "Clientes con puntos",
    points_earned: "Puntos acumulados",
    points_redeemed: "Puntos canjeados",
    points_spent: "Puntos utilizados",
    points_delta: "Variación de puntos",
    transaction_type: "Tipo de movimiento",
    redemption_code: "Código de canje",
    reward_name: "Beneficio",
    issued_at: "Fecha de emisión",
    used_at: "Fecha de uso",
    period: "Período",
    from: "Desde",
    to: "Hasta",
    operation_count: "Operaciones",
    gross_payments: "Cobros brutos",
    gross_refunds: "Devoluciones brutas",
    paid_order_total: "Total pedidos pagados",
    invoice_count: "Comprobantes emitidos",
    invoice_total: "Total facturado",
    units_sold: "Unidades vendidas",
    order_count: "N.° de pedidos",
    day: "Día",
    date: "Fecha",
    hour: "Hora",
    hour_slot: "Franja horaria",
    weekday_name: "Día de semana",
    share_pct: "Participación (%)",
    method: "Método de pago",
    payments: "Cobros",
    refunds: "Devoluciones",
    operations: "Operaciones",
    is_featured: "Destacado",
    is_popular: "Popular",
    is_new: "Nuevo",
    included_items: "Platos incluidos",
    emoji: "Ícono",
    reward_code: "Código beneficio",
    discount_amount: "Descuento (S/)",
    redeemed_count: "Canjes",
    stock_limit: "Límite stock",
    purchase_volume: "Volumen compras",
    product_count: "Platos",
    ingredient_count: "Insumos",
    reservations_count: "Reservas",
    birth_date: "Cumpleaños",
    city: "Ciudad",
    rating: "Calificación",
    last_login_at: "Último acceso",
    starts_at: "Inicio vigencia",
    ends_at: "Fin vigencia",
};

const SUMMARY_GROUP_LABELS: Record<string, string> = {
    summary: "Resumen general",
    totals: "Totales del período",
    kpis: "Indicadores clave",
    cash: "Estado de caja",
    session: "Sesión de caja activa",
    loyalty: "Programa de fidelización",
    retention: "Política de retención",
    backup_policy: "Política de respaldos",
    stats: "Indicadores de hoy",
    valuation: "Valorización de inventario",
    counts: "Conteos operativos",
    meta: "Información adicional",
};

class AdminSectionErrorBoundary extends React.Component<
    AdminSectionErrorBoundaryProps,
    AdminSectionErrorBoundaryState
> {
    constructor(props: AdminSectionErrorBoundaryProps) {
        super(props);
        this.state = { error: null };
    }

    static getDerivedStateFromError(
        error: Error,
    ): AdminSectionErrorBoundaryState {
        return { error };
    }

    componentDidUpdate(prevProps: AdminSectionErrorBoundaryProps): void {
        if (prevProps.section !== this.props.section && this.state.error) {
            this.setState({ error: null });
        }
    }

    render() {
        if (this.state.error) {
            return (
                <section className="glass-panel glass-panel-pad my-4">
                    <h3 className="text-base font-bold text-slate-900 mb-2">
                        Se produjo un inconveniente al mostrar esta vista
                    </h3>
                    <p className="text-xs text-slate-600 mb-4">
                        {String(
                            this.state.error?.message ||
                                "Error inesperado de interfaz.",
                        )}
                    </p>
                    <button
                        type="button"
                        className="glass-btn glass-btn-primary"
                        onClick={() => {
                            this.setState({ error: null });
                            router.reload();
                        }}
                    >
                        Recargar vista
                    </button>
                </section>
            );
        }

        return this.props.children;
    }
}

export default function Admin({
    section,
    title,
    data = {},
    navigation = [],
    catalog,
    ingredients = [],
}: AdminPageProps) {
    const { auth, flash } = usePage<AdminPageProps>().props;
    const [editor, setEditor] = useState(false);
    const [editing, setEditing] = useState<AdminRow | null>(null);
    const [viewing, setViewing] = useState<AdminRow | null>(null);
    const [moduleSubTab, setModuleSubTab] = useState<string>("primary");
    const [mobileSidebarOpen, setMobileSidebarOpen] = useState(false);
    const [sidebarHidden, setSidebarHidden] = useState<boolean>(() => {
        try {
            return (
                typeof window !== "undefined" &&
                window.localStorage.getItem("desego.admin.sidebarHidden") ===
                    "1"
            );
        } catch {
            return false;
        }
    });
    const [moduleQuery, setModuleQuery] = useState("");
    const [searchOpen, setSearchOpen] = useState(false);
    const [touchMode, setTouchMode] = useState<boolean>(() =>
        readTouchModePreference(auth?.user?.role_code),
    );
    const [salonStationPick, setSalonStationPick] = useState<
        "mozo" | "limpieza" | null
    >(null);
    const [touchClock, setTouchClock] = useState<string>(() =>
        new Intl.DateTimeFormat("es-PE", {
            timeZone: "America/Lima",
            hour: "2-digit",
            minute: "2-digit",
            hour12: false,
        }).format(new Date()),
    );
    const contentRef = useRef<HTMLDivElement>(null);
    const searchInputRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        const timer = window.setInterval(() => {
            setTouchClock(
                new Intl.DateTimeFormat("es-PE", {
                    timeZone: "America/Lima",
                    hour: "2-digit",
                    minute: "2-digit",
                    hour12: false,
                }).format(new Date()),
            );
        }, 30000);
        return () => window.clearInterval(timer);
    }, []);

    const toggleDesktopSidebar = () => {
        setSidebarHidden((prev) => {
            const next = !prev;
            try {
                window.localStorage.setItem(
                    "desego.admin.sidebarHidden",
                    next ? "1" : "0",
                );
            } catch {
                // Ignore storage quota/privacy restrictions
            }
            return next;
        });
    };

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (
                (event.ctrlKey || event.metaKey) &&
                event.key.toLowerCase() === "k"
            ) {
                event.preventDefault();
                searchInputRef.current?.focus();
                setSearchOpen(true);
                return;
            }
            if (
                (event.ctrlKey || event.metaKey) &&
                event.key.toLowerCase() === "b"
            ) {
                const target = event.target as HTMLElement | null;
                if (
                    target &&
                    ["INPUT", "TEXTAREA", "SELECT"].includes(target.tagName)
                ) {
                    return;
                }
                event.preventDefault();
                toggleDesktopSidebar();
            }
        };
        window.addEventListener("keydown", onKeyDown);
        return () => window.removeEventListener("keydown", onKeyDown);
    }, []);

    useEffect(() => {
        if (contentRef.current) {
            contentRef.current.scrollTop = 0;
        }
        setViewing(null);
        setEditor(false);
        setEditing(null);
        setModuleSubTab("primary");
    }, [section]);

    useEffect(() => {
        if (
            editor ||
            viewing ||
            ["salon", "chatbot", "configuracion"].includes(section)
        ) {
            return;
        }
        const timer = setInterval(
            () => router.reload({ only: ["data"] }),
            30000,
        );
        return () => clearInterval(timer);
    }, [section, editor, viewing]);

    const rows = useMemo(() => {
        const safeData = data && typeof data === "object" ? data : {};
        if (section === "reportes") {
            if (moduleSubTab === "products") {
                return Array.isArray(safeData.top_products)
                    ? safeData.top_products
                    : [];
            }
            if (moduleSubTab === "categories") {
                return Array.isArray(safeData.sales_by_category)
                    ? safeData.sales_by_category
                    : [];
            }
            if (moduleSubTab === "daily") {
                return Array.isArray(safeData.daily_sales)
                    ? safeData.daily_sales
                    : [];
            }
            if (moduleSubTab === "hours") {
                return Array.isArray(safeData.peak_hours)
                    ? safeData.peak_hours
                    : [];
            }
            return [];
        }
        const primaryKeys: Record<string, string> = {
            categorias: "categories",
            alergenos: "allergens",
            pedidos: "orders",
            carta: "products",
            clientes: "customers",
            reservas: "reservations",
            cocina: "orders",
            delivery: "orders",
            caja: "payments",
            conciliacion: "conciliaciones",
            integraciones: "integration_events",
            promociones: "promotions",
            equipo: "employees",
            usuarios: "users",
            auditoria: "events",
        };
        const preferredKey = primaryKeys[section];
        if (preferredKey && Array.isArray(safeData[preferredKey])) {
            return safeData[preferredKey];
        }
        const fallbackKey = Object.keys(safeData).find((k: any) =>
            Array.isArray(safeData[k]),
        );
        return fallbackKey && Array.isArray(safeData[fallbackKey])
            ? safeData[fallbackKey]
            : [];
    }, [data, section, moduleSubTab]);

    const count = (key: string): number =>
        Array.isArray(data?.[key]) ? (data[key] as unknown[]).length : 0;
    const subTabs: AdminSubTab[] = (
        {
            reservas: [
                {
                    key: "primary",
                    label: "Lista de reservas",
                    icon: ClipboardList,
                    count: count("reservations"),
                },
                {
                    key: "calendar",
                    label: "Calendario semanal",
                    icon: CalendarDays,
                },
                {
                    key: "tables",
                    label: "Mesas y políticas",
                    icon: PanelsTopLeft,
                    count: count("tables"),
                },
            ],
            delivery: [
                {
                    key: "primary",
                    label: "Entregas",
                    icon: Truck,
                    count: count("orders"),
                },
                {
                    key: "zones",
                    label: "Zonas y tarifas",
                    icon: MapPin,
                    count: count("delivery_zones"),
                },
            ],
            reportes: [
                { key: "primary", label: "Resumen", icon: BarChart3 },
                { key: "products", label: "Platos top", icon: UtensilsCrossed },
                { key: "categories", label: "Categorías", icon: PanelsTopLeft },
                { key: "daily", label: "Ventas diarias", icon: CalendarDays },
                { key: "hours", label: "Horas pico", icon: Clock3 },
            ],
        } as Record<string, AdminSubTab[]>
    )[section];

    const canCreate: Record<string, string> = {
        categorias: "catalogo.administrar",
        alergenos: "catalogo.administrar",
        pedidos: "pedido.crear",
        carta: "catalogo.administrar",
        clientes: "cliente.ver",
        reservas: "reserva.crear",
        promociones: "catalogo.administrar",
        equipo: "personal.administrar",
        usuarios: "roles.administrar",
    };
    const canEdit: Record<string, string | null> = {
        ...canCreate,
        pedidos: "pedido.crear",
        cocina: "preparacion.actualizar",
        delivery: "despacho.actualizar",
        usuarios: "roles.administrar",
        caja: null,
        conciliacion: null,
        integraciones: null,
    };

    const firstName = useMemo(() => {
        const full = auth?.user?.name || "Administrador";
        return full.trim().split(/\s+/)[0] || "Administrador";
    }, [auth?.user?.name]);

    const initials = useMemo(() => {
        const full = auth?.user?.name || "AD";
        return (
            full
                .trim()
                .split(/\s+/)
                .slice(0, 2)
                .map((p: any) => p[0]?.toUpperCase() || "")
                .join("") || "AD"
        );
    }, [auth?.user?.name]);

    const filteredModules = useMemo(() => {
        const q = moduleQuery.trim().toLowerCase();
        const visibleNavigation = navigation.filter(
            (item: any) => item.key !== "inventario",
        );
        if (!q) {
            return visibleNavigation.slice(0, 8);
        }
        return visibleNavigation.filter(
            (m: any) =>
                adminModuleTitle(m).toLowerCase().includes(q) ||
                m.key.toLowerCase().includes(q),
        );
    }, [moduleQuery, navigation]);

    const week = useMemo(() => buildWeek(data.daily_sales), [data.daily_sales]);
    const weekTotal = useMemo(
        () => week.reduce((sum: any, day: any) => sum + day.total, 0),
        [week],
    );
    const quickLinks = useMemo(
        () =>
            navigation
                .filter(
                    (item: any) =>
                        item.key !== "dashboard" && item.key !== "inventario",
                )
                .slice(0, 8),
        [navigation],
    );

    const currentSectionTitle =
        section === "herramientas"
            ? "Herramientas"
            : adminModuleTitle({ key: section, title });

    const touchStations = useMemo(
        () =>
            availableTouchStations(
                navigation,
                auth?.user?.role_code,
                auth?.user?.permissions || [],
            ),
        [navigation, auth?.user?.role_code, auth?.user?.permissions],
    );

    const resolvedStation = useMemo<TouchStation | null>(() => {
        const base = resolveTouchStation(
            section,
            auth?.user?.role_code,
            auth?.user?.permissions || [],
        );
        if (section === "salon" && salonStationPick) {
            return salonStationPick;
        }
        return base;
    }, [
        section,
        auth?.user?.role_code,
        auth?.user?.permissions,
        salonStationPick,
    ]);

    const showTouchShell =
        touchMode &&
        (resolvedStation !== null ||
            (section === "dashboard" && touchStations.length > 0));

    const handleSelectTouchStation = (meta: TouchStationMeta) => {
        if (meta.station === "mozo" || meta.station === "limpieza") {
            setSalonStationPick(meta.station);
        } else {
            setSalonStationPick(null);
        }
        if (section !== meta.sectionKey) {
            router.visit(`/admin/seccion/${meta.sectionKey}`);
        }
    };

    const toggleTouchMode = (enabled: boolean) => {
        saveTouchModePreference(enabled);
        setTouchMode(enabled);
        if (enabled && resolvedStation === null && section !== "dashboard") {
            if (touchStations.length === 1) {
                handleSelectTouchStation(touchStations[0]);
            } else if (touchStations.length > 1) {
                router.visit("/admin");
            }
        }
    };

    if (showTouchShell) {
        const activeMeta =
            resolvedStation !== null ? TOUCH_STATIONS[resolvedStation] : null;

        return (
            <div className="dg-touch-shell">
                <Head
                    title={`DESEGO · ${activeMeta ? activeMeta.label : "Modo Táctil"}`}
                />

                <header className="dg-touch-topbar">
                    <div className="dg-touch-brand">
                        <img
                            src="/assets/desego-logo.png"
                            alt="DESEGO Cevichería"
                        />
                        <span className="dg-touch-role-badge">
                            <span
                                className="dg-touch-role-dot"
                                aria-hidden="true"
                            />
                            <span>
                                {activeMeta
                                    ? activeMeta.label
                                    : adminText(
                                          auth?.user?.role_name,
                                          "role_name",
                                      )}
                            </span>
                        </span>
                    </div>

                    {touchStations.length > 1 && (
                        <nav
                            className="dg-touch-station-tabs"
                            aria-label="Estaciones táctiles"
                        >
                            {touchStations.map((st) => {
                                const isCurrent =
                                    resolvedStation === st.station;
                                const StationIcon =
                                    st.station === "mozo"
                                        ? UtensilsCrossed
                                        : st.station === "limpieza"
                                          ? Sparkles
                                          : st.station === "cocina"
                                            ? Flame
                                            : st.station === "caja"
                                              ? CircleDollarSign
                                              : st.station === "delivery"
                                                ? Truck
                                                : CalendarDays;
                                return (
                                    <button
                                        key={st.station}
                                        type="button"
                                        className={`dg-touch-station-pill ${isCurrent ? "is-active" : ""}`}
                                        onClick={() =>
                                            handleSelectTouchStation(st)
                                        }
                                    >
                                        <StationIcon
                                            size={15}
                                            strokeWidth={1.8}
                                            aria-hidden="true"
                                        />
                                        <span>{st.label}</span>
                                    </button>
                                );
                            })}
                        </nav>
                    )}

                    <div className="dg-touch-top-actions">
                        <span className="dg-touch-clock">{touchClock}</span>
                        <button
                            type="button"
                            className="dg-touch-btn-ghost"
                            onClick={() => router.reload({ only: ["data"] })}
                            aria-label="Actualizar datos"
                        >
                            <RefreshCw size={16} aria-hidden="true" />
                            <span>Actualizar</span>
                        </button>
                        <button
                            type="button"
                            className="dg-touch-btn-ghost"
                            onClick={() => toggleTouchMode(false)}
                        >
                            <LayoutGrid size={16} aria-hidden="true" />
                            <span>Panel completo</span>
                        </button>
                        <button
                            type="button"
                            className="dg-touch-btn-ghost dg-touch-btn-danger"
                            onClick={() => router.post("/salir")}
                            aria-label="Cerrar sesión"
                        >
                            <LogOut size={16} aria-hidden="true" />
                            <span>Salir</span>
                        </button>
                    </div>
                </header>

                <main className="dg-touch-main">
                    {flash?.success && (
                        <output className="dg-touch-feedback is-ok">
                            <span>{flash.success}</span>
                        </output>
                    )}

                    <Suspense
                        fallback={
                            <output className="dg-touch-empty">
                                <strong>Cargando panel táctil...</strong>
                            </output>
                        }
                    >
                        {resolvedStation === "cocina" ? (
                            <TouchKitchenBoard
                                orders={
                                    Array.isArray(data?.orders)
                                        ? data.orders
                                        : []
                                }
                                stations={
                                    Array.isArray(data?.estaciones)
                                        ? data.estaciones
                                        : []
                                }
                            />
                        ) : resolvedStation === "mozo" ? (
                            <TouchWaiterBoard
                                catalogProducts={
                                    (Array.isArray(catalog?.products)
                                        ? catalog.products
                                        : []) as never
                                }
                                canClean={Boolean(
                                    auth?.user?.permissions?.includes(
                                        "mesa.limpiar",
                                    ),
                                )}
                                canOrder={Boolean(
                                    auth?.user?.permissions?.includes(
                                        "comanda.crear",
                                    ) ||
                                    auth?.user?.permissions?.includes(
                                        "pedido.crear",
                                    ),
                                )}
                            />
                        ) : resolvedStation === "limpieza" ? (
                            <TouchCleaningBoard />
                        ) : resolvedStation === "caja" ? (
                            <TouchCashierBoard
                                openAccounts={
                                    Array.isArray(data?.open_accounts)
                                        ? data.open_accounts
                                        : []
                                }
                                payments={
                                    Array.isArray(data?.payments)
                                        ? data.payments
                                        : []
                                }
                                summary={data?.summary}
                            />
                        ) : resolvedStation === "delivery" ? (
                            <TouchDeliveryBoard
                                orders={
                                    Array.isArray(data?.orders)
                                        ? data.orders
                                        : []
                                }
                                couriers={
                                    Array.isArray(data?.couriers)
                                        ? data.couriers
                                        : []
                                }
                            />
                        ) : resolvedStation === "recepcion" ? (
                            <TouchHostBoard
                                reservations={
                                    Array.isArray(data?.reservations)
                                        ? data.reservations
                                        : []
                                }
                                tables={
                                    (Array.isArray(data?.tables)
                                        ? data.tables
                                        : []) as never
                                }
                                canCreate={Boolean(
                                    auth?.user?.permissions?.includes(
                                        "reserva.crear",
                                    ),
                                )}
                                onCreateNew={() => {
                                    setEditing(null);
                                    setEditor(true);
                                }}
                            />
                        ) : (
                            <TouchStationHub
                                stations={touchStations}
                                onSelect={handleSelectTouchStation}
                            />
                        )}
                    </Suspense>
                </main>

                {editor && (
                    <Suspense
                        fallback={
                            <output className="dg-touch-empty">
                                <strong>Cargando formulario...</strong>
                            </output>
                        }
                    >
                        <AdminEditor
                            key={`touch-${section}-${editing?.id ?? "new"}`}
                            section={section}
                            data={data}
                            catalog={catalog}
                            ingredients={ingredients}
                            editing={editing}
                            close={() => {
                                setEditor(false);
                                setEditing(null);
                            }}
                        />
                    </Suspense>
                )}
            </div>
        );
    }

    return (
        <div id="app" className="app-shell dg-glass-admin">
            <Head title={`DESEGO · ${currentSectionTitle}`} />

            <div
                id="dashboardScreen"
                className={`dashboard-screen ${
                    mobileSidebarOpen ? "is-sidebar-mobile-open" : ""
                } ${sidebarHidden ? "is-sidebar-hidden" : ""}`}
            >
                <button
                    type="button"
                    aria-label="Cerrar menú de administración"
                    className="sidebar-mobile-backdrop"
                    onClick={() => setMobileSidebarOpen(false)}
                ></button>

                {/* SIDEBAR */}
                <AdminNavigation
                    navigation={navigation.filter(
                        (item: any) => item.key !== "inventario",
                    )}
                    section={section}
                    user={auth?.user}
                    open={mobileSidebarOpen}
                    onClose={() => setMobileSidebarOpen(false)}
                    desktopHidden={sidebarHidden}
                />

                {/* WORKSPACE PRINCIPAL */}
                <div className="enterprise-workspace">
                    {/* TOPBAR */}
                    <header className="smart-topbar">
                        <div className="smart-topbar-left">
                            <button
                                id="admin-navigation-toggle"
                                type="button"
                                className="mobile-sidebar-btn"
                                onClick={() => setMobileSidebarOpen(true)}
                                aria-label="Abrir navegación"
                                aria-expanded={mobileSidebarOpen}
                                aria-controls="admin-navigation"
                            >
                                <Menu size={18} aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                className="desktop-sidebar-toggle"
                                onClick={toggleDesktopSidebar}
                                aria-label={
                                    sidebarHidden
                                        ? "Mostrar menú lateral"
                                        : "Ocultar menú lateral"
                                }
                                title={
                                    sidebarHidden
                                        ? "Mostrar menú lateral (Ctrl+B)"
                                        : "Ocultar menú lateral (Ctrl+B)"
                                }
                                aria-expanded={!sidebarHidden}
                                aria-controls="admin-navigation"
                            >
                                {sidebarHidden ? (
                                    <PanelLeftOpen
                                        size={18}
                                        strokeWidth={1.8}
                                        aria-hidden="true"
                                    />
                                ) : (
                                    <PanelLeftClose
                                        size={18}
                                        strokeWidth={1.8}
                                        aria-hidden="true"
                                    />
                                )}
                            </button>
                            <div>
                                <div className="smart-greeting-row">
                                    <h1 className="smart-greeting-title">
                                        Hola, {firstName}
                                    </h1>
                                    <span className="glass-live-pill">
                                        <i aria-hidden="true" />
                                        En línea
                                    </span>
                                </div>
                                <p className="smart-greeting-meta">
                                    DESEGO Cevichería ·{" "}
                                    <strong>{currentSectionTitle}</strong>
                                </p>
                            </div>
                        </div>

                        <div className="smart-topbar-right">
                            <div className="smart-search-wrapper">
                                <span
                                    className="smart-search-icon"
                                    aria-hidden="true"
                                >
                                    <Search size={14} />
                                </span>
                                <input
                                    ref={searchInputRef}
                                    type="search"
                                    className="smart-search-input"
                                    placeholder="Buscar módulo..."
                                    value={moduleQuery}
                                    onFocus={() => setSearchOpen(true)}
                                    onBlur={() =>
                                        setTimeout(
                                            () => setSearchOpen(false),
                                            180,
                                        )
                                    }
                                    onChange={(e: any) => {
                                        setModuleQuery(e.target.value);
                                        setSearchOpen(true);
                                    }}
                                />
                                <kbd className="saas-kbd">Ctrl K</kbd>
                                {searchOpen && (
                                    <div className="smart-search-dropdown">
                                        {filteredModules.length ? (
                                            filteredModules.map((mod: any) => (
                                                <button
                                                    key={mod.key}
                                                    type="button"
                                                    className="smart-search-option"
                                                    onMouseDown={() => {
                                                        setSearchOpen(false);
                                                        setModuleQuery("");
                                                        router.visit(
                                                            mod.key ===
                                                                "dashboard"
                                                                ? "/admin"
                                                                : `/admin/seccion/${mod.key}`,
                                                        );
                                                    }}
                                                >
                                                    <span>
                                                        {adminModuleTitle(mod)}
                                                    </span>
                                                    <small className="inline-flex items-center gap-1">
                                                        Ir{" "}
                                                        <ArrowUpRight
                                                            size={12}
                                                            strokeWidth={1.8}
                                                        />
                                                    </small>
                                                </button>
                                            ))
                                        ) : (
                                            <div className="glass-search-empty">
                                                Sin coincidencias
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>

                            {touchStations.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => toggleTouchMode(true)}
                                    className="smart-store-pill saas-touch-cta inline-flex items-center gap-1.5"
                                    title="Activar panel táctil simplificado para tablet"
                                >
                                    <Smartphone size={14} aria-hidden="true" />
                                    <span>Modo táctil</span>
                                </button>
                            )}

                            <Link
                                href="/"
                                className="smart-store-pill inline-flex items-center gap-1"
                                title="Abrir Tienda Web"
                            >
                                <span>Tienda</span>
                                <ArrowUpRight size={13} strokeWidth={1.8} />
                            </Link>

                            {navigation.some(
                                (item) => item.key === "reservas",
                            ) && (
                                <Link
                                    href="/admin/seccion/reservas"
                                    className="smart-icon-btn flex items-center justify-center"
                                    title="Reservas y salón"
                                >
                                    <CalendarDays
                                        size={16}
                                        aria-hidden="true"
                                    />
                                </Link>
                            )}

                            {navigation.some(
                                (item) => item.key === "chatbot",
                            ) && (
                                <Link
                                    href="/admin/seccion/chatbot"
                                    className="smart-icon-btn flex items-center justify-center"
                                    title="Atención y chatbot"
                                >
                                    <Bell size={16} aria-hidden="true" />
                                </Link>
                            )}

                            <div
                                className="smart-avatar-circle"
                                title={`${auth?.user?.name || "Administrador"} · ${adminText(auth?.user?.role_name, "role_name")}`}
                            >
                                {initials}
                            </div>
                        </div>
                    </header>

                    {/* CONTENIDO PRINCIPAL */}
                    <main className="screen-content" ref={contentRef}>
                        <AdminSectionErrorBoundary section={section}>
                            {flash?.success && (
                                <output className="glass-flash block">
                                    <span className="admin-inline-icon-text">
                                        <Check size={14} aria-hidden="true" />
                                        {flash.success}
                                    </span>
                                </output>
                            )}

                            {section === "dashboard" ? (
                                <>
                                    <div className="glass-page-heading">
                                        <div>
                                            <span className="glass-eyebrow">
                                                PANEL DE CONTROL
                                            </span>
                                            <h2>Vista general</h2>
                                            <p>
                                                Estado operativo en vivo de
                                                ventas, pedidos y salón del
                                                restaurante.
                                            </p>
                                        </div>
                                        <button
                                            type="button"
                                            className="glass-refresh glass-btn-primary"
                                            onClick={() =>
                                                router.reload({
                                                    only: ["data"],
                                                })
                                            }
                                        >
                                            <RefreshCw
                                                size={15}
                                                aria-hidden="true"
                                            />
                                            <span>Actualizar</span>
                                        </button>
                                    </div>

                                    {/* INDICADORES CLAVE */}
                                    <div className="glass-metrics">
                                        <article className="glass-panel glass-metric glass-metric-featured">
                                            <div className="glass-metric-top">
                                                <span className="glass-metric-icon">
                                                    <CircleDollarSign
                                                        size={20}
                                                        strokeWidth={1.7}
                                                    />
                                                </span>
                                                <span className="glass-metric-detail">
                                                    Cobrado hoy
                                                </span>
                                            </div>
                                            <h2>Ventas de hoy</h2>
                                            <strong className="glass-metric-value">
                                                {money(data.sales || 0)}
                                            </strong>
                                        </article>

                                        <article className="glass-panel glass-metric">
                                            <div className="glass-metric-top">
                                                <span className="glass-metric-icon">
                                                    <ClipboardList
                                                        size={20}
                                                        strokeWidth={1.7}
                                                    />
                                                </span>
                                                <span className="glass-metric-detail">
                                                    Hoy
                                                </span>
                                            </div>
                                            <h2>Pedidos hoy</h2>
                                            <strong className="glass-metric-value">
                                                {data.orders_today ?? 0}
                                            </strong>
                                        </article>

                                        <article className="glass-panel glass-metric">
                                            <div className="glass-metric-top">
                                                <span className="glass-metric-icon">
                                                    <Clock3
                                                        size={20}
                                                        strokeWidth={1.7}
                                                    />
                                                </span>
                                                <span className="glass-metric-detail">
                                                    En curso
                                                </span>
                                            </div>
                                            <h2>Pedidos activos</h2>
                                            <strong className="glass-metric-value">
                                                {data.pending ?? 0}
                                            </strong>
                                        </article>

                                        <article className="glass-panel glass-metric">
                                            <div className="glass-metric-top">
                                                <span className="glass-metric-icon">
                                                    <CircleDollarSign
                                                        size={20}
                                                        strokeWidth={1.7}
                                                    />
                                                </span>
                                                <span className="glass-metric-detail">
                                                    Este mes
                                                </span>
                                            </div>
                                            <h2>Ventas este mes</h2>
                                            <strong className="glass-metric-value">
                                                {money(data.monthly_sales || 0)}
                                            </strong>
                                        </article>

                                        <article className="glass-panel glass-metric">
                                            <div className="glass-metric-top">
                                                <span className="glass-metric-icon">
                                                    <CalendarDays
                                                        size={20}
                                                        strokeWidth={1.7}
                                                    />
                                                </span>
                                                <span className="glass-metric-detail">
                                                    Vigentes
                                                </span>
                                            </div>
                                            <h2>Reservas activas</h2>
                                            <strong className="glass-metric-value">
                                                {data.pending_reservations ?? 0}
                                            </strong>
                                        </article>

                                        <article className="glass-panel glass-metric">
                                            <div className="glass-metric-top">
                                                <span className="glass-metric-icon">
                                                    <UsersRound
                                                        size={20}
                                                        strokeWidth={1.7}
                                                    />
                                                </span>
                                                <span className="glass-metric-detail">
                                                    En CRM
                                                </span>
                                            </div>
                                            <h2>Clientes registrados</h2>
                                            <strong className="glass-metric-value">
                                                {typeof data.customers ===
                                                "number"
                                                    ? data.customers
                                                    : 0}
                                            </strong>
                                        </article>
                                    </div>

                                    {/* PRODUCTOS MÁS VENDIDOS Y MODALIDAD */}
                                    {(data.top_products?.length > 0 ||
                                        data.orders_by_modality?.length >
                                            0) && (
                                        <div className="glass-grid-secondary mb-5">
                                            <section
                                                className="glass-panel glass-panel-pad"
                                                aria-label="Platos más vendidos"
                                            >
                                                <div className="glass-panel-head">
                                                    <div>
                                                        <h3 className="glass-section-title">
                                                            <Flame
                                                                size={18}
                                                                aria-hidden="true"
                                                            />
                                                            <span>
                                                                Platos más
                                                                vendidos
                                                            </span>
                                                        </h3>
                                                        <p className="glass-panel-sub">
                                                            Ranking histórico de
                                                            unidades e ingresos
                                                        </p>
                                                    </div>
                                                    <Link
                                                        href="/admin/seccion/carta"
                                                        className="glass-link inline-flex items-center gap-1"
                                                    >
                                                        <span>Ver carta</span>
                                                        <ArrowUpRight
                                                            size={13}
                                                            strokeWidth={1.8}
                                                        />
                                                    </Link>
                                                </div>
                                                {data.top_products?.length ? (
                                                    <ul className="glass-stock-list">
                                                        {data.top_products.map(
                                                            (
                                                                tp: any,
                                                                idx: number,
                                                            ) => (
                                                                <li
                                                                    key={
                                                                        tp.product_id ||
                                                                        idx
                                                                    }
                                                                >
                                                                    <div>
                                                                        <strong>
                                                                            #
                                                                            {idx +
                                                                                1}{" "}
                                                                            ·{" "}
                                                                            {
                                                                                tp.product_name
                                                                            }
                                                                        </strong>
                                                                        <small>
                                                                            {
                                                                                tp.units_sold
                                                                            }{" "}
                                                                            porciones
                                                                            vendidas
                                                                        </small>
                                                                    </div>
                                                                    <span className="glass-stock-qty">
                                                                        {money(
                                                                            tp.revenue ||
                                                                                0,
                                                                        )}
                                                                    </span>
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                ) : (
                                                    <p className="glass-empty">
                                                        Aún no se registran
                                                        ventas de platos.
                                                    </p>
                                                )}
                                            </section>

                                            <section
                                                className="glass-panel glass-panel-pad"
                                                aria-label="Pedidos por modalidad"
                                            >
                                                <div className="glass-panel-head">
                                                    <div>
                                                        <h3 className="glass-section-title">
                                                            <Award
                                                                size={18}
                                                                aria-hidden="true"
                                                            />
                                                            <span>
                                                                Pedidos por
                                                                modalidad
                                                            </span>
                                                        </h3>
                                                        <p className="glass-panel-sub">
                                                            Delivery, recojo en
                                                            local y salón
                                                        </p>
                                                    </div>
                                                </div>
                                                {data.orders_by_modality
                                                    ?.length ? (
                                                    <ul className="glass-stock-list">
                                                        {data.orders_by_modality.map(
                                                            (
                                                                m: any,
                                                                idx: number,
                                                            ) => (
                                                                <li
                                                                    key={
                                                                        m.order_type ||
                                                                        idx
                                                                    }
                                                                >
                                                                    <div>
                                                                        <strong>
                                                                            {
                                                                                m.order_type
                                                                            }
                                                                        </strong>
                                                                        <small>
                                                                            {
                                                                                m.total_orders
                                                                            }{" "}
                                                                            pedidos
                                                                            registrados
                                                                        </small>
                                                                    </div>
                                                                    <span className="glass-stock-qty">
                                                                        {money(
                                                                            m.revenue ||
                                                                                0,
                                                                        )}
                                                                    </span>
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                ) : (
                                                    <p className="glass-empty">
                                                        Sin pedidos acumulados
                                                        por modalidad.
                                                    </p>
                                                )}
                                            </section>
                                        </div>
                                    )}

                                    {/* GRÁFICAS */}
                                    <div className="glass-grid-main">
                                        <section
                                            className="glass-panel glass-panel-pad"
                                            aria-label="Ingresos de los últimos 7 días"
                                        >
                                            <div className="glass-panel-head">
                                                <div>
                                                    <h3 className="glass-section-title">
                                                        <BarChart3
                                                            size={18}
                                                            aria-hidden="true"
                                                        />
                                                        <span>
                                                            Ingresos de los
                                                            últimos 7 días
                                                        </span>
                                                    </h3>
                                                    <p className="glass-panel-sub">
                                                        Evolución diaria de
                                                        pedidos pagados
                                                    </p>
                                                    <strong className="glass-chart-total">
                                                        {money(weekTotal)}
                                                    </strong>
                                                </div>
                                                {navigation.some(
                                                    (n: any) =>
                                                        n.key === "reportes",
                                                ) && (
                                                    <Link
                                                        href="/admin/seccion/reportes"
                                                        className="glass-link inline-flex items-center gap-1"
                                                    >
                                                        <span>
                                                            Ver reportes
                                                        </span>
                                                        <ArrowUpRight
                                                            size={13}
                                                            strokeWidth={1.8}
                                                        />
                                                    </Link>
                                                )}
                                            </div>
                                            <SalesChart days={week} />
                                        </section>

                                        <section
                                            className="glass-panel glass-panel-pad"
                                            aria-label="Estado de los últimos pedidos"
                                        >
                                            <div className="glass-panel-head">
                                                <div>
                                                    <h3 className="glass-section-title">
                                                        <ClipboardList
                                                            size={18}
                                                            aria-hidden="true"
                                                        />
                                                        <span>
                                                            Estado de pedidos
                                                        </span>
                                                    </h3>
                                                    <p className="glass-panel-sub">
                                                        Distribución de los
                                                        últimos pedidos
                                                    </p>
                                                </div>
                                            </div>
                                            <StatusDonut
                                                orders={
                                                    data.recent_orders || []
                                                }
                                            />
                                        </section>
                                    </div>

                                    {/* QUICK ACCESS */}
                                    <div className="mb-5">
                                        <section
                                            className="glass-panel glass-panel-pad"
                                            aria-label="Accesos rápidos"
                                        >
                                            <div className="glass-panel-head">
                                                <div>
                                                    <h3 className="glass-section-title">
                                                        <ArrowUpRight
                                                            size={18}
                                                            aria-hidden="true"
                                                        />
                                                        <span>
                                                            Accesos rápidos
                                                        </span>
                                                    </h3>
                                                    <p className="glass-panel-sub">
                                                        Salta directamente a los
                                                        módulos de tu rol
                                                    </p>
                                                </div>
                                                <Link
                                                    href="/admin/herramientas"
                                                    className="glass-link inline-flex items-center gap-1"
                                                >
                                                    <span>
                                                        Todas las herramientas
                                                    </span>
                                                    <ArrowUpRight
                                                        size={13}
                                                        strokeWidth={1.8}
                                                    />
                                                </Link>
                                            </div>
                                            <div className="glass-quick-grid">
                                                {quickLinks.map((item: any) => (
                                                    <Link
                                                        key={item.key}
                                                        href={`/admin/seccion/${item.key}`}
                                                        className="glass-quick-link"
                                                    >
                                                        <span>
                                                            {adminModuleTitle(
                                                                item,
                                                            )}
                                                        </span>
                                                        <ArrowUpRight
                                                            size={15}
                                                            aria-hidden="true"
                                                        />
                                                    </Link>
                                                ))}
                                            </div>
                                        </section>
                                    </div>

                                    {Array.isArray(
                                        (data as any)?.upcoming_reservations,
                                    ) &&
                                        (data as any).upcoming_reservations
                                            .length > 0 && (
                                            <section
                                                className="glass-panel glass-panel-pad mb-5"
                                                aria-label="Próximas reservas confirmadas"
                                            >
                                                <div className="glass-panel-head">
                                                    <div>
                                                        <h3 className="glass-section-title">
                                                            <CalendarDays
                                                                size={18}
                                                                aria-hidden="true"
                                                            />
                                                            <span>
                                                                Próximas
                                                                reservas del día
                                                            </span>
                                                        </h3>
                                                        <p className="glass-panel-sub">
                                                            Reservas activas y
                                                            confirmadas próximas
                                                            a llegar
                                                        </p>
                                                    </div>
                                                    {navigation.some(
                                                        (n: any) =>
                                                            n.key ===
                                                            "reservas",
                                                    ) && (
                                                        <Link
                                                            href="/admin/seccion/reservas"
                                                            className="glass-link inline-flex items-center gap-1"
                                                        >
                                                            <span>
                                                                Gestionar
                                                                reservas
                                                            </span>
                                                            <ArrowUpRight
                                                                size={13}
                                                                strokeWidth={
                                                                    1.8
                                                                }
                                                            />
                                                        </Link>
                                                    )}
                                                </div>
                                                <div className="admin-upcoming-grid">
                                                    {(
                                                        data as any
                                                    ).upcoming_reservations.map(
                                                        (res: any) => (
                                                            <Link
                                                                key={res.id}
                                                                href="/admin/seccion/reservas"
                                                                className="admin-upcoming-card"
                                                            >
                                                                <div>
                                                                    <strong>
                                                                        {
                                                                            res.customer_name
                                                                        }
                                                                    </strong>
                                                                    <span>
                                                                        {
                                                                            res.reservation_code
                                                                        }{" "}
                                                                        ·{" "}
                                                                        {
                                                                            res.guest_count
                                                                        }{" "}
                                                                        pers.
                                                                    </span>
                                                                    <small>
                                                                        {display(
                                                                            res.reservation_at,
                                                                            "reservation_at",
                                                                            "reservas",
                                                                        )}
                                                                    </small>
                                                                </div>
                                                                <AdminStatusBadge
                                                                    value={
                                                                        res.status
                                                                    }
                                                                    field="status"
                                                                    section="reservas"
                                                                />
                                                            </Link>
                                                        ),
                                                    )}
                                                </div>
                                            </section>
                                        )}

                                    <AdminRecordTable
                                        key="dashboard"
                                        columnLabels={COLUMN_LABELS}
                                        rows={data.recent_orders || []}
                                        section="dashboard"
                                        onView={(row) => setViewing(row)}
                                        onEdit={
                                            auth?.user?.permissions?.includes(
                                                "pedido.crear",
                                            )
                                                ? (row) => {
                                                      setEditing(row);
                                                      setEditor(true);
                                                  }
                                                : undefined
                                        }
                                    />
                                </>
                            ) : section === "roles" ? (
                                <Suspense
                                    fallback={
                                        <output className="glass-panel p-5 block">
                                            Cargando módulo...
                                        </output>
                                    }
                                >
                                    <AdminRoles data={data as never} />
                                </Suspense>
                            ) : section === "chatbot" ? (
                                <Suspense
                                    fallback={
                                        <output className="glass-panel p-5 block">
                                            Cargando módulo...
                                        </output>
                                    }
                                >
                                    <AdminChatHistory data={data as never} />
                                </Suspense>
                            ) : section === "configuracion" ? (
                                <Suspense
                                    fallback={
                                        <output className="glass-panel p-5 block">
                                            Cargando módulo...
                                        </output>
                                    }
                                >
                                    <AdminSettingsPanel data={data as never} />
                                </Suspense>
                            ) : section === "salon" ? (
                                <Suspense
                                    fallback={
                                        <output className="glass-panel p-5 block">
                                            Cargando salón...
                                        </output>
                                    }
                                >
                                    <DiningFloor />
                                </Suspense>
                            ) : section === "herramientas" ? (
                                <AdminTools
                                    navigation={navigation.filter(
                                        (item: any) =>
                                            item.key !== "inventario",
                                    )}
                                />
                            ) : (
                                <>
                                    <div className="glass-module-heading flex flex-wrap items-center justify-between gap-4 mb-5">
                                        <div>
                                            <span className="glass-eyebrow">
                                                MÓDULO OPERATIVO
                                            </span>
                                            <h2>{currentSectionTitle}</h2>
                                        </div>
                                        <div className="flex items-center gap-2.5">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    router.reload({
                                                        only: ["data"],
                                                    })
                                                }
                                            >
                                                <RefreshCw
                                                    size={14}
                                                    aria-hidden="true"
                                                />
                                                <span>Actualizar</span>
                                            </button>
                                            {canCreate[section] &&
                                                auth?.user?.permissions?.includes(
                                                    canCreate[section],
                                                ) && (
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            setEditing(null);
                                                            setEditor(true);
                                                        }}
                                                    >
                                                        <Plus
                                                            size={14}
                                                            aria-hidden="true"
                                                        />
                                                        <span>
                                                            {section === "caja"
                                                                ? data.session
                                                                    ? "Cerrar caja"
                                                                    : "Abrir caja"
                                                                : "Nuevo registro"}
                                                        </span>
                                                    </button>
                                                )}
                                        </div>
                                    </div>

                                    {subTabs && (
                                        <AdminSubTabs
                                            tabs={subTabs}
                                            active={moduleSubTab}
                                            onChange={setModuleSubTab}
                                        />
                                    )}

                                    {section === "reportes" && (
                                        <Suspense
                                            fallback={
                                                <output className="glass-panel mb-5 p-5 block">
                                                    Cargando analítica
                                                    ejecutiva...
                                                </output>
                                            }
                                        >
                                            <AdminReportsDashboard
                                                data={data}
                                                activeSubTab={moduleSubTab}
                                                onChangeSubTab={setModuleSubTab}
                                            />
                                        </Suspense>
                                    )}

                                    {section !== "reportes" &&
                                        section !== "pedidos" &&
                                        moduleSubTab === "primary" &&
                                        (() => {
                                            const summaryEntries =
                                                Object.entries(data)
                                                    .filter(
                                                        ([key, value]) =>
                                                            typeof value ===
                                                                "object" &&
                                                            value !== null &&
                                                            !Array.isArray(
                                                                value,
                                                            ) &&
                                                            ![
                                                                "permissions",
                                                                "settings",
                                                                "reservation_settings",
                                                                "filters",
                                                                "commercial",
                                                                "branch",
                                                            ].includes(key),
                                                    )
                                                    .flatMap(
                                                        ([groupKey, value]) => {
                                                            const groupLabel =
                                                                SUMMARY_GROUP_LABELS[
                                                                    groupKey
                                                                ] ||
                                                                COLUMN_LABELS[
                                                                    groupKey
                                                                ] ||
                                                                adminText(
                                                                    groupKey,
                                                                    groupKey,
                                                                    section,
                                                                );
                                                            return Object.entries(
                                                                value as Record<
                                                                    string,
                                                                    unknown
                                                                >,
                                                            )
                                                                .filter(
                                                                    ([
                                                                        field,
                                                                        v,
                                                                    ]) =>
                                                                        typeof v !==
                                                                            "object" &&
                                                                        v !==
                                                                            null &&
                                                                        v !==
                                                                            "" &&
                                                                        ![
                                                                            "id",
                                                                            "opened_by",
                                                                            "closed_by",
                                                                            "user_id",
                                                                            "branch_id",
                                                                            "customer_id",
                                                                            "supplier_id",
                                                                        ].includes(
                                                                            field,
                                                                        ),
                                                                )
                                                                .map(
                                                                    ([
                                                                        field,
                                                                        v,
                                                                    ]) => ({
                                                                        id: `${groupKey}-${field}`,
                                                                        groupLabel,
                                                                        field,
                                                                        label:
                                                                            COLUMN_LABELS[
                                                                                field
                                                                            ] ||
                                                                            adminText(
                                                                                field,
                                                                                field,
                                                                                section,
                                                                            ),
                                                                        formatted:
                                                                            display(
                                                                                v,
                                                                                field,
                                                                                section,
                                                                            ),
                                                                    }),
                                                                );
                                                        },
                                                    );

                                            if (!summaryEntries.length) {
                                                return null;
                                            }

                                            return (
                                                <section
                                                    className="glass-module-kpis-grid mb-5"
                                                    aria-label="Indicadores del módulo"
                                                >
                                                    {summaryEntries.map(
                                                        (item) => (
                                                            <article
                                                                key={item.id}
                                                                className="glass-panel glass-kpi-stat-card"
                                                            >
                                                                <span className="glass-kpi-stat-eyebrow">
                                                                    {
                                                                        item.groupLabel
                                                                    }
                                                                </span>
                                                                <span className="glass-kpi-stat-label">
                                                                    {item.label}
                                                                </span>
                                                                <strong className="glass-kpi-stat-value">
                                                                    {
                                                                        item.formatted
                                                                    }
                                                                </strong>
                                                            </article>
                                                        ),
                                                    )}
                                                </section>
                                            );
                                        })()}

                                    {section === "reservas" &&
                                        moduleSubTab === "calendar" && (
                                            <Suspense
                                                fallback={
                                                    <output className="glass-panel p-5">
                                                        Cargando calendario...
                                                    </output>
                                                }
                                            >
                                                <AdminReservationCalendar
                                                    onSelectReservation={(
                                                        ev,
                                                    ) => {
                                                        const full = (
                                                            data.reservations ||
                                                            []
                                                        ).find(
                                                            (r: any) =>
                                                                Number(r.id) ===
                                                                Number(ev.id),
                                                        );
                                                        setViewing(full || ev);
                                                    }}
                                                />
                                            </Suspense>
                                        )}

                                    {section === "reservas" &&
                                        moduleSubTab === "tables" && (
                                            <Suspense
                                                fallback={
                                                    <output className="glass-panel p-5">
                                                        Cargando mapa de
                                                        mesas...
                                                    </output>
                                                }
                                            >
                                                <AdminReservationTables
                                                    tables={
                                                        (data.tables ||
                                                            []) as never
                                                    }
                                                    canManage={
                                                        auth?.user?.permissions?.includes(
                                                            "configuracion.administrar",
                                                        ) ||
                                                        auth?.user
                                                            ?.role_code ===
                                                            "admin"
                                                    }
                                                />
                                            </Suspense>
                                        )}

                                    {section === "delivery" &&
                                        moduleSubTab === "zones" && (
                                            <Suspense
                                                fallback={
                                                    <output className="glass-panel mb-5 p-5">
                                                        Cargando zonas de
                                                        reparto...
                                                    </output>
                                                }
                                            >
                                                <AdminDeliveryZones
                                                    zones={
                                                        data.delivery_zones ||
                                                        []
                                                    }
                                                    canManage={
                                                        auth?.user?.permissions?.includes(
                                                            "despacho.actualizar",
                                                        ) ||
                                                        auth?.user
                                                            ?.role_code ===
                                                            "admin"
                                                    }
                                                />
                                            </Suspense>
                                        )}

                                    {section === "pedidos" &&
                                        moduleSubTab === "primary" && (
                                            <AdminOrdersWorkspace
                                                orders={
                                                    Array.isArray(data.orders)
                                                        ? data.orders
                                                        : []
                                                }
                                                canManage={Boolean(
                                                    auth?.user?.permissions?.includes(
                                                        "pedido.crear",
                                                    ),
                                                )}
                                                onOpen={setViewing}
                                                onManage={(order) => {
                                                    setEditing(order);
                                                    setEditor(true);
                                                }}
                                            />
                                        )}

                                    {!(
                                        (section === "pedidos" &&
                                            moduleSubTab === "primary") ||
                                        (section === "reservas" &&
                                            moduleSubTab !== "primary") ||
                                        (section === "delivery" &&
                                            moduleSubTab === "zones") ||
                                        (section === "reportes" &&
                                            moduleSubTab === "primary")
                                    ) && (
                                        <AdminRecordTable
                                            key={`${section}-${moduleSubTab}`}
                                            columnLabels={COLUMN_LABELS}
                                            rows={rows}
                                            section={section}
                                            onView={(row) => setViewing(row)}
                                            onEdit={
                                                canEdit[section] &&
                                                moduleSubTab === "primary" &&
                                                auth?.user?.permissions?.includes(
                                                    canEdit[section],
                                                )
                                                    ? (row) => {
                                                          setEditing(row);
                                                          setEditor(true);
                                                      }
                                                    : undefined
                                            }
                                        />
                                    )}

                                    {section === "caja" && data.session && (
                                        <div className="glass-panel glass-note mt-5">
                                            Caja abierta · Monto inicial:{" "}
                                            {money(data.session.opening_amount)}
                                        </div>
                                    )}
                                </>
                            )}

                            <footer className="mt-8 pt-4 border-t flex flex-wrap items-center justify-between gap-4 text-xs">
                                <span>
                                    Datos compartidos en tiempo real con la
                                    tienda web y la aplicación Android
                                </span>
                                <Link
                                    href="/admin/herramientas"
                                    className="inline-flex items-center gap-1 hover:underline"
                                >
                                    <span>Ver todas las herramientas</span>
                                    <ArrowUpRight size={13} strokeWidth={1.8} />
                                </Link>
                            </footer>
                        </AdminSectionErrorBoundary>
                    </main>
                </div>
            </div>

            {viewing && (
                <AdminRecordDetailModal
                    columnLabels={COLUMN_LABELS}
                    section={section}
                    row={
                        (section === "dashboard"
                            ? Array.isArray(data?.recent_orders)
                                ? data.recent_orders
                                : []
                            : rows
                        ).find(
                            (row) => row && row.id && row.id === viewing.id,
                        ) || viewing
                    }
                    data={data}
                    close={() => setViewing(null)}
                    onEdit={
                        (section === "dashboard" &&
                            auth?.user?.permissions?.includes(
                                "pedido.crear",
                            )) ||
                        (canEdit[section] &&
                            moduleSubTab === "primary" &&
                            auth?.user?.permissions?.includes(canEdit[section]))
                            ? (row) => {
                                  setEditing(row);
                                  setEditor(true);
                              }
                            : undefined
                    }
                />
            )}

            {editor && (
                <Suspense
                    fallback={
                        <output className="glass-panel p-5 block">
                            Cargando editor...
                        </output>
                    }
                >
                    <AdminEditor
                        key={`${section}-${editing?.id ?? "new"}`}
                        section={section}
                        data={data}
                        catalog={catalog}
                        ingredients={ingredients}
                        editing={editing}
                        close={() => {
                            setEditor(false);
                            setEditing(null);
                        }}
                    />
                </Suspense>
            )}
        </div>
    );
}
