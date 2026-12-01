import { useMemo, useState } from "react";
import { Eye, Paperclip, Pencil, Search } from "lucide-react";
import { adminText } from "../../lib/adminSpanish";
import AdminStatusBadge from "./AdminStatusBadge";
import { display } from "./adminDisplay";
import type { AdminRow } from "./adminTypes";

const HIDDEN_COLUMNS = [
    "password_hash",
    "permissions",
    "items",
    "ingredients",
    "allergens",
    "details",
    "details_json",
    "addresses",
    "recent_orders",
    "recent_reservations",
    "option_groups",
    "gallery",
    "messages",
    "customer_user_id",
    "web_checkout_key",
    "created_by",
    "updated_by",
    "cancelled_at",
    "seated_at",
    "completed_at",
    "role_id",
    "category_id",
    "product_id",
    "order_id",
    "table_id",
    "branch_id",
    "supplier_id",
    "user_id",
    "customer_id",
    "courier_user_id",
    "assigned_to_user_id",
    "closed_by_user_id",
];

export default function AdminRecordTable({
    rows = [],
    section,
    onEdit,
    onView,
    columnLabels,
}: {
    rows?: AdminRow[];
    section: string;
    onEdit?: (row: AdminRow) => void;
    onView?: (row: AdminRow) => void;
    columnLabels: Record<string, string>;
}) {
    const safeRows = useMemo(() => (Array.isArray(rows) ? rows : []), [rows]);
    const [query, setQuery] = useState("");
    const [statusFilter, setStatusFilter] = useState("all");
    const [page, setPage] = useState(1);

    const columns = useMemo(() => {
        if (section === "dashboard") {
            return [
                "order_number",
                "customer_name",
                "order_type",
                "created_at",
                "status",
                "payment_status",
                "total",
            ];
        }
        if (section === "pedidos") {
            return [
                "order_number",
                "customer_name",
                "order_type",
                "item_summary",
                "created_at",
                "status",
                "payment_status",
                "total",
            ];
        }
        if (section === "cocina") {
            return [
                "order_number",
                "customer_name",
                "order_type",
                "item_summary",
                "created_at",
                "status",
            ];
        }
        if (section === "delivery") {
            return [
                "order_number",
                "customer_name",
                "recipient_phone",
                "address_line",
                "delivery_status",
                "payment_status",
                "total",
            ];
        }
        if (section === "reservas") {
            return [
                "reservation_code",
                "customer_name",
                "guest_count",
                "reservation_at",
                "table_label",
                "status",
                "payment_status",
                "advance_amount",
            ];
        }
        if (section === "carta") {
            return [
                "code",
                "name",
                "category",
                "price",
                "is_featured",
                "is_popular",
                "status",
            ];
        }
        if (section === "categorias") {
            return ["name", "description", "product_count", "status"];
        }
        if (section === "insumos" || section === "inventario") {
            const first = safeRows[0] || {};
            if (first.movement_type !== undefined) {
                return [
                    "ingredient_name",
                    "movement_type",
                    "quantity_delta",
                    "previous_quantity",
                    "new_quantity",
                    "reference",
                    "created_at",
                ];
            }
            return [
                "name",
                "unit",
                "stock_quantity",
                "min_stock",
                "cost_per_unit",
                "status",
            ];
        }
        if (section === "alergenos") {
            return ["name", "description", "ingredient_count", "status"];
        }
        if (section === "clientes") {
            return [
                "customer_code",
                "full_name",
                "document_number",
                "phone",
                "orders_count",
                "total_spent",
                "points_balance",
                "status",
            ];
        }
        if (section === "compras") {
            const first = safeRows[0] || {};
            if (first.order_number !== undefined) {
                return [
                    "order_number",
                    "supplier_name",
                    "item_summary",
                    "expected_date",
                    "total",
                    "status",
                    "created_at",
                ];
            }
            if (first.stock_quantity !== undefined) {
                return [
                    "name",
                    "unit",
                    "stock_quantity",
                    "min_stock",
                    "cost_per_unit",
                    "status",
                ];
            }
            return [
                "name",
                "tax_id",
                "contact_name",
                "phone",
                "orders_count",
                "purchase_volume",
                "status",
            ];
        }
        if (section === "promociones") {
            return [
                "name",
                "promotion_type",
                "code",
                "discount_type",
                "discount_value",
                "per_customer_limit",
                "usage_count",
                "status",
            ];
        }
        if (section === "fidelizacion") {
            const first = safeRows[0] || {};
            if (first.points_delta !== undefined) {
                return [
                    "customer_name",
                    "transaction_type",
                    "points_delta",
                    "description",
                    "created_at",
                ];
            }
            return [
                "reward_code",
                "name",
                "reward_type",
                "points_cost",
                "discount_amount",
                "redeemed_count",
                "status",
            ];
        }
        if (section === "equipo") {
            return [
                "employee_code",
                "full_name",
                "job_title",
                "branch_name",
                "phone",
                "status",
            ];
        }
        if (section === "usuarios") {
            return ["name", "email", "role_name", "last_login_at", "status"];
        }
        if (section === "soporte") {
            return [
                "ticket_number",
                "creator_name",
                "subject",
                "category",
                "priority",
                "status",
                "attachment_url",
                "created_at",
            ];
        }
        if (section === "auditoria") {
            return ["created_at", "actor_name", "event_code", "ip_address"];
        }
        if (section === "backups") {
            return [
                "file_name",
                "size_bytes",
                "verification_status",
                "created_at",
            ];
        }
        if (section === "reportes") {
            const first = safeRows[0] || {};
            if (first.product_name !== undefined) {
                return [
                    "product_name",
                    "category",
                    "price",
                    "units_sold",
                    "order_count",
                    "sales_total",
                    "share_pct",
                ];
            }
            if (first.category !== undefined) {
                return [
                    "category",
                    "product_count",
                    "units_sold",
                    "order_count",
                    "sales_total",
                    "share_pct",
                ];
            }
            if (first.hour_slot !== undefined) {
                return [
                    "hour_slot",
                    "order_count",
                    "sales_total",
                    "average_ticket",
                    "share_pct",
                ];
            }
            return [
                "day",
                "orders_count",
                "gross_payments",
                "gross_refunds",
                "net_total",
                "average_ticket",
            ];
        }
        const sample = safeRows[0] || {};
        return Object.keys(sample)
            .filter(
                (key: any) =>
                    !HIDDEN_COLUMNS.includes(key) &&
                    typeof sample[key] !== "object",
            )
            .slice(0, 7);
    }, [safeRows, section]);

    const statusField = useMemo(() => {
        if (section === "delivery") {
            return "delivery_status";
        }
        if (columns.includes("status")) {
            return "status";
        }
        return null;
    }, [columns, section]);

    const statusOptions = useMemo(() => {
        if (!statusField || safeRows.length < 2) {
            return [];
        }
        const counts = new Map<string, number>();
        for (const row of safeRows) {
            const raw = row?.[statusField];
            if (raw !== null && raw !== undefined && raw !== "") {
                const key = String(raw);
                counts.set(key, (counts.get(key) || 0) + 1);
            }
        }
        if (counts.size < 2) {
            return [];
        }
        return Array.from(counts.entries()).map(([value, count]) => ({
            value,
            label: adminText(value, statusField, section),
            count,
        }));
    }, [safeRows, statusField, section]);

    const filtered = useMemo(() => {
        const needle = query.trim().toLowerCase();
        return safeRows.filter((row: any) => {
            if (
                statusField &&
                statusFilter !== "all" &&
                String(row?.[statusField] ?? "") !== statusFilter
            ) {
                return false;
            }
            if (!needle) {
                return true;
            }
            const searchKeys = new Set([
                ...columns,
                "name",
                "full_name",
                "customer_name",
                "order_number",
                "reservation_code",
                "ticket_number",
                "reward_code",
                "employee_code",
                "code",
                "phone",
                "email",
                "tax_id",
                "document_number",
                "item_summary",
            ]);
            for (const key of searchKeys) {
                const raw = row?.[key];
                if (
                    raw !== null &&
                    raw !== undefined &&
                    typeof raw !== "object"
                ) {
                    const formatted = String(
                        display(raw, key, section) ?? raw,
                    ).toLowerCase();
                    if (
                        String(raw).toLowerCase().includes(needle) ||
                        formatted.includes(needle)
                    ) {
                        return true;
                    }
                }
            }
            return false;
        });
    }, [safeRows, query, statusField, statusFilter, columns, section]);

    const pageSize = 10;
    const totalPages = Math.max(1, Math.ceil(filtered.length / pageSize));
    const safePage = Math.min(page, totalPages);
    const current = filtered.slice(
        (safePage - 1) * pageSize,
        safePage * pageSize,
    );
    const isOrderTable = ["pedidos", "cocina", "delivery"].includes(section);

    return (
        <section className="glass-panel glass-table overflow-hidden">
            <div className="px-6 py-4 border-b flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h3>
                        {section === "dashboard"
                            ? "Últimos pedidos en tiempo real"
                            : section === "pedidos"
                              ? "Pedidos registrados"
                              : "Registros del módulo"}
                    </h3>
                    <span className="text-xs">
                        {section === "pedidos"
                            ? `${filtered.length} pedidos sincronizados con la base de datos`
                            : `${filtered.length} registros sincronizados con la base de datos`}
                    </span>
                </div>
                <div className="admin-table-toolbar">
                    {statusOptions.length > 0 && (
                        <div
                            className="admin-table-status-pills"
                            role="group"
                            aria-label="Filtrar por estado"
                        >
                            <button
                                type="button"
                                onClick={() => {
                                    setStatusFilter("all");
                                    setPage(1);
                                }}
                                className={`admin-table-status-pill${statusFilter === "all" ? " is-active" : ""}`}
                            >
                                <span>Todos</span>
                                <strong>{safeRows.length}</strong>
                            </button>
                            {statusOptions.map((opt) => (
                                <button
                                    key={opt.value}
                                    type="button"
                                    onClick={() => {
                                        setStatusFilter(opt.value);
                                        setPage(1);
                                    }}
                                    className={`admin-table-status-pill${statusFilter === opt.value ? " is-active" : ""}`}
                                >
                                    <span>{opt.label}</span>
                                    <strong>{opt.count}</strong>
                                </button>
                            ))}
                        </div>
                    )}
                    <label className="flex items-center gap-2 text-xs">
                        <Search size={14} aria-hidden="true" />
                        <input
                            type="search"
                            value={query}
                            onChange={(e: any) => {
                                setQuery(e.target.value);
                                setPage(1);
                            }}
                            placeholder="Filtrar en esta tabla..."
                            className="bg-transparent border-0 outline-none text-xs w-56 sm:w-64"
                        />
                    </label>
                </div>
            </div>

            {current.length ? (
                <>
                    <div
                        className={`admin-records-table-wrap${isOrderTable ? " admin-records-table-wrap-orders" : ""}`}
                    >
                        <table
                            className={`admin-records-table admin-records-table-${section} w-full text-left border-collapse`}
                        >
                            <thead>
                                <tr className="border-b text-[11px] uppercase tracking-wider">
                                    {columns.map((key: any) => (
                                        <th
                                            key={key}
                                            className="px-5 py-3.5 font-semibold"
                                        >
                                            {columnLabels[key] ||
                                                adminText(key, key, section)}
                                        </th>
                                    ))}
                                    {(onView || onEdit) && (
                                        <th className="px-5 py-3.5 text-right font-semibold">
                                            Acción
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y text-xs">
                                {current.map((row: any, index: number) => (
                                    <tr
                                        key={row.id || index}
                                        className="transition-colors"
                                    >
                                        {columns.map((key: any) => (
                                            <td
                                                key={key}
                                                className="px-4 py-3"
                                                data-column={key}
                                                data-label={
                                                    columnLabels[key] ||
                                                    adminText(key, key, section)
                                                }
                                            >
                                                {[
                                                    "status",
                                                    "effective_status",
                                                    "operational_status",
                                                    "payment_status",
                                                    "verification_status",
                                                    "delivery_status",
                                                    "last_check_status",
                                                ].includes(key) ? (
                                                    <AdminStatusBadge
                                                        value={row[key]}
                                                        field={key}
                                                        section={section}
                                                    />
                                                ) : key === "attachment_url" ? (
                                                    row[key] ? (
                                                        <a
                                                            href={row[key]}
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-semibold bg-blue-50 text-[#004797] hover:bg-blue-100 hover:text-blue-900 transition-colors border border-blue-200 whitespace-nowrap"
                                                            onClick={(e: any) =>
                                                                e.stopPropagation()
                                                            }
                                                            title="Ver archivo o evidencia adjunta"
                                                        >
                                                            <Paperclip
                                                                size={12}
                                                            />{" "}
                                                            {String(row[key])
                                                                .toLowerCase()
                                                                .endsWith(
                                                                    ".pdf",
                                                                )
                                                                ? "Ver PDF"
                                                                : "Ver Imagen"}
                                                        </a>
                                                    ) : (
                                                        <span className="text-slate-400 text-xs">
                                                            —
                                                        </span>
                                                    )
                                                ) : [
                                                      "order_number",
                                                      "reservation_code",
                                                      "ticket_number",
                                                      "code",
                                                      "customer_code",
                                                      "employee_code",
                                                      "reward_code",
                                                  ].includes(key) ? (
                                                    onView ? (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                onView(row)
                                                            }
                                                            className="font-bold text-[#004797] hover:underline whitespace-nowrap text-left cursor-pointer"
                                                            title="Ver ficha completa (360°)"
                                                        >
                                                            {display(
                                                                row[key],
                                                                key,
                                                                section,
                                                            )}
                                                        </button>
                                                    ) : (
                                                        <strong
                                                            className="font-bold text-[#004797] whitespace-nowrap"
                                                            title={
                                                                row.notes
                                                                    ? String(
                                                                          row.notes,
                                                                      )
                                                                    : undefined
                                                            }
                                                        >
                                                            {display(
                                                                row[key],
                                                                key,
                                                                section,
                                                            )}
                                                        </strong>
                                                    )
                                                ) : (key === "notes" ||
                                                      key === "item_summary") &&
                                                  isOrderTable ? (
                                                    <span
                                                        className="admin-order-note"
                                                        title={String(
                                                            row[key] ?? "",
                                                        )}
                                                    >
                                                        {display(
                                                            row[key],
                                                            key,
                                                            section,
                                                        )}
                                                    </span>
                                                ) : (
                                                    display(
                                                        row[key],
                                                        key,
                                                        section,
                                                    )
                                                )}
                                            </td>
                                        ))}
                                        {(onView || onEdit) && (
                                            <td
                                                className="px-5 py-3 text-right whitespace-nowrap"
                                                data-label="Acción"
                                                data-action="true"
                                            >
                                                <div className="inline-flex items-center justify-end gap-1.5 flex-nowrap">
                                                    {onView && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                onView(row)
                                                            }
                                                            className="glass-row-action"
                                                            title="Ver toda la información detallada"
                                                        >
                                                            <Eye
                                                                size={13}
                                                                aria-hidden="true"
                                                            />
                                                            Ver ficha
                                                        </button>
                                                    )}
                                                    {onEdit && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                onEdit(row)
                                                            }
                                                            className="glass-row-action"
                                                        >
                                                            <Pencil
                                                                size={13}
                                                                aria-hidden="true"
                                                            />
                                                            Gestionar
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {totalPages > 1 && (
                        <footer className="px-6 py-3.5 border-t flex items-center justify-between text-xs">
                            <span>
                                Página {page} de {totalPages}
                            </span>
                            <div className="flex gap-2">
                                <button
                                    type="button"
                                    disabled={page <= 1}
                                    onClick={() => setPage((p: any) => p - 1)}
                                    className="glass-btn glass-btn-sm"
                                >
                                    Anterior
                                </button>
                                <button
                                    type="button"
                                    disabled={page >= totalPages}
                                    onClick={() => setPage((p: any) => p + 1)}
                                    className="glass-btn glass-btn-sm"
                                >
                                    Siguiente
                                </button>
                            </div>
                        </footer>
                    )}
                </>
            ) : (
                <div className="py-12 px-6 text-center">
                    <strong className="block text-sm">
                        Sin registros para mostrar
                    </strong>
                    <p className="text-xs mt-1">
                        La información aparecerá aquí en cuanto se registren
                        operaciones.
                    </p>
                </div>
            )}
        </section>
    );
}
