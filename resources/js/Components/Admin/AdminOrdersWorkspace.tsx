import { useMemo, useState } from "react";
import {
    ArrowRight,
    CircleDollarSign,
    Clock3,
    MapPin,
    Search,
    ShoppingBag,
    Truck,
    UserRound,
} from "lucide-react";
import { money } from "../Restaurant/ShopParts";
import AdminStatusBadge from "./AdminStatusBadge";
import { display } from "./adminDisplay";
import type { AdminRow } from "./adminTypes";

type OrderFilter = "all" | "open" | "delivery" | "paid" | "cancelled";

const FILTERS: { key: OrderFilter; label: string }[] = [
    { key: "all", label: "Todos" },
    { key: "open", label: "Por preparar" },
    { key: "delivery", label: "Delivery" },
    { key: "paid", label: "Pagados" },
    { key: "cancelled", label: "Cancelados" },
];

function orderTypeLabel(order: AdminRow): string {
    if (order.order_type === "Delivery") return "Delivery";
    if (order.order_type === "Mesa") return order.table_label || "En salón";
    return order.order_type || "Pedido";
}

export default function AdminOrdersWorkspace({
    orders,
    onManage,
    onOpen,
    canManage,
}: {
    orders: AdminRow[];
    onManage: (order: AdminRow) => void;
    onOpen: (order: AdminRow) => void;
    canManage: boolean;
}) {
    const [filter, setFilter] = useState<OrderFilter>("all");
    const [query, setQuery] = useState("");
    const [selectedId, setSelectedId] = useState<number | string | null>(null);

    const stats = useMemo(() => {
        const open = orders.filter((order) =>
            ["Pendiente", "Preparando", "Listo"].includes(order.status),
        );
        const paid = orders.filter(
            (order) => order.payment_status === "Pagado",
        );
        const pendingPayment = orders.filter(
            (order) => order.payment_status === "Pendiente",
        );
        return {
            open: open.length,
            delivery: orders.filter((order) => order.order_type === "Delivery")
                .length,
            paid: paid.length,
            cancelled: orders.filter((order) => order.status === "Cancelado")
                .length,
            paidTotal: paid.reduce(
                (sum, order) => sum + Number(order.total || 0),
                0,
            ),
            pendingPayment: pendingPayment.length,
        };
    }, [orders]);

    const visibleOrders = useMemo(() => {
        const normalizedQuery = query.trim().toLocaleLowerCase("es");
        return orders.filter((order) => {
            const matchesFilter =
                filter === "all" ||
                (filter === "open" &&
                    ["Pendiente", "Preparando", "Listo"].includes(
                        order.status,
                    )) ||
                (filter === "delivery" && order.order_type === "Delivery") ||
                (filter === "paid" && order.payment_status === "Pagado") ||
                (filter === "cancelled" && order.status === "Cancelado");
            const searchText = [
                order.order_number,
                order.customer_name,
                order.customer_phone,
                order.item_summary,
                order.table_label,
                order.address_line,
            ]
                .join(" ")
                .toLocaleLowerCase("es");
            return (
                matchesFilter &&
                (!normalizedQuery || searchText.includes(normalizedQuery))
            );
        });
    }, [orders, filter, query]);

    const selectedOrder =
        visibleOrders.find((order) => order.id === selectedId) ||
        visibleOrders[0] ||
        null;

    return (
        <section className="space-y-4" aria-label="Centro de pedidos">
            <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                <article className="glass-panel glass-kpi-stat-card">
                    <span className="glass-kpi-stat-eyebrow">OPERACIÓN</span>
                    <span className="glass-kpi-stat-label">
                        Pedidos por preparar
                    </span>
                    <strong className="glass-kpi-stat-value">
                        {stats.open}
                    </strong>
                </article>
                <article className="glass-panel glass-kpi-stat-card">
                    <span className="glass-kpi-stat-eyebrow">REPARTO</span>
                    <span className="glass-kpi-stat-label">
                        Pedidos delivery
                    </span>
                    <strong className="glass-kpi-stat-value">
                        {stats.delivery}
                    </strong>
                </article>
                <article className="glass-panel glass-kpi-stat-card">
                    <span className="glass-kpi-stat-eyebrow">COBROS</span>
                    <span className="glass-kpi-stat-label">
                        Pagos pendientes
                    </span>
                    <strong className="glass-kpi-stat-value">
                        {stats.pendingPayment}
                    </strong>
                </article>
                <article className="glass-panel glass-kpi-stat-card">
                    <span className="glass-kpi-stat-eyebrow">
                        VENTA COBRADA
                    </span>
                    <span className="glass-kpi-stat-label">
                        Total de pedidos pagados cargados
                    </span>
                    <strong className="glass-kpi-stat-value">
                        {money(stats.paidTotal)}
                    </strong>
                </article>
            </div>

            <div className="grid min-h-[560px] grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1.45fr)_minmax(330px,0.8fr)]">
                <section
                    className="glass-panel overflow-hidden"
                    aria-label="Listado de pedidos"
                >
                    <div className="border-b border-slate-200/80 p-4 sm:p-5">
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <span className="glass-eyebrow">
                                    CENTRO DE PEDIDOS
                                </span>
                                <h3 className="mt-1 text-lg font-bold text-slate-900">
                                    Actividad reciente
                                </h3>
                                <p className="text-xs text-slate-500">
                                    {orders.length} pedidos recientes ·
                                    actualización automática cada 30 segundos
                                </p>
                            </div>
                            <label className="flex min-w-[190px] items-center gap-2 rounded-xl border border-slate-200 bg-white/80 px-3 py-2 text-slate-500 focus-within:ring-2 focus-within:ring-blue-500/30">
                                <Search size={15} aria-hidden="true" />
                                <input
                                    value={query}
                                    onChange={(event) =>
                                        setQuery(event.target.value)
                                    }
                                    placeholder="Buscar pedido o cliente"
                                    aria-label="Buscar pedido o cliente"
                                    className="w-full bg-transparent text-sm text-slate-800 outline-none placeholder:text-slate-400"
                                />
                            </label>
                        </div>
                        <div
                            className="flex gap-2 overflow-x-auto pb-1"
                            role="tablist"
                            aria-label="Filtrar pedidos"
                        >
                            {FILTERS.map((item) => (
                                <button
                                    key={item.key}
                                    type="button"
                                    role="tab"
                                    aria-selected={filter === item.key}
                                    onClick={() => setFilter(item.key)}
                                    className={`shrink-0 rounded-full border px-3 py-1.5 text-xs font-semibold transition ${filter === item.key ? "border-blue-800 bg-blue-800 text-white shadow-sm" : "border-slate-200 bg-white/70 text-slate-600 hover:border-blue-300 hover:text-blue-800"}`}
                                >
                                    {item.label}
                                    {item.key === "open" && (
                                        <span className="ml-1.5 opacity-75">
                                            {stats.open}
                                        </span>
                                    )}
                                    {item.key === "delivery" && (
                                        <span className="ml-1.5 opacity-75">
                                            {stats.delivery}
                                        </span>
                                    )}
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="max-h-[680px] overflow-y-auto p-3 sm:p-4">
                        {visibleOrders.length === 0 ? (
                            <div className="grid min-h-64 place-items-center text-center text-sm text-slate-500">
                                <div>
                                    <ShoppingBag
                                        className="mx-auto mb-2 text-slate-400"
                                        size={28}
                                    />
                                    <p>No hay pedidos para este filtro.</p>
                                </div>
                            </div>
                        ) : (
                            <div className="space-y-2">
                                {visibleOrders.map((order) => {
                                    const selected =
                                        selectedOrder?.id === order.id;
                                    return (
                                        <button
                                            key={order.id}
                                            type="button"
                                            onClick={() =>
                                                setSelectedId(order.id)
                                            }
                                            aria-pressed={selected}
                                            className={`grid w-full gap-3 rounded-2xl border p-3 text-left transition sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center ${selected ? "border-blue-300 bg-blue-50/80 shadow-sm" : "border-slate-200/80 bg-white/55 hover:border-blue-200 hover:bg-white/90"}`}
                                        >
                                            <span className="min-w-0">
                                                <span className="mb-1 flex flex-wrap items-center gap-2">
                                                    <strong className="text-sm text-slate-900">
                                                        {order.order_number}
                                                    </strong>
                                                    <AdminStatusBadge
                                                        value={order.status}
                                                        section="pedidos"
                                                    />
                                                    <AdminStatusBadge
                                                        value={
                                                            order.payment_status
                                                        }
                                                        field="payment_status"
                                                        section="pedidos"
                                                    />
                                                </span>
                                                <span className="block truncate text-sm font-medium text-slate-700">
                                                    {order.customer_name ||
                                                        "Cliente de tienda"}
                                                </span>
                                                <span className="mt-1 block truncate text-xs text-slate-500">
                                                    {order.item_summary ||
                                                        "Sin detalle de productos"}
                                                </span>
                                            </span>
                                            <span className="flex items-center justify-between gap-4 sm:flex-col sm:items-end">
                                                <strong className="text-sm font-bold text-slate-900">
                                                    {money(order.total || 0)}
                                                </strong>
                                                <span className="flex items-center gap-1 text-[11px] text-slate-500">
                                                    <Clock3 size={12} />
                                                    {display(
                                                        order.created_at,
                                                        "created_at",
                                                        "pedidos",
                                                    )}
                                                </span>
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                </section>

                <aside
                    className="glass-panel flex flex-col overflow-hidden"
                    aria-label="Detalle del pedido seleccionado"
                >
                    {selectedOrder ? (
                        <>
                            <div className="border-b border-slate-200/80 bg-gradient-to-br from-blue-50/90 to-white/60 p-5">
                                <div className="mb-3 flex items-start justify-between gap-3">
                                    <div>
                                        <span className="glass-eyebrow">
                                            DETALLE DEL PEDIDO
                                        </span>
                                        <h3 className="mt-1 text-xl font-extrabold text-slate-900">
                                            {selectedOrder.order_number}
                                        </h3>
                                    </div>
                                    <span className="rounded-xl bg-white p-2 text-blue-800 shadow-sm">
                                        <ShoppingBag size={19} />
                                    </span>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <AdminStatusBadge
                                        value={selectedOrder.status}
                                        section="pedidos"
                                    />
                                    <AdminStatusBadge
                                        value={selectedOrder.payment_status}
                                        field="payment_status"
                                        section="pedidos"
                                    />
                                </div>
                            </div>

                            <div className="flex-1 space-y-5 p-5">
                                <div className="space-y-3">
                                    <div className="flex gap-3 text-sm">
                                        <UserRound
                                            size={16}
                                            className="mt-0.5 shrink-0 text-blue-700"
                                        />
                                        <span>
                                            <strong className="block text-slate-800">
                                                {selectedOrder.customer_name ||
                                                    "Cliente de tienda"}
                                            </strong>
                                            <small className="text-slate-500">
                                                {selectedOrder.customer_phone ||
                                                    selectedOrder.customer_email ||
                                                    "Sin contacto registrado"}
                                            </small>
                                        </span>
                                    </div>
                                    <div className="flex gap-3 text-sm">
                                        <Truck
                                            size={16}
                                            className="mt-0.5 shrink-0 text-blue-700"
                                        />
                                        <span>
                                            <strong className="block text-slate-800">
                                                {orderTypeLabel(selectedOrder)}
                                            </strong>
                                            <small className="text-slate-500">
                                                {selectedOrder.order_type ===
                                                "Delivery"
                                                    ? selectedOrder.zone ||
                                                      "Zona por confirmar"
                                                    : "Modalidad de atención"}
                                            </small>
                                        </span>
                                    </div>
                                    {selectedOrder.order_type === "Delivery" &&
                                        selectedOrder.address_line && (
                                            <div className="flex gap-3 text-sm">
                                                <MapPin
                                                    size={16}
                                                    className="mt-0.5 shrink-0 text-blue-700"
                                                />
                                                <span className="text-slate-700">
                                                    {selectedOrder.address_line}
                                                </span>
                                            </div>
                                        )}
                                    <div className="flex gap-3 text-sm">
                                        <Clock3
                                            size={16}
                                            className="mt-0.5 shrink-0 text-blue-700"
                                        />
                                        <span className="text-slate-700">
                                            {display(
                                                selectedOrder.created_at,
                                                "created_at",
                                                "pedidos",
                                            )}
                                        </span>
                                    </div>
                                </div>

                                <div>
                                    <div className="mb-2 flex items-center justify-between">
                                        <h4 className="text-sm font-bold text-slate-900">
                                            Productos
                                        </h4>
                                        <span className="text-xs text-slate-500">
                                            {selectedOrder.item_count ||
                                                selectedOrder.items?.length ||
                                                0}{" "}
                                            ítems
                                        </span>
                                    </div>
                                    <div className="divide-y divide-slate-200/70 rounded-xl border border-slate-200/80 bg-white/60 px-3">
                                        {Array.isArray(selectedOrder.items) &&
                                        selectedOrder.items.length > 0 ? (
                                            selectedOrder.items.map(
                                                (item: AdminRow) => (
                                                    <div
                                                        key={item.id}
                                                        className="flex items-start justify-between gap-3 py-2.5 text-sm"
                                                    >
                                                        <span className="text-slate-700">
                                                            <strong className="mr-1 text-slate-900">
                                                                {item.quantity}×
                                                            </strong>
                                                            {item.product_name}
                                                            {Array.isArray(
                                                                item.selected_options,
                                                            ) &&
                                                                item
                                                                    .selected_options
                                                                    .length >
                                                                    0 && (
                                                                    <small className="mt-0.5 block text-xs text-slate-500">
                                                                        {item.selected_options
                                                                            .map(
                                                                                (
                                                                                    option: AdminRow,
                                                                                ) =>
                                                                                    option.name ||
                                                                                    option.label,
                                                                            )
                                                                            .filter(
                                                                                Boolean,
                                                                            )
                                                                            .join(
                                                                                " · ",
                                                                            )}
                                                                    </small>
                                                                )}
                                                        </span>
                                                        <strong className="shrink-0 text-slate-800">
                                                            {money(
                                                                item.line_total ||
                                                                    0,
                                                            )}
                                                        </strong>
                                                    </div>
                                                ),
                                            )
                                        ) : (
                                            <p className="py-3 text-xs text-slate-500">
                                                {selectedOrder.item_summary ||
                                                    "No hay detalle disponible."}
                                            </p>
                                        )}
                                    </div>
                                </div>

                                <div className="space-y-2 border-t border-slate-200/80 pt-3 text-sm">
                                    <div className="flex justify-between text-slate-600">
                                        <span>Subtotal</span>
                                        <span>
                                            {money(selectedOrder.subtotal || 0)}
                                        </span>
                                    </div>
                                    {Number(selectedOrder.discount) > 0 && (
                                        <div className="flex justify-between text-emerald-700">
                                            <span>Descuento</span>
                                            <span>
                                                −{" "}
                                                {money(selectedOrder.discount)}
                                            </span>
                                        </div>
                                    )}
                                    {Number(selectedOrder.delivery_fee) > 0 && (
                                        <div className="flex justify-between text-slate-600">
                                            <span>Delivery</span>
                                            <span>
                                                {money(
                                                    selectedOrder.delivery_fee,
                                                )}
                                            </span>
                                        </div>
                                    )}
                                    <div className="flex items-center justify-between border-t border-slate-200 pt-2 font-extrabold text-slate-900">
                                        <span className="flex items-center gap-2">
                                            <CircleDollarSign
                                                size={16}
                                                className="text-blue-700"
                                            />{" "}
                                            Total
                                        </span>
                                        <span>
                                            {money(selectedOrder.total || 0)}
                                        </span>
                                    </div>
                                </div>
                                {selectedOrder.notes && (
                                    <p className="rounded-xl bg-amber-50 p-3 text-xs text-amber-900">
                                        <strong>Nota:</strong>{" "}
                                        {selectedOrder.notes}
                                    </p>
                                )}
                            </div>

                            <div className="flex flex-wrap gap-2 border-t border-slate-200/80 bg-white/45 p-4">
                                <button
                                    type="button"
                                    onClick={() => onOpen(selectedOrder)}
                                    className="inline-flex flex-1 items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-blue-300 hover:text-blue-800"
                                >
                                    Ver ficha completa <ArrowRight size={15} />
                                </button>
                                {canManage &&
                                    selectedOrder.status !== "Cancelado" && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                onManage(selectedOrder)
                                            }
                                            className="inline-flex flex-1 items-center justify-center rounded-xl bg-blue-800 px-3 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-blue-900"
                                        >
                                            Gestionar pedido
                                        </button>
                                    )}
                            </div>
                        </>
                    ) : (
                        <div className="grid min-h-80 place-items-center p-8 text-center text-sm text-slate-500">
                            <div>
                                <ShoppingBag
                                    className="mx-auto mb-3 text-slate-400"
                                    size={30}
                                />
                                <p>
                                    Selecciona un pedido para consultar su
                                    detalle.
                                </p>
                            </div>
                        </div>
                    )}
                </aside>
            </div>
        </section>
    );
}
