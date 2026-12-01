import React, { useEffect, useMemo, useState } from "react";
import StatusBadge from "./StatusBadge";
import Toast from "./Toast";
import Button from "./Button";
import {
    Clock3,
    PanelsTopLeft,
    Plus,
    RefreshCw,
    Settings2,
    SlidersHorizontal,
    UsersRound,
    X,
} from "./Icons";

const TIME_ZONE = "America/Lima";

interface ReservationSummary {
    is_today?: boolean;
    customer_name?: string;
    guest_count?: number;
    reservation_at?: string;
    reservation_code?: string;
}

interface ReservationTable {
    id: number | string;
    label: string;
    capacity: number;
    zone?: string;
    join_group?: string | null;
    is_active: boolean;
    is_online_reservable: boolean;
    operational_status: string;
    effective_status: string;
    next_reservation?: ReservationSummary | null;
    active_session?: { id: number | string } | null;
}

interface ReservationConfiguration {
    advance_amount: number | string;
    tolerance_minutes: number;
    hold_duration_minutes: number;
    cleaning_minutes: number;
    cancellation_deadline_hours: number;
    max_advance_days: number;
    reservations_enabled: boolean;
}

interface ReservationTablesResponse {
    ok?: boolean;
    tables?: ReservationTable[];
    config?: ReservationConfiguration;
    configuration?: ReservationConfiguration;
    message?: string;
}

interface AdminReservationTablesProps {
    tables?: ReservationTable[];
    canManage?: boolean;
}

function formatReservationTime(
    value: string | null | undefined,
    isToday = true,
): string {
    if (!value) return "";
    const raw = String(value);
    const date = new Date(
        raw.includes("T") ? raw : `${raw.replace(" ", "T")}Z`,
    );
    if (Number.isNaN(date.getTime())) return "";

    if (!isToday) {
        return new Intl.DateTimeFormat("es-PE", {
            timeZone: TIME_ZONE,
            day: "numeric",
            month: "short",
            hour: "2-digit",
            minute: "2-digit",
            hour12: true,
        }).format(date);
    }

    return new Intl.DateTimeFormat("es-PE", {
        timeZone: TIME_ZONE,
        hour: "2-digit",
        minute: "2-digit",
        hour12: true,
    }).format(date);
}

