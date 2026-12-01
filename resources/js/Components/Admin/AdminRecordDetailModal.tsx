import { router, usePage } from "@inertiajs/react";
import { useState } from "react";
import { Pencil, Trash2, X } from "lucide-react";
import { adminText } from "../../lib/adminSpanish";
import AdminStatusBadge from "./AdminStatusBadge";
import { display } from "./adminDisplay";
import type { AdminData, AdminPageProps, AdminRow } from "./adminTypes";
import { money } from "../Restaurant/ShopParts";

export function AdminRecordDetailModal({
    section,
    row,
    data = {},
    close,
    onEdit,
    columnLabels,
}: {
    section: string;
    row: AdminRow | null;
    data?: AdminData;
    close: () => void;
    onEdit?: (row: AdminRow) => void;
    columnLabels: Record<string, string>;
}) {
    const { auth } = usePage<AdminPageProps>().props;
    const [showAddrForm, setShowAddrForm] = useState(false);
    const [addrData, setAddrData] = useState({
        label: "Casa",
        recipient_name: row?.full_name || "",
        phone: row?.phone || "",
        address_line: "",
        reference: "",
        district: "Ate",
        is_default: true,
    });
    const [pointsDelta, setPointsDelta] = useState("");
    const [pointsReason, setPointsReason] = useState("");
    const [busyAction, setBusyAction] = useState(false);

    if (!row) {
        return null;
    }

    const isAdmin =
        auth?.user?.role_code === "admin" ||
        auth?.user?.role_code === "administrador";
    const canManageCustomers =
        isAdmin ||
        auth?.user?.permissions?.includes("configuracion.administrar") ||
        auth?.user?.permissions?.includes("roles.administrar") ||
        auth?.user?.permissions?.includes("customers.manage") ||
        auth?.user?.permissions?.includes("customer_addresses.manage");
    const canManageLoyalty = false;
    const canManagePurchases = false;

    const recordTitle =
        row.full_name ||
        row.name ||
        row.order_number ||
        row.reservation_code ||
        row.ticket_number ||
        row.reward_code ||
        row.employee_code ||
        row.file_name ||
        row.event_code ||
        `Registro #${row.id || ""}`;

    const isOrderView = ["pedidos", "dashboard", "cocina", "delivery"].includes(
        section,
    );

    const submitNewAddress = (e: any) => {
        e.preventDefault();
        setBusyAction(true);
        router.post(
            "/admin/acciones/customers",
            {
                action: "address.create",
                customer_id: row.id,
                ...addrData,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowAddrForm(false);
                    setAddrData({
                        label: "Casa",
                        recipient_name: row.full_name || "",
                        phone: row.phone || "",
                        address_line: "",
                        reference: "",
                        district: "Ate",
                        is_default: false,
                    });
                },
                onFinish: () => setBusyAction(false),
            },
        );
    };

    const deleteAddress = (addressId: any) => {
        setBusyAction(true);
        router.post(
            "/admin/acciones/customers",
            {
                action: "address.delete",
                id: addressId,
                customer_id: row.id,
            },
            {
                preserveScroll: true,
                onFinish: () => setBusyAction(false),
            },
        );
    };

    const submitPointsAdjust = (e: any) => {
        e.preventDefault();
        if (!pointsDelta || !pointsReason.trim()) return;
        setBusyAction(true);
        router.post(
            "/admin/acciones/loyalty",
            {
                action: "points.adjust",
                customer_id: row.id,
                points_delta: Number(pointsDelta),
                description: pointsReason.trim(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setPointsDelta("");
                    setPointsReason("");
                },
                onFinish: () => setBusyAction(false),
            },
        );
    };

    const isPurchaseOrder =
        section === "compras" &&
        Boolean(row.order_number && row.supplier_id !== undefined);

    const supplierOrders =
        section === "compras" && !isPurchaseOrder
            ? (data.purchase_orders || []).filter(
                  (po: any) => Number(po.supplier_id) === Number(row.id),
              )
            : [];

    const scalarEntries = Object.entries(row).filter(
        ([k, v]) =>
            v !== null &&
            v !== undefined &&
            v !== "" &&
            typeof v !== "object" &&
            ![
                "id",
                "category_id",
                "supplier_id",
                "user_id",
                "customer_id",
                "branch_id",
                "role_id",
                "password_hash",
                "web_checkout_key",
                "details_json",
                "image_url",
            ].includes(k),
    );

    const inspectorEyebrow =
        section === "clientes"
            ? "FICHA 360° · CLIENTE CRM"
            : isOrderView
              ? "INSPECTOR · PEDIDO Y COMANDA"
              : section === "carta"
                ? "FICHA TÉCNICA · PLATO DE CARTA"
                : section === "compras"
                  ? "INSPECTOR · COMPRAS Y PROVEEDORES"
                  : "INSPECTOR DE REGISTRO";

    return (
        <dialog
            open
            className="glass-modal-backdrop"
            aria-modal="true"
            aria-labelledby="admin-record-title"
        >
            <button
                type="button"
                className="glass-modal-dismiss"
                aria-label="Cerrar ficha"
                onClick={close}
            />
            <div className="glass-editor glass-modal-dialog glass-modal-xl w-full">
                <header className="glass-editor-head">
                    <div>
                        <span className="glass-eyebrow">
                            {inspectorEyebrow}
                        </span>
                        <div className="flex flex-wrap items-center gap-2.5 mt-1">
                            <h2 id="admin-record-title">{recordTitle}</h2>
                            {row.status && (
                                <AdminStatusBadge
                                    value={row.status}
                                    field="status"
                                    section={section}
                                />
                            )}
                            {row.payment_status && (
                                <AdminStatusBadge
                                    value={row.payment_status}
                                    field="payment_status"
                                    section={section}
                                />
                            )}
                        </div>
                    </div>
                    <div className="flex items-center gap-2">
                        <button
                            type="button"
                            onClick={close}
                            className="glass-icon-btn"
                            aria-label="Cerrar ficha"
                        >
                            <X size={16} aria-hidden="true" />
                        </button>
                    </div>
                </header>

                {/* VISTA ESPECIALIZADA 360° PARA CLIENTES (CRM) */}
                {section === "clientes" && (
                    <div className="space-y-4 text-xs">
                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <div className="p-3.5 rounded-xl bg-blue-50/70 border border-blue-200/80">
                                <span className="text-[11px] font-medium text-slate-600 block whitespace-nowrap">
                                    Consumo histórico
                                </span>
                                <strong className="text-lg text-[#004797] font-extrabold mt-0.5 block">
                                    {money(row.total_spent || 0)}
                                </strong>
                            </div>
                            <div className="p-3.5 rounded-xl bg-white border border-slate-200/90">
                                <span className="text-[11px] font-medium text-slate-600 block whitespace-nowrap">
                                    Pedidos realizados
                                </span>
                                <strong className="text-lg text-slate-900 font-extrabold mt-0.5 block">
                                    {row.orders_count ?? 0}
                                </strong>
                            </div>
                            <div className="p-3.5 rounded-xl bg-white border border-slate-200/90">
                                <span className="text-[11px] font-medium text-slate-600 block whitespace-nowrap">
                                    Reservas en salón
                                </span>
                                <strong className="text-lg text-slate-900 font-extrabold mt-0.5 block">
                                    {row.reservations_count ?? 0}
                                </strong>
                            </div>
                            <div className="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200/90">
                                <span className="text-[11px] font-medium text-amber-800 block whitespace-nowrap">
                                    Puntos Club DeSeGo
                                </span>
                                <strong className="text-lg text-amber-900 font-extrabold mt-0.5 block">
                                    {row.points_balance ?? 0} pts
                                </strong>
                            </div>
                        </div>

                        <div className="p-4 rounded-xl bg-slate-50/90 border border-slate-200 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3.5">
                            <div>
                                <span className="text-[11px] text-slate-500 block">
                                    Código CRM
                                </span>
                                <strong className="text-slate-900 font-semibold">
                                    {row.customer_code || `CLI-${row.id}`}
                                </strong>
                            </div>
                            <div>
                                <span className="text-[11px] text-slate-500 block">
                                    Documento
                                </span>
                                <strong className="text-slate-900 font-semibold">
                                    {adminText(
                                        row.document_type,
                                        "document_type",
                                    )}{" "}
                                    {row.document_number
                                        ? `· ${row.document_number}`
                                        : ""}
                                </strong>
                            </div>
                            <div>
                                <span className="text-[11px] text-slate-500 block">
                                    Cumpleaños
                                </span>
                                <strong className="text-slate-900 font-semibold">
                                    {row.birth_date || "No registrado"}
                                </strong>
                            </div>
                            <div>
                                <span className="text-[11px] text-slate-500 block">
                                    Celular
                                </span>
                                <strong className="text-slate-900 font-semibold">
                                    {row.phone || "—"}
                                </strong>
                            </div>
                            <div>
                                <span className="text-[11px] text-slate-500 block">
                                    Correo electrónico
                                </span>
                                <strong className="text-slate-900 font-semibold break-all">
                                    {row.email || "—"}
                                </strong>
                            </div>
                            <div>
                                <span className="text-[11px] text-slate-500 block">
                                    Último pedido
                                </span>
                                <strong className="text-slate-900 font-semibold">
                                    {row.last_order_at
                                        ? display(
                                              row.last_order_at,
                                              "created_at",
                                          )
                                        : "Sin pedidos"}
                                </strong>
                            </div>
                            {row.notes && (
                                <div className="col-span-2 sm:col-span-3 lg:col-span-6 pt-2.5 border-t border-slate-200">
                                    <span className="text-[11px] text-slate-500 block">
                                        Notas y preferencias del cliente
                                    </span>
                                    <p className="text-slate-800 mt-0.5 m-0">
                                        {row.notes}
                                    </p>
                                </div>
                            )}
                        </div>

                        <div className="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
                            {/* COLUMNA IZQUIERDA: PUNTOS Y DIRECCIONES */}
                            <div className="lg:col-span-5 space-y-4">
                                {/* AJUSTE MANUAL DE PUNTOS */}
                                {canManageLoyalty && (
                                    <form
                                        onSubmit={submitPointsAdjust}
                                        className="p-4 rounded-xl bg-white border border-slate-200 space-y-3"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <strong className="text-slate-900 text-xs uppercase tracking-wider">
                                                Ajuste de puntos (+ / -)
                                            </strong>
                                            <span className="text-[11px] text-slate-500">
                                                Fidelización CRM
                                            </span>
                                        </div>
                                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                            <label className="glass-field m-0">
                                                <span>Puntos</span>
                                                <input
                                                    type="number"
                                                    placeholder="Ej. 50 o -20"
                                                    className="glass-input"
                                                    value={pointsDelta}
                                                    onChange={(e: any) =>
                                                        setPointsDelta(
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </label>
                                            <label className="glass-field sm:col-span-2 m-0">
                                                <span>Motivo del ajuste</span>
                                                <input
                                                    type="text"
                                                    placeholder="Ej. Bonificación por aniversario"
                                                    className="glass-input"
                                                    value={pointsReason}
                                                    onChange={(e: any) =>
                                                        setPointsReason(
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </label>
                                        </div>
                                        <div className="flex justify-end">
                                            <button
                                                type="submit"
                                                disabled={
                                                    busyAction ||
                                                    !pointsDelta ||
                                                    !pointsReason.trim()
                                                }
                                                className="glass-btn glass-btn-sm"
                                            >
                                                Aplicar ajuste de puntos
                                            </button>
                                        </div>
                                    </form>
                                )}

                                {/* DIRECCIONES DEL CLIENTE */}
                                <div className="p-4 rounded-xl bg-white border border-slate-200 space-y-3">
                                    <div className="flex items-center justify-between gap-2">
                                        <strong className="text-slate-900 text-xs uppercase tracking-wider">
                                            Direcciones guardadas (
                                            {(row.addresses || []).length})
                                        </strong>
                                        {canManageCustomers && (
                                            <button
                                                type="button"
                                                className="glass-btn glass-btn-sm text-xs"
                                                onClick={() =>
                                                    setShowAddrForm(
                                                        (v: any) => !v,
                                                    )
                                                }
                                            >
                                                {showAddrForm
                                                    ? "Cancelar"
                                                    : "+ Agregar dirección"}
                                            </button>
                                        )}
                                    </div>

                                    {showAddrForm && (
                                        <form
                                            onSubmit={submitNewAddress}
                                            className="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-2.5"
                                        >
                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                                <input
                                                    className="glass-input"
                                                    placeholder="Etiqueta (Casa, Oficina)"
                                                    required
                                                    maxLength={60}
                                                    value={addrData.label}
                                                    onChange={(e: any) =>
                                                        setAddrData({
                                                            ...addrData,
                                                            label: e.target
                                                                .value,
                                                        })
                                                    }
                                                />
                                                <input
                                                    className="glass-input"
                                                    placeholder="Distrito (ej. Ate, Huaycán)"
                                                    maxLength={100}
                                                    value={addrData.district}
                                                    onChange={(e: any) =>
                                                        setAddrData({
                                                            ...addrData,
                                                            district:
                                                                e.target.value,
                                                        })
                                                    }
                                                />
                                            </div>
                                            <input
                                                className="glass-input"
                                                placeholder="Celular de recepción (9 dígitos)"
                                                inputMode="numeric"
                                                maxLength={9}
                                                value={addrData.phone}
                                                onChange={(e: any) =>
                                                    setAddrData({
                                                        ...addrData,
                                                        phone: e.target.value
                                                            .replace(/\D/g, "")
                                                            .slice(0, 9),
                                                    })
                                                }
                                            />
                                            <input
                                                className="glass-input"
                                                placeholder="Dirección exacta (Av./Calle/Mz./Lt.) *"
                                                required
                                                value={addrData.address_line}
                                                onChange={(e: any) =>
                                                    setAddrData({
                                                        ...addrData,
                                                        address_line:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                            <input
                                                className="glass-input"
                                                placeholder="Referencia (opcional)"
                                                value={addrData.reference}
                                                onChange={(e: any) =>
                                                    setAddrData({
                                                        ...addrData,
                                                        reference:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                            <div className="flex items-center justify-between pt-1">
                                                <label className="inline-flex items-center gap-1.5 cursor-pointer">
                                                    <input
                                                        type="checkbox"
                                                        checked={Boolean(
                                                            addrData.is_default,
                                                        )}
                                                        onChange={(e: any) =>
                                                            setAddrData({
                                                                ...addrData,
                                                                is_default:
                                                                    e.target
                                                                        .checked,
                                                            })
                                                        }
                                                    />
                                                    <span>
                                                        Dirección predeterminada
                                                    </span>
                                                </label>
                                                <button
                                                    type="submit"
                                                    disabled={busyAction}
                                                    className="glass-btn glass-btn-primary glass-btn-sm"
                                                >
                                                    Guardar
                                                </button>
                                            </div>
                                        </form>
                                    )}

                                    {(row.addresses || []).length === 0 ? (
                                        <p className="text-slate-500 m-0">
                                            El cliente aún no tiene direcciones
                                            registradas.
                                        </p>
                                    ) : (
                                        <div className="space-y-2">
                                            {(row.addresses || []).map(
                                                (addr: any) => (
                                                    <div
                                                        key={addr.id}
                                                        className="p-3 rounded-lg border border-slate-200 bg-slate-50/70 flex items-start justify-between gap-2"
                                                    >
                                                        <div className="min-w-0">
                                                            <div className="flex items-center gap-1.5 flex-wrap">
                                                                <strong className="text-slate-900">
                                                                    {addr.label ||
                                                                        "Dirección"}
                                                                </strong>
                                                                {Number(
                                                                    addr.is_default,
                                                                ) === 1 && (
                                                                    <span className="px-1.5 py-0.5 rounded bg-blue-100 text-[#004797] text-[10px] font-semibold">
                                                                        Predeterminada
                                                                    </span>
                                                                )}
                                                            </div>
                                                            <p className="text-slate-700 m-0 mt-0.5 break-words">
                                                                {
                                                                    addr.address_line
                                                                }
                                                                {addr.district
                                                                    ? ` · ${addr.district}`
                                                                    : ""}
                                                            </p>
                                                            {addr.reference && (
                                                                <small className="text-slate-500 block mt-0.5">
                                                                    Ref:{" "}
                                                                    {
                                                                        addr.reference
                                                                    }
                                                                </small>
                                                            )}
                                                        </div>
                                                        {canManageCustomers && (
                                                            <button
                                                                type="button"
                                                                onClick={() =>
                                                                    deleteAddress(
                                                                        addr.id,
                                                                    )
                                                                }
                                                                className="glass-icon-btn text-red-600 shrink-0"
                                                                title="Eliminar dirección"
                                                            >
                                                                <Trash2
                                                                    size={13}
                                                                />
                                                            </button>
                                                        )}
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    )}
                                </div>
                            </div>

                            {/* COLUMNA DERECHA: HISTORIAL DE PEDIDOS Y RESERVAS */}
                            <div className="lg:col-span-7 space-y-4">
                                {/* HISTORIAL DE PEDIDOS DEL CLIENTE */}
                                <div className="p-4 rounded-xl bg-white border border-slate-200 space-y-2.5">
                                    <div className="flex items-center justify-between gap-2">
                                        <strong className="text-slate-900 text-xs uppercase tracking-wider block">
                                            Últimos pedidos del cliente (
                                            {(row.recent_orders || []).length})
                                        </strong>
                                    </div>
                                    {(row.recent_orders || []).length === 0 ? (
                                        <p className="text-slate-500 m-0 py-4 text-center">
                                            Sin pedidos registrados para este
                                            cliente.
                                        </p>
                                    ) : (
                                        <div className="space-y-2 max-h-64 overflow-y-auto pr-1">
                                            {(row.recent_orders || []).map(
                                                (ord: any) => (
                                                    <div
                                                        key={ord.id}
                                                        className="p-3 rounded-lg border border-slate-200 bg-slate-50/80 flex flex-wrap items-center justify-between gap-3"
                                                    >
                                                        <div className="min-w-0 flex-1">
                                                            <div className="flex items-center gap-1.5 flex-wrap">
                                                                <strong className="text-[#004797] font-bold">
                                                                    {
                                                                        ord.order_number
                                                                    }
                                                                </strong>
                                                                <span className="text-slate-600">
                                                                    ·{" "}
                                                                    {
                                                                        ord.order_type
                                                                    }{" "}
                                                                    ·{" "}
                                                                    {display(
                                                                        ord.created_at,
                                                                        "created_at",
                                                                    )}
                                                                </span>
                                                            </div>
                                                            {ord.item_summary && (
                                                                <small className="block text-slate-600 mt-0.5">
                                                                    {
                                                                        ord.item_summary
                                                                    }
                                                                </small>
                                                            )}
                                                        </div>
                                                        <div className="flex items-center gap-2.5 shrink-0">
                                                            <AdminStatusBadge
                                                                value={
                                                                    ord.status
                                                                }
                                                                field="status"
                                                            />
                                                            <strong className="text-slate-900 font-bold tabular-nums">
                                                                {money(
                                                                    ord.total,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    )}
                                </div>

                                {/* HISTORIAL DE RESERVAS DEL CLIENTE */}
                                {(row.recent_reservations || []).length > 0 && (
                                    <div className="p-4 rounded-xl bg-white border border-slate-200 space-y-2.5">
                                        <strong className="text-slate-900 text-xs uppercase tracking-wider block">
                                            Historial de reservas (
                                            {
                                                (row.recent_reservations || [])
                                                    .length
                                            }
                                            )
                                        </strong>
                                        <div className="space-y-2 max-h-48 overflow-y-auto pr-1">
                                            {(
                                                row.recent_reservations || []
                                            ).map((res: any) => (
                                                <div
                                                    key={res.id}
                                                    className="p-3 rounded-lg border border-slate-200 bg-slate-50/80 flex flex-wrap items-center justify-between gap-2"
                                                >
                                                    <div>
                                                        <strong className="text-[#004797]">
                                                            {
                                                                res.reservation_code
                                                            }
                                                        </strong>{" "}
                                                        <span>
                                                            · {res.table_label}{" "}
                                                            ({res.guest_count}{" "}
                                                            personas) ·{" "}
                                                            {display(
                                                                res.reservation_at,
                                                                "reservation_at",
                                                            )}
                                                        </span>
                                                    </div>
                                                    <AdminStatusBadge
                                                        value={res.status}
                                                        field="status"
                                                    />
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>
                )}

                {/* VISTA ESPECIALIZADA 360° PARA PEDIDOS */}
                {isOrderView && (
                    <div className="space-y-4 text-xs">
                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <div className="p-3.5 rounded-xl bg-white border border-slate-200/90">
                                <span className="text-[11px] font-medium text-slate-500 block whitespace-nowrap">
                                    Canal / Mesa
                                </span>
                                <strong className="text-sm text-slate-900 font-bold mt-0.5 block">
                                    {row.order_type}
                                    {row.table_label
                                        ? ` · ${row.table_label}`
                                        : ""}
                                </strong>
                            </div>
                            <div className="p-3.5 rounded-xl bg-white border border-slate-200/90">
                                <span className="text-[11px] font-medium text-slate-500 block whitespace-nowrap">
                                    Medio de pago
                                </span>
                                <strong className="text-sm text-slate-900 font-bold mt-0.5 block">
                                    {row.payment_method || "Efectivo"}
                                </strong>
                            </div>
                            <div className="p-3.5 rounded-xl bg-white border border-slate-200/90">
                                <span className="text-[11px] font-medium text-slate-500 block whitespace-nowrap">
                                    Subtotal / Desc.
                                </span>
                                <strong className="text-sm text-slate-900 font-bold mt-0.5 block tabular-nums">
                                    {money(row.subtotal ?? row.total ?? 0)}
                                    {Number(row.discount) > 0
                                        ? ` (-${money(row.discount)})`
                                        : ""}
                                </strong>
                            </div>
                            <div className="p-3.5 rounded-xl bg-blue-50/80 border border-blue-200/90">
                                <span className="text-[11px] font-medium text-slate-600 block whitespace-nowrap">
                                    Total del pedido
                                </span>
                                <strong className="text-lg text-[#004797] font-extrabold mt-0.5 block tabular-nums">
                                    {money(row.total || 0)}
                                </strong>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
                            <div className="lg:col-span-5 p-4 rounded-xl bg-slate-50/90 border border-slate-200 space-y-3">
                                <div>
                                    <span className="text-[11px] text-slate-500 block">
                                        Cliente
                                    </span>
                                    <strong className="text-slate-900 font-semibold">
                                        {row.customer_name ||
                                            "Cliente en local"}
                                    </strong>
                                    {(row.customer_phone ||
                                        row.recipient_phone) && (
                                        <span className="block text-slate-600 mt-0.5">
                                            Tel:{" "}
                                            {row.recipient_phone ||
                                                row.customer_phone}
                                        </span>
                                    )}
                                </div>
                                <div>
                                    <span className="text-[11px] text-slate-500 block">
                                        Fecha y hora de registro
                                    </span>
                                    <strong className="text-slate-900 font-semibold">
                                        {display(row.created_at, "created_at")}
                                    </strong>
                                </div>
                                {row.address_line && (
                                    <div className="pt-2 border-t border-slate-200">
                                        <span className="text-[11px] text-slate-500 block">
                                            Dirección de reparto
                                        </span>
                                        <strong className="text-slate-900 font-semibold">
                                            {row.address_line}
                                            {row.zone ? ` (${row.zone})` : ""}
                                        </strong>
                                        {Number(row.delivery_fee) > 0 && (
                                            <span className="block mt-0.5 text-[#004797] font-semibold">
                                                Envío: {money(row.delivery_fee)}
                                            </span>
                                        )}
                                    </div>
                                )}
                                {row.notes && (
                                    <div className="pt-2 border-t border-slate-200">
                                        <span className="text-[11px] text-slate-500 block">
                                            Notas / Observaciones
                                        </span>
                                        <p className="text-slate-800 m-0 mt-0.5">
                                            {row.notes}
                                        </p>
                                    </div>
                                )}
                            </div>

                            <div className="lg:col-span-7 p-4 rounded-xl bg-white border border-slate-200 space-y-2.5">
                                <strong className="text-slate-900 text-xs uppercase tracking-wider block">
                                    Platos e ítems del pedido
                                </strong>
                                {(row.items || []).length > 0 ? (
                                    <div className="divide-y divide-slate-200">
                                        {(row.items || []).map(
                                            (item: any, idx: number) => (
                                                <div
                                                    key={item.id || idx}
                                                    className="py-2.5 flex items-center justify-between gap-3"
                                                >
                                                    <div>
                                                        <strong className="text-slate-900">
                                                            {item.quantity}x{" "}
                                                            {item.product_name}
                                                        </strong>
                                                        {item.selected_options
                                                            ?.length > 0 && (
                                                            <small className="block text-slate-500">
                                                                Opciones:{" "}
                                                                {item.selected_options
                                                                    .map(
                                                                        (
                                                                            o: any,
                                                                        ) =>
                                                                            `${o.group_name ? o.group_name + ": " : ""}${o.option_name}`,
                                                                    )
                                                                    .join(", ")}
                                                            </small>
                                                        )}
                                                    </div>
                                                    <div className="text-right whitespace-nowrap tabular-nums">
                                                        <span className="text-slate-500 mr-2.5">
                                                            {money(
                                                                item.unit_price,
                                                            )}{" "}
                                                            c/u
                                                        </span>
                                                        <strong className="text-slate-900 font-bold">
                                                            {money(
                                                                item.line_total ??
                                                                    Number(
                                                                        item.quantity,
                                                                    ) *
                                                                        Number(
                                                                            item.unit_price,
                                                                        ),
                                                            )}
                                                        </strong>
                                                    </div>
                                                </div>
                                            ),
                                        )}
                                    </div>
                                ) : (
                                    <p className="text-slate-600 m-0">
                                        {row.item_summary ||
                                            "Sin desglose de ítems disponible."}
                                    </p>
                                )}
                            </div>
                        </div>
                    </div>
                )}

                {/* VISTA ESPECIALIZADA 360° PARA CARTA / PRODUCTOS */}
                {section === "carta" && (
                    <div className="space-y-3 text-xs">
                        {row.image_url && (
                            <div className="flex items-center gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200">
                                <img
                                    src={row.image_url}
                                    alt={row.name}
                                    className="w-20 h-20 rounded-xl object-cover border border-slate-200"
                                />
                                <div>
                                    <strong className="text-sm text-slate-900 block">
                                        {row.code ? `${row.code} · ` : ""}
                                        {row.name}
                                    </strong>
                                    <span className="text-[#004797] font-bold text-sm">
                                        {money(row.price)}
                                    </span>
                                    <p className="text-slate-600 m-0 mt-1">
                                        {row.description}
                                    </p>
                                </div>
                            </div>
                        )}
                        {(row.ingredients || []).length > 0 && (
                            <div className="p-3 rounded-xl bg-white border border-slate-200">
                                <strong className="block mb-1.5 text-slate-900 uppercase tracking-wider">
                                    Receta e insumos ({row.ingredients.length})
                                </strong>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                                    {row.ingredients.map(
                                        (ing: any, i: number) => (
                                            <div
                                                key={i}
                                                className="p-2 rounded bg-slate-50 border border-slate-200 flex justify-between"
                                            >
                                                <span>
                                                    {ing.name ||
                                                        `Insumo #${ing.ingredient_id}`}
                                                </span>
                                                <strong>
                                                    {ing.quantity}{" "}
                                                    {ing.unit || ""}
                                                </strong>
                                            </div>
                                        ),
                                    )}
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {/* VISTA ESPECIALIZADA 360° PARA PROVEEDORES Y ÓRDENES DE COMPRA */}
                {section === "compras" && isPurchaseOrder && (
                    <div className="space-y-3 text-xs">
                        <div className="p-3.5 rounded-xl bg-white border border-slate-200 space-y-2">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <strong className="text-slate-900 uppercase tracking-wider">
                                    Insumos solicitados en {row.order_number} (
                                    {(row.items || []).length})
                                </strong>
                                <div className="flex items-center gap-1.5">
                                    {canManagePurchases &&
                                        row.status === "draft" && (
                                            <button
                                                type="button"
                                                className="glass-btn glass-btn-sm"
                                                onClick={() =>
                                                    router.post(
                                                        "/admin/acciones/purchasing",
                                                        {
                                                            action: "order.mark_sent",
                                                            id: row.id,
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                            onSuccess: close,
                                                        },
                                                    )
                                                }
                                            >
                                                Enviar OC al proveedor
                                            </button>
                                        )}
                                    {canManagePurchases &&
                                        [
                                            "draft",
                                            "sent",
                                            "partially_received",
                                        ].includes(row.status) && (
                                            <button
                                                type="button"
                                                className="glass-btn glass-btn-primary glass-btn-sm"
                                                onClick={() =>
                                                    router.post(
                                                        "/admin/acciones/purchasing",
                                                        {
                                                            action: "order.receive",
                                                            id: row.id,
                                                            items: (
                                                                row.items || []
                                                            ).map(
                                                                (it: any) => ({
                                                                    item_id:
                                                                        it.id,
                                                                    receive_qty:
                                                                        Math.max(
                                                                            0,
                                                                            Number(
                                                                                it.ordered_quantity,
                                                                            ) -
                                                                                Number(
                                                                                    it.received_quantity ||
                                                                                        0,
                                                                                ),
                                                                        ),
                                                                    unit_cost:
                                                                        it.unit_cost,
                                                                }),
                                                            ),
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                            onSuccess: close,
                                                        },
                                                    )
                                                }
                                            >
                                                Recibir stock en almacén
                                            </button>
                                        )}
                                </div>
                            </div>
                            {(row.items || []).length === 0 ? (
                                <p className="text-slate-600 m-0">
                                    {row.item_summary ||
                                        "Sin desglose de insumos disponible."}
                                </p>
                            ) : (
                                <div className="divide-y divide-slate-100">
                                    {(row.items || []).map(
                                        (it: any, idx: number) => (
                                            <div
                                                key={it.id || idx}
                                                className="py-2 flex items-center justify-between gap-2"
                                            >
                                                <div>
                                                    <strong className="text-slate-900">
                                                        {it.ingredient_name ||
                                                            `Insumo #${it.ingredient_id}`}
                                                    </strong>
                                                    <small className="block text-slate-500">
                                                        Pedido:{" "}
                                                        {it.ordered_quantity}{" "}
                                                        {it.unit || ""} ·
                                                        Recibido:{" "}
                                                        {it.received_quantity ||
                                                            0}{" "}
                                                        {it.unit || ""}
                                                    </small>
                                                </div>
                                                <div className="text-right">
                                                    <span className="text-slate-500 mr-2">
                                                        {money(it.unit_cost)}{" "}
                                                        c/u
                                                    </span>
                                                    <strong className="text-slate-900">
                                                        {money(
                                                            it.line_total ??
                                                                Number(
                                                                    it.ordered_quantity,
                                                                ) *
                                                                    Number(
                                                                        it.unit_cost,
                                                                    ),
                                                        )}
                                                    </strong>
                                                </div>
                                            </div>
                                        ),
                                    )}
                                </div>
                            )}
                        </div>
                    </div>
                )}

                {section === "compras" && !isPurchaseOrder && (
                    <div className="space-y-3 text-xs">
                        <div className="p-3.5 rounded-xl bg-white border border-slate-200 space-y-2">
                            <strong className="block text-slate-900 uppercase tracking-wider">
                                Órdenes de compra de este proveedor (
                                {supplierOrders.length})
                            </strong>
                            {supplierOrders.length === 0 ? (
                                <p className="text-slate-500 m-0">
                                    Aún no hay órdenes de compra emitidas para
                                    este proveedor.
                                </p>
                            ) : (
                                <div className="space-y-2 max-h-56 overflow-y-auto">
                                    {supplierOrders.map((po: any) => (
                                        <div
                                            key={po.id}
                                            className="p-2.5 rounded-lg bg-slate-50 border border-slate-200 flex flex-wrap items-center justify-between gap-2"
                                        >
                                            <div>
                                                <strong className="text-[#004797]">
                                                    {po.order_number}
                                                </strong>{" "}
                                                <span>
                                                    · {money(po.total)} ·{" "}
                                                    {display(
                                                        po.created_at,
                                                        "created_at",
                                                    )}
                                                </span>
                                                {po.item_summary && (
                                                    <small className="block text-slate-600">
                                                        {po.item_summary}
                                                    </small>
                                                )}
                                            </div>
                                            <div className="flex items-center gap-1.5">
                                                <AdminStatusBadge
                                                    value={po.status}
                                                    field="status"
                                                />
                                                {canManagePurchases &&
                                                    po.status === "draft" && (
                                                        <button
                                                            type="button"
                                                            className="glass-btn glass-btn-sm"
                                                            onClick={() =>
                                                                router.post(
                                                                    "/admin/acciones/purchasing",
                                                                    {
                                                                        action: "order.mark_sent",
                                                                        id: po.id,
                                                                    },
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            Enviar OC
                                                        </button>
                                                    )}
                                                {canManagePurchases &&
                                                    [
                                                        "draft",
                                                        "sent",
                                                        "partially_received",
                                                    ].includes(po.status) && (
                                                        <button
                                                            type="button"
                                                            className="glass-btn glass-btn-primary glass-btn-sm"
                                                            onClick={() =>
                                                                router.post(
                                                                    "/admin/acciones/purchasing",
                                                                    {
                                                                        action: "order.receive",
                                                                        id: po.id,
                                                                        items: (
                                                                            po.items ||
                                                                            []
                                                                        ).map(
                                                                            (
                                                                                it: any,
                                                                            ) => ({
                                                                                item_id:
                                                                                    it.id,
                                                                                receive_qty:
                                                                                    Math.max(
                                                                                        0,
                                                                                        Number(
                                                                                            it.ordered_quantity,
                                                                                        ) -
                                                                                            Number(
                                                                                                it.received_quantity ||
                                                                                                    0,
                                                                                            ),
                                                                                    ),
                                                                                unit_cost:
                                                                                    it.unit_cost,
                                                                            }),
                                                                        ),
                                                                    },
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            Recibir stock
                                                        </button>
                                                    )}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>
                )}

                {/* GRILLA DE ATRIBUTOS (solo cuando no es vista especializada de Pedido o Cliente) */}
                {section !== "clientes" &&
                    !isOrderView &&
                    scalarEntries.length > 0 && (
                        <div className="p-3.5 rounded-xl bg-slate-50/90 border border-slate-200 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 text-xs">
                            {scalarEntries.map(([key, value]) => (
                                <div key={key} className="min-w-0">
                                    <span className="text-[11px] text-slate-500 block">
                                        {columnLabels[key] ||
                                            adminText(key, key, section)}
                                    </span>
                                    <strong className="text-slate-900 break-words">
                                        {display(value, key, section)}
                                    </strong>
                                </div>
                            ))}
                        </div>
                    )}

                {row.details_json && (
                    <div className="p-3 rounded-xl bg-slate-900 text-slate-100 text-xs font-mono overflow-x-auto">
                        <strong className="block text-[11px] text-blue-300 mb-1">
                            Detalles técnicos de auditoría (JSON):
                        </strong>
                        <pre className="m-0 whitespace-pre-wrap">
                            {typeof row.details_json === "string"
                                ? row.details_json
                                : JSON.stringify(row.details_json, null, 2)}
                        </pre>
                    </div>
                )}

                <div className="glass-editor-actions">
                    <button type="button" onClick={close} className="glass-btn">
                        Cerrar ficha
                    </button>
                    {onEdit && (
                        <button
                            type="button"
                            onClick={() => {
                                close();
                                onEdit(row);
                            }}
                            className="glass-btn glass-btn-primary inline-flex items-center gap-1.5"
                        >
                            <Pencil size={14} aria-hidden="true" />
                            <span>Editar / Gestionar registro</span>
                        </button>
                    )}
                </div>
            </div>
        </dialog>
    );
}