export default function AdminReservationTables({
    tables: initialTables = [],
    canManage = false,
}: AdminReservationTablesProps) {
    const [tables, setTables] = useState<ReservationTable[]>(initialTables);
    const [loading, setLoading] = useState(false);
    const [activeTab, setActiveTab] = useState<"grid" | "config">("grid");
    const [config, setConfig] = useState<ReservationConfiguration | null>(null);
    const [configLoading, setConfigLoading] = useState(false);
    const [configSaving, setConfigSaving] = useState(false);
    const [toast, setToast] = useState<{
        message: string;
        type: "success" | "error";
    } | null>(null);

    const [editingTable, setEditingTable] = useState<ReservationTable | null>(
        null,
    );
    const [tableSaving, setTableSaving] = useState(false);

    const [creatingTable, setCreatingTable] = useState(false);
    const [newTable, setNewTable] = useState({
        label: "",
        capacity: 4,
        zone: "Salón principal",
        join_group: "",
    });

    const csrfToken = () =>
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute("content") || "";

    const showToast = (
        message: string,
        type: "success" | "error" = "success",
    ) => {
        setToast({ message, type });
        setTimeout(() => setToast(null), 4000);
    };

    const fetchTables = async () => {
        setLoading(true);
        try {
            const res = await fetch("/api/admin/reservas/mesas", {
                headers: { Accept: "application/json" },
            });
            const data = (await res.json()) as ReservationTablesResponse;
            if (data.ok && Array.isArray(data.tables)) {
                setTables(data.tables);
            }
        } catch (err) {
            console.error("Error fetching tables", err);
        } finally {
            setLoading(false);
        }
    };

    const fetchConfig = async () => {
        setConfigLoading(true);
        try {
            const res = await fetch("/api/admin/reservas/configuracion", {
                headers: { Accept: "application/json" },
            });
            const data = (await res.json()) as ReservationTablesResponse;
            const resolvedConfig = data.config ?? data.configuration;
            if (data.ok && resolvedConfig) {
                setConfig(resolvedConfig);
            }
        } catch (err) {
            console.error("Error fetching config", err);
        } finally {
            setConfigLoading(false);
        }
    };

    useEffect(() => {
        fetchTables();
        fetchConfig();
    }, []);

    const metrics = useMemo(() => {
        const totalTables = tables.length;
        const totalPax = tables.reduce(
            (sum, t) => sum + (Number(t.capacity) || 0),
            0,
        );
        const availableTables = tables.filter(
            (t) =>
                t.is_active &&
                t.effective_status === "available" &&
                !t.next_reservation,
        ).length;
        const occupiedTables = tables.filter(
            (t) => t.effective_status === "occupied",
        ).length;
        const reservedTables = tables.filter(
            (t) =>
                t.effective_status === "reserved" ||
                (t.is_active && Boolean(t.next_reservation)),
        ).length;
        const cleaningTables = tables.filter(
            (t) => t.effective_status === "cleaning",
        ).length;

        return {
            totalTables,
            totalPax,
            availableTables,
            occupiedTables,
            reservedTables,
            cleaningTables,
        };
    }, [tables]);

    const handleSaveConfig = async (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (!config) return;
        setConfigSaving(true);
        try {
            const res = await fetch("/api/admin/reservas/configuracion", {
                method: "PUT",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrfToken(),
                },
                body: JSON.stringify(config),
            });
            const data = (await res.json()) as ReservationTablesResponse;
            if (data.ok) {
                showToast("Parámetros de reserva guardados correctamente.");
            } else {
                showToast(
                    data.message || "Error al guardar configuración",
                    "error",
                );
            }
        } catch {
            showToast("Error de red al actualizar parámetros", "error");
        } finally {
            setConfigSaving(false);
        }
    };

    const handleUpdateTable = async (
        tableId: ReservationTable["id"],
        changes: Partial<ReservationTable>,
    ) => {
        setTableSaving(true);
        try {
            const res = await fetch(`/api/admin/reservas/mesas/${tableId}`, {
                method: "PATCH",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrfToken(),
                },
                body: JSON.stringify(changes),
            });
            const data = (await res.json()) as ReservationTablesResponse;
            if (data.ok) {
                showToast("Mesa actualizada correctamente.");
                setEditingTable(null);
                await fetchTables();
            } else {
                showToast(data.message || "Error al actualizar mesa", "error");
            }
        } catch {
            showToast("Error de red al actualizar mesa", "error");
        } finally {
            setTableSaving(false);
        }
    };

    const handleCreateTable = async (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        setTableSaving(true);
        try {
            const res = await fetch("/api/admin/reservas/mesas", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrfToken(),
                },
                body: JSON.stringify(newTable),
            });
            const data = (await res.json()) as ReservationTablesResponse;
            if (data.ok) {
                showToast(data.message || "Mesa creada correctamente.");
                setCreatingTable(false);
                setNewTable({
                    label: "",
                    capacity: 4,
                    zone: "Salón principal",
                    join_group: "",
                });
                await fetchTables();
            } else {
                showToast(data.message || "Error al crear mesa", "error");
            }
        } catch {
            showToast("Error al procesar la creación de mesa", "error");
        } finally {
            setTableSaving(false);
        }
    };

    const getStatusBadge = (table: ReservationTable) => {
        if (!table.is_active || table.effective_status === "disabled") {
            return {
                label: "Inactiva",
                bg: "rgba(100, 116, 139, 0.12)",
                text: "#64748b",
                dot: "#94a3b8",
            };
        }
        if (table.effective_status === "maintenance") {
            return {
                label: "Mantenimiento",
                bg: "rgba(239, 68, 68, 0.12)",
                text: "#b91c1c",
                dot: "#ef4444",
            };
        }
        if (table.effective_status === "occupied") {
            return {
                label: "En atención",
                bg: "rgba(0, 71, 151, 0.12)",
                text: "#004797",
                dot: "#004797",
            };
        }
        if (table.effective_status === "cleaning") {
            return {
                label: "Por limpiar",
                bg: "rgba(147, 51, 234, 0.12)",
                text: "#7e22ce",
                dot: "#a855f7",
            };
        }
        if (table.effective_status === "reserved") {
            return {
                label: "Reservada",
                bg: "rgba(217, 119, 6, 0.15)",
                text: "#b45309",
                dot: "#f59e0b",
            };
        }
        if (table.next_reservation) {
            if (table.next_reservation.is_today) {
                return {
                    label: "Próx. reserva",
                    bg: "rgba(14, 116, 144, 0.12)",
                    text: "#0e7490",
                    dot: "#06b6d4",
                };
            }
            return {
                label: "Libre hoy",
                bg: "rgba(22, 163, 74, 0.12)",
                text: "#15803d",
                dot: "#22c55e",
            };
        }
        return {
            label: "Libre",
            bg: "rgba(22, 163, 74, 0.12)",
            text: "#15803d",
            dot: "#22c55e",
        };
    };

    return (
        <section className="glass-panel glass-panel-pad mb-6">
            {/* Cabecera del Salón */}
            <div className="flex flex-wrap items-center justify-between gap-4 pb-4 border-b border-blue-900/10">
                <div className="flex items-start sm:items-center gap-3 min-w-0">
                    <span className="glass-metric-icon shrink-0">
                        <PanelsTopLeft size={20} />
                    </span>
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <h3 className="text-base font-extrabold text-slate-900 tracking-tight m-0">
                                Salón Principal
                            </h3>
                            <span className="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-[#004797]/10 text-[#004797]">
                                {metrics.totalTables} Mesas · {metrics.totalPax}{" "}
                                Pax
                            </span>
                            <span className="inline-flex items-center gap-1.5 text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-emerald-600/10 text-emerald-700">
                                <span
                                    className="h-1.5 w-1.5 rounded-full bg-emerald-600"
                                    aria-hidden="true"
                                />
                                {metrics.availableTables} libres
                            </span>
                            {metrics.reservedTables > 0 && (
                                <span className="inline-flex items-center gap-1.5 text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-amber-600/10 text-amber-700">
                                    <span
                                        className="h-1.5 w-1.5 rounded-full bg-amber-600"
                                        aria-hidden="true"
                                    />
                                    {metrics.reservedTables} con reserva
                                </span>
                            )}
                            {metrics.occupiedTables > 0 && (
                                <span className="inline-flex items-center gap-1.5 text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-[#004797]/10 text-[#004797]">
                                    <span
                                        className="h-1.5 w-1.5 rounded-full bg-[#004797]"
                                        aria-hidden="true"
                                    />
                                    {metrics.occupiedTables} en salón
                                </span>
                            )}
                            {metrics.cleaningTables > 0 && (
                                <span className="inline-flex items-center gap-1.5 text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-purple-600/10 text-purple-700">
                                    <span
                                        className="h-1.5 w-1.5 rounded-full bg-purple-600"
                                        aria-hidden="true"
                                    />
                                    {metrics.cleaningTables} por limpiar
                                </span>
                            )}
                        </div>
                        <p className="text-xs text-slate-500 mt-1 mb-0">
                            Capacidad de mesas, reservas asignadas y políticas
                            de atención.
                        </p>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <div className="inline-flex rounded-xl bg-[#004797]/6 p-1 border border-[#004797]/10">
                        <Button
                            variant={
                                activeTab === "grid" ? "primary" : "secondary"
                            }
                            size="sm"
                            onClick={() => setActiveTab("grid")}
                        >
                            <PanelsTopLeft size={14} />
                            <span>Mesas</span>
                        </Button>
                        <Button
                            variant={
                                activeTab === "config" ? "primary" : "secondary"
                            }
                            size="sm"
                            onClick={() => setActiveTab("config")}
                        >
                            <SlidersHorizontal size={14} />
                            <span>Políticas</span>
                        </Button>
                    </div>

                    <button
                        type="button"
                        onClick={fetchTables}
                        disabled={loading}
                        aria-label="Actualizar estado de mesas"
                        title="Actualizar mesas"
                        className="glass-icon-btn"
                    >
                        <RefreshCw
                            size={14}
                            className={loading ? "animate-spin" : ""}
                        />
                    </button>

                    {canManage && activeTab === "grid" && (
                        <button
                            type="button"
                            onClick={() => setCreatingTable(true)}
                            className="glass-btn glass-btn-sm glass-btn-primary"
                        >
                            <Plus size={14} />
                            <span>Nueva Mesa</span>
                        </button>
                    )}
                </div>
            </div>

            {toast && <Toast message={toast.message} type={toast.type} />}

            {/* VISTA 1: CUADRÍCULA DE MESAS */}
            {activeTab === "grid" && (
                <div className="mt-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3.5">
                    {tables.map((table) => {
                        const badge = getStatusBadge(table);
                        return (
                            <article
                                key={table.id}
                                className={`flex flex-col justify-between rounded-2xl p-4 border transition-all ${
                                    table.is_active
                                        ? "bg-white/85 border-[#004797]/12 shadow-xs"
                                        : "bg-slate-50/75 border-slate-300/60 opacity-75"
                                }`}
                            >
                                <div>
                                    <div className="flex items-center justify-between gap-2 mb-2.5">
                                        <div className="flex items-center gap-2 min-w-0">
                                            <h4
                                                className="text-[15px] font-extrabold text-slate-900 m-0 truncate"
                                                title={table.label}
                                            >
                                                {table.label}
                                            </h4>
                                            <StatusBadge badge={badge} />
                                        </div>

                                        <span className="inline-flex items-center gap-1 rounded-md bg-[#004797]/6 px-2 py-0.5 text-[11px] font-bold text-[#004797] whitespace-nowrap shrink-0">
                                            <UsersRound size={12} />
                                            <span>{table.capacity} pax</span>
                                        </span>
                                    </div>

                                    <div className="min-h-[38px] mb-2.5">
                                        {table.next_reservation ? (
                                            <div
                                                className={`rounded-lg border px-2.5 py-2 text-xs ${
                                                    table.next_reservation
                                                        .is_today !== false
                                                        ? "bg-amber-500/8 border-amber-500/25 text-amber-900"
                                                        : "bg-[#004797]/5 border-[#004797]/15 text-blue-950"
                                                }`}
                                            >
                                                <div className="flex items-center justify-between gap-1">
                                                    <strong className="truncate">
                                                        {
                                                            table
                                                                .next_reservation
                                                                .customer_name
                                                        }
                                                    </strong>
                                                    <span className="font-semibold shrink-0">
                                                        {
                                                            table
                                                                .next_reservation
                                                                .guest_count
                                                        }{" "}
                                                        pax
                                                    </span>
                                                </div>
                                                <div className="flex items-center justify-between gap-1 mt-1 text-[11px] opacity-90">
                                                    <span className="flex items-center gap-1 font-semibold">
                                                        <Clock3 size={11} />
                                                        {formatReservationTime(
                                                            table
                                                                .next_reservation
                                                                .reservation_at,
                                                            table
                                                                .next_reservation
                                                                .is_today,
                                                        )}
                                                    </span>
                                                    {table.next_reservation
                                                        .reservation_code && (
                                                        <span className="font-mono text-[10px] px-1.5 py-0.5 rounded bg-white/70">
                                                            {
                                                                table
                                                                    .next_reservation
                                                                    .reservation_code
                                                            }
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        ) : table.active_session ? (
                                            <div className="rounded-lg border border-[#004797]/15 bg-[#004797]/6 px-2.5 py-2 text-xs text-[#004797]">
                                                <div className="flex items-center justify-between">
                                                    <strong>
                                                        Mesa en atención
                                                    </strong>
                                                    <span className="font-mono text-[10px] bg-blue-100/70 px-1.5 py-0.5 rounded">
                                                        #
                                                        {String(
                                                            table.active_session
                                                                .id,
                                                        ).slice(0, 6)}
                                                    </span>
                                                </div>
                                            </div>
                                        ) : (
                                            <div className="flex items-center gap-1.5 py-1.5 text-xs text-slate-400">
                                                <span className="h-1.5 w-1.5 rounded-full bg-slate-300" />
                                                <span>
                                                    {table.is_active
                                                        ? "Disponible para asignación"
                                                        : "Mesa inactiva"}
                                                </span>
                                            </div>
                                        )}
                                    </div>
                                </div>

                                {canManage && (
                                    <div className="pt-2.5 border-t border-slate-200/70 flex items-center justify-between gap-1.5">
                                        <div className="flex items-center gap-1.5">
                                            <button
                                                type="button"
                                                title={
                                                    table.is_online_reservable
                                                        ? "Mesa habilitada para reservas web"
                                                        : "Solo atención presencial"
                                                }
                                                onClick={() =>
                                                    handleUpdateTable(
                                                        table.id,
                                                        {
                                                            is_online_reservable:
                                                                !table.is_online_reservable,
                                                        },
                                                    )
                                                }
                                                className={`text-[11px] font-semibold px-2 py-1 rounded-md border transition-colors cursor-pointer ${
                                                    table.is_online_reservable
                                                        ? "border-[#004797]/20 bg-[#004797]/5 text-[#004797] hover:bg-[#004797]/10"
                                                        : "border-orange-200 bg-orange-50 text-orange-700 hover:bg-orange-100"
                                                }`}
                                            >
                                                {table.is_online_reservable
                                                    ? "Web"
                                                    : "Solo Local"}
                                            </button>

                                            <button
                                                type="button"
                                                title={
                                                    table.is_active
                                                        ? "Pausar mesa"
                                                        : "Activar mesa"
                                                }
                                                onClick={() =>
                                                    handleUpdateTable(
                                                        table.id,
                                                        {
                                                            is_active:
                                                                !table.is_active,
                                                        },
                                                    )
                                                }
                                                className={`text-[11px] font-semibold px-2 py-1 rounded-md border transition-colors cursor-pointer ${
                                                    table.is_active
                                                        ? "border-slate-200 bg-slate-50 text-slate-600 hover:bg-slate-100"
                                                        : "border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100"
                                                }`}
                                            >
                                                {table.is_active
                                                    ? "Pausar"
                                                    : "Activar"}
                                            </button>
                                        </div>

                                        <button
                                            type="button"
                                            onClick={() =>
                                                setEditingTable({ ...table })
                                            }
                                            title="Configurar capacidad y parámetros"
                                            className="inline-flex items-center gap-1 text-[11px] font-semibold px-2.5 py-1 rounded-md bg-[#004797]/8 text-[#004797] hover:bg-[#004797] hover:text-white transition-colors cursor-pointer"
                                        >
                                            <Settings2 size={12} />
                                            <span>Editar</span>
                                        </button>
                                    </div>
                                )}
                            </article>
                        );
                    })}
                </div>
            )}

            {/* VISTA 2: CONFIGURACIÓN Y POLÍTICAS DEL SISTEMA */}
            {activeTab === "config" && (
                <div className="mt-4">
                    {configLoading ? (
                        <div className="py-12 text-center text-slate-500">
                            <RefreshCw
                                size={22}
                                className="animate-spin mx-auto mb-2 text-[#004797]"
                            />
                            <span className="text-xs">
                                Cargando parámetros de configuración...
                            </span>
                        </div>
                    ) : config ? (
                        <form
                            onSubmit={handleSaveConfig}
                            className="rounded-2xl bg-white/80 p-5 border border-[#004797]/12 space-y-5"
                        >
                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                <label className="glass-field">
                                    Anticipo por Mesa (S/)
                                    <input
                                        type="number"
                                        step="0.50"
                                        min="0"
                                        max="500"
                                        required
                                        className="glass-input"
                                        value={config.advance_amount}
                                        onChange={(e) =>
                                            setConfig({
                                                ...config,
                                                advance_amount: e.target.value,
                                            })
                                        }
                                    />
                                    <small className="block text-[11px] text-slate-500 mt-1 font-normal">
                                        Monto cobrado por cada mesa reservada
                                        (aplicable al consumo).
                                    </small>
                                </label>

                                <label className="glass-field">
                                    Tolerancia Máxima (minutos)
                                    <input
                                        type="number"
                                        min="5"
                                        max="60"
                                        required
                                        className="glass-input"
                                        value={config.tolerance_minutes}
                                        onChange={(e) =>
                                            setConfig({
                                                ...config,
                                                tolerance_minutes: Number(
                                                    e.target.value,
                                                ),
                                            })
                                        }
                                    />
                                    <small className="block text-[11px] text-slate-500 mt-1 font-normal">
                                        Superado este tiempo, la reserva pasa a
                                        inasistencia (NO_SHOW).
                                    </small>
                                </label>

                                <label className="glass-field">
                                    Tiempo de Bloqueo de Pago (minutos)
                                    <input
                                        type="number"
                                        min="3"
                                        max="30"
                                        required
                                        className="glass-input"
                                        value={config.hold_duration_minutes}
                                        onChange={(e) =>
                                            setConfig({
                                                ...config,
                                                hold_duration_minutes: Number(
                                                    e.target.value,
                                                ),
                                            })
                                        }
                                    />
                                    <small className="block text-[11px] text-slate-500 mt-1 font-normal">
                                        Minutos para abonar el anticipo antes de
                                        liberar la mesa.
                                    </small>
                                </label>

                                <label className="glass-field">
                                    Margen de Limpieza (minutos)
                                    <input
                                        type="number"
                                        min="0"
                                        max="60"
                                        required
                                        className="glass-input"
                                        value={config.cleaning_minutes}
                                        onChange={(e) =>
                                            setConfig({
                                                ...config,
                                                cleaning_minutes: Number(
                                                    e.target.value,
                                                ),
                                            })
                                        }
                                    />
                                    <small className="block text-[11px] text-slate-500 mt-1 font-normal">
                                        Tiempo entre el fin de una reserva y la
                                        siguiente.
                                    </small>
                                </label>

                                <label className="glass-field">
                                    Cancelación c/ Reembolso (horas)
                                    <input
                                        type="number"
                                        min="0"
                                        max="48"
                                        required
                                        className="glass-input"
                                        value={
                                            config.cancellation_deadline_hours
                                        }
                                        onChange={(e) =>
                                            setConfig({
                                                ...config,
                                                cancellation_deadline_hours:
                                                    Number(e.target.value),
                                            })
                                        }
                                    />
                                    <small className="block text-[11px] text-slate-500 mt-1 font-normal">
                                        Horas previas requeridas para devolución
                                        del anticipo.
                                    </small>
                                </label>

                                <label className="glass-field">
                                    Antelación Máxima (días)
                                    <input
                                        type="number"
                                        min="1"
                                        max="90"
                                        required
                                        className="glass-input"
                                        value={config.max_advance_days}
                                        onChange={(e) =>
                                            setConfig({
                                                ...config,
                                                max_advance_days: Number(
                                                    e.target.value,
                                                ),
                                            })
                                        }
                                    />
                                    <small className="block text-[11px] text-slate-500 mt-1 font-normal">
                                        Ventana de días hacia adelante
                                        disponibles en web.
                                    </small>
                                </label>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-3 p-3.5 bg-slate-50/90 rounded-xl border border-slate-200">
                                <div>
                                    <strong className="text-xs font-bold text-slate-900 block">
                                        Habilitar Sistema de Reservas Online
                                    </strong>
                                    <p className="text-[11px] text-slate-500 m-0">
                                        Al desactivar, los clientes verán que
                                        las reservas están temporalmente
                                        cerradas.
                                    </p>
                                </div>
                                <label className="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-[#004797]">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(
                                            config.reservations_enabled,
                                        )}
                                        onChange={(e) =>
                                            setConfig({
                                                ...config,
                                                reservations_enabled:
                                                    e.target.checked,
                                            })
                                        }
                                        className="h-4 w-4 rounded accent-[#004797]"
                                    />
                                    <span>
                                        {config.reservations_enabled
                                            ? "Habilitado"
                                            : "Cerrado"}
                                    </span>
                                </label>
                            </div>

                            <div className="flex justify-end">
                                <button
                                    type="submit"
                                    disabled={configSaving}
                                    className="glass-btn glass-btn-primary"
                                >
                                    {configSaving
                                        ? "Guardando..."
                                        : "Guardar Políticas"}
                                </button>
                            </div>
                        </form>
                    ) : null}
                </div>
            )}

            {/* MODAL: EDITAR MESA */}
            {editingTable && (
                <dialog
                    open
                    className="glass-modal-backdrop"
                    aria-modal="true"
                    aria-labelledby="edit-table-title"
                >
                    <button
                        type="button"
                        className="glass-modal-dismiss"
                        aria-label="Cerrar edición de mesa"
                        onClick={() => setEditingTable(null)}
                    />
                    <div className="glass-editor glass-modal-dialog">
                        <header className="glass-editor-head">
                            <div>
                                <span className="glass-eyebrow">
                                    SALÓN PRINCIPAL
                                </span>
                                <h2 id="edit-table-title">
                                    Configurar {editingTable.label}
                                </h2>
                            </div>
                            <button
                                type="button"
                                onClick={() => setEditingTable(null)}
                                className="glass-icon-btn"
                                aria-label="Cerrar modal"
                            >
                                <X size={16} />
                            </button>
                        </header>

                        <label className="glass-field">
                            Capacidad de Comensales
                            <input
                                type="number"
                                min="1"
                                max="20"
                                className="glass-input"
                                value={editingTable.capacity}
                                onChange={(e) =>
                                    setEditingTable({
                                        ...editingTable,
                                        capacity: Number(e.target.value),
                                    })
                                }
                            />
                        </label>

                        <label className="glass-field">
                            Grupo de Unión (Opcional)
                            <input
                                type="text"
                                placeholder="Ej. GRUPO-A (dejar vacío si es individual)"
                                className="glass-input"
                                value={editingTable.join_group || ""}
                                onChange={(e) =>
                                    setEditingTable({
                                        ...editingTable,
                                        join_group: e.target.value,
                                    })
                                }
                            />
                        </label>

                        <label className="glass-field">
                            Estado Operativo Físico
                            <select
                                className="glass-input"
                                value={editingTable.operational_status}
                                onChange={(e) =>
                                    setEditingTable({
                                        ...editingTable,
                                        operational_status: e.target.value,
                                    })
                                }
                            >
                                <option value="available">Disponible</option>
                                <option value="occupied">Ocupada</option>
                                <option value="cleaning">Por limpiar</option>
                                <option value="maintenance">
                                    En mantenimiento
                                </option>
                            </select>
                        </label>

                        <div className="flex flex-wrap items-center justify-between gap-3 pt-1 text-xs font-semibold text-slate-700">
                            <label className="inline-flex items-center gap-2 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={editingTable.is_active}
                                    onChange={(e) =>
                                        setEditingTable({
                                            ...editingTable,
                                            is_active: e.target.checked,
                                        })
                                    }
                                    className="accent-[#004797]"
                                />
                                <span>Habilitada en salón</span>
                            </label>

                            <label className="inline-flex items-center gap-2 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={editingTable.is_online_reservable}
                                    onChange={(e) =>
                                        setEditingTable({
                                            ...editingTable,
                                            is_online_reservable:
                                                e.target.checked,
                                        })
                                    }
                                    className="accent-[#004797]"
                                />
                                <span>Reservable online</span>
                            </label>
                        </div>

                        <div className="glass-editor-actions">
                            <button
                                type="button"
                                onClick={() => setEditingTable(null)}
                                className="glass-btn"
                            >
                                Cancelar
                            </button>
                            <button
                                type="button"
                                disabled={tableSaving}
                                onClick={() =>
                                    handleUpdateTable(editingTable.id, {
                                        capacity: editingTable.capacity,
                                        join_group: editingTable.join_group,
                                        operational_status:
                                            editingTable.operational_status,
                                        is_active: editingTable.is_active,
                                        is_online_reservable:
                                            editingTable.is_online_reservable,
                                    })
                                }
                                className="glass-btn glass-btn-primary"
                            >
                                {tableSaving
                                    ? "Guardando..."
                                    : "Guardar Cambios"}
                            </button>
                        </div>
                    </div>
                </dialog>
            )}

            {/* MODAL: NUEVA MESA */}
            {creatingTable && (
                <dialog
                    open
                    className="glass-modal-backdrop"
                    aria-modal="true"
                    aria-labelledby="create-table-title"
                >
                    <button
                        type="button"
                        className="glass-modal-dismiss"
                        aria-label="Cerrar creación de mesa"
                        onClick={() => setCreatingTable(false)}
                    />
                    <form
                        onSubmit={handleCreateTable}
                        className="glass-editor glass-modal-dialog"
                    >
                        <header className="glass-editor-head">
                            <div>
                                <span className="glass-eyebrow">
                                    SALÓN PRINCIPAL
                                </span>
                                <h2 id="create-table-title">
                                    Registrar Nueva Mesa
                                </h2>
                            </div>
                            <button
                                type="button"
                                onClick={() => setCreatingTable(false)}
                                className="glass-icon-btn"
                                aria-label="Cerrar modal"
                            >
                                <X size={16} />
                            </button>
                        </header>

                        <label className="glass-field">
                            Etiqueta / Nombre
                            <input
                                type="text"
                                placeholder="Ej. Mesa 13 o Mesa Terraza"
                                required
                                className="glass-input"
                                value={newTable.label}
                                onChange={(e) =>
                                    setNewTable({
                                        ...newTable,
                                        label: e.target.value,
                                    })
                                }
                            />
                        </label>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label className="glass-field">
                                Capacidad (asientos)
                                <input
                                    type="number"
                                    min="1"
                                    max="20"
                                    required
                                    className="glass-input"
                                    value={newTable.capacity}
                                    onChange={(e) =>
                                        setNewTable({
                                            ...newTable,
                                            capacity: Number(e.target.value),
                                        })
                                    }
                                />
                            </label>

                            <label className="glass-field">
                                Zona
                                <input
                                    type="text"
                                    className="glass-input"
                                    value={newTable.zone}
                                    onChange={(e) =>
                                        setNewTable({
                                            ...newTable,
                                            zone: e.target.value,
                                        })
                                    }
                                />
                            </label>
                        </div>

                        <label className="glass-field">
                            Grupo de Unión (Opcional)
                            <input
                                type="text"
                                placeholder="Ej. GRUPO-B"
                                className="glass-input"
                                value={newTable.join_group}
                                onChange={(e) =>
                                    setNewTable({
                                        ...newTable,
                                        join_group: e.target.value,
                                    })
                                }
                            />
                        </label>

                        <div className="glass-editor-actions">
                            <button
                                type="button"
                                onClick={() => setCreatingTable(false)}
                                className="glass-btn"
                            >
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                disabled={tableSaving}
                                className="glass-btn glass-btn-primary"
                            >
                                {tableSaving ? "Creando..." : "Crear Mesa"}
                            </button>
                        </div>
                    </form>
                </dialog>
            )}
        </section>
    );
}
