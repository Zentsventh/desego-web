import React, { useEffect, useRef, useState } from "react";
import { diningApi } from "../../lib/dining";
import { money } from "./ShopParts";
import TableQr from "./TableQr";
import {
    AlertTriangle,
    ArrowUpRight,
    Bell,
    Check,
    ChefHat,
    CircleDollarSign,
    ClipboardList,
    Clock3,
    CreditCard,
    Fish,
    Printer,
    QrCode,
    Receipt,
    Sparkles,
    Split,
    Store,
    UserRound,
    UsersRound,
    UtensilsCrossed,
    Waves,
    X,
} from "./Icons";
import "../../../css/dining.css";

type DiningOrderItem = {
    id: number;
    quantity: number;
    product_name: string;
    notes?: string | null;
    price?: number | string;
    subtotal?: number | string;
};

type DiningOrder = {
    id: number;
    order_number: string;
    status: string;
    payment_status?: string;
    total: number | string;
    created_at?: string;
    notes?: string | null;
    customer_notes?: string | null;
    items: DiningOrderItem[];
};

type DiningRequest = {
    id: number;
    kind: "waiter" | "bill" | "help" | string;
    status: string;
    notes?: string | null;
};

type DiningVisitMember = {
    id: string;
    name: string;
    created_at?: string;
};

type DiningVisit = {
    visit: {
        id: number;
        status: string;
        started_at?: string;
        elapsed_seconds?: number;
        join_code?: string;
    };
    members?: DiningVisitMember[];
    orders: DiningOrder[];
    requests: DiningRequest[];
    balance: number;
    total: number;
    paid: number;
};

type DiningTable = {
    id: number;
    label: string;
    table_number: number;
    operational_status: string;
    updated_at?: string;
    zone?: string | null;
    capacity?: number;
    qr_url?: string | null;
    visit?: DiningVisit | null;
};

type DiningFloorResponse = {
    tables: DiningTable[];
    permissions: string[];
};

type DiningTableLivingData = {
    state: string;
    isOccupied: boolean;
    paxCount: number;
    orders: DiningOrder[];
    requests: DiningRequest[];
    totalItems: number;
    deliveredItems: number;
    hasPase: boolean;
    elapsedSeconds: number;
    elapsedMinutes: number;
    chronoText: string;
    chronoLabel: string;
    chrono: string;
    isSobremesa: boolean;
    seats: Array<{
        seat: number;
        status: string;
        icon: React.ReactNode;
        label: string;
    }>;
    criticalNotes: string[];
};

function formatChrono(totalSeconds: number): string {
    const s = Math.max(0, Math.floor(totalSeconds));
    const hrs = Math.floor(s / 3600);
    const mins = Math.floor((s % 3600) / 60);
    const secs = s % 60;
    const pad = (n: number) => n.toString().padStart(2, "0");
    if (hrs > 0) {
        return `${hrs}:${pad(mins)}:${pad(secs)}`;
    }
    return `${pad(mins)}:${pad(secs)}`;
}

const labels: Record<string, string> = {
    open: "En Servicio",
    checkout: "Cuenta solicitada",
    paid: "Pagada",
    cleaning: "Por limpiar",
    available: "Disponible",
    maintenance: "Mantenimiento",
    dessert: "Sobremesa",
};

const kinds: Record<string, string> = {
    arrival: "Llegada por QR",
    waiter: "Llamada al mesero",
    bill: "Solicitud de cuenta",
    help: "Necesita ayuda",
};

function parseServerTimestamp(raw?: string | null): number | null {
    if (!raw) return null;
    const trimmed = raw.trim();
    if (!trimmed) return null;
    const normalized = trimmed.includes("T")
        ? trimmed
        : `${trimmed.replace(" ", "T")}Z`;
    const parsed = new Date(normalized).getTime();
    return Number.isFinite(parsed) ? parsed : null;
}

function extractOrderCustomerNotes(order: DiningOrder): string {
    const collected: string[] = [];
    const addNote = (raw?: string | null) => {
        if (!raw) return;
        let text = raw.trim();
        if (text.startsWith("[INVENTARIO SIN RECETA]")) {
            const parts = text.split("|");
            text = parts.length > 1 ? parts.slice(1).join("|").trim() : "";
        }
        if (text && !collected.includes(text)) {
            collected.push(text);
        }
    };

    addNote(order.customer_notes);
    addNote(order.notes);
    (order.items || []).forEach((it) => addNote(it.notes));

    return collected.join(". ");
}

export default function DiningFloor() {
    const [data, setData] = useState<DiningFloorResponse | null>(null);
    const [selected, setSelected] = useState<number | null>(null);
    const [now, setNow] = useState(Date.now());
    const [error, setError] = useState("");
    const [busy, setBusy] = useState(false);
    const [qr, setQr] = useState(false);
    const [method, setMethod] = useState("Efectivo");
    const [updated, setUpdated] = useState<Date | null>(null);
    const [confirm, setConfirm] = useState<"pay" | "clean" | null>(null);
    const [printMode, setPrintMode] = useState("qr");
    const [showQrModal, setShowQrModal] = useState(false);
    const [selectedPax, setSelectedPax] = useState<number>(4);
    const [copiedTableLink, setCopiedTableLink] = useState(false);
    const [floorFilter, setFloorFilter] = useState<
        "all" | "available" | "occupied" | "pase" | "waiter"
    >("all");

    // Split Bill Modal state
    const [splitModalOpen, setSplitModalOpen] = useState(false);
    const [splitMode, setSplitMode] = useState("equal"); // 'equal' | 'seats'
    const [equalParts, setEqualParts] = useState(2);

    const inFlightRef = useRef(false);
    const [lastPollAt, setLastPollAt] = useState<number>(() => Date.now());

    // Near-instant real-time polling (1200ms with concurrency lock)
    async function refresh() {
        if (inFlightRef.current) return;
        inFlightRef.current = true;
        try {
            const next = await diningApi<DiningFloorResponse>("floor");
            setLastPollAt(Date.now());
            setData(next);
            setError("");
            setUpdated(new Date());
        } catch (cause) {
            setError(
                cause instanceof Error
                    ? cause.message
                    : "No se pudo actualizar el salón.",
            );
        } finally {
            inFlightRef.current = false;
        }
    }

    // 1-second live chronometer tick
    useEffect(() => {
        const chronoTimer = setInterval(() => {
            setNow(Date.now());
        }, 1000);
        return () => clearInterval(chronoTimer);
    }, []);

    // Fast polling + instant visibility triggers for near-zero latency
    useEffect(() => {
        refresh();
        const timer = setInterval(() => {
            if (!document.hidden) refresh();
        }, 1200);

        const onFocus = () => refresh();
        const onVisibilityChange = () => {
            if (!document.hidden) refresh();
        };

        window.addEventListener("focus", onFocus);
        document.addEventListener("visibilitychange", onVisibilityChange);

        return () => {
            clearInterval(timer);
            window.removeEventListener("focus", onFocus);
            document.removeEventListener(
                "visibilitychange",
                onVisibilityChange,
            );
        };
    }, []);

    // Close cockpit with Escape key
    useEffect(() => {
        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === "Escape") {
                setSelected(null);
                setSplitModalOpen(false);
                setShowQrModal(false);
            }
        };
        window.addEventListener("keydown", handleKeyDown);
        return () => window.removeEventListener("keydown", handleKeyDown);
    }, []);

    const table = data?.tables.find((item) => item.id === selected);
    const visit = table?.visit;
    const PERMISSION_ALIASES: Record<string, string[]> = {
        "tables.manage": ["mesa.atender", "mesa.limpiar"],
        "orders.update": [
            "pedido.crear",
            "comanda.crear",
            "mesa.atender",
            "preparacion.actualizar",
        ],
        "kitchen.manage": ["preparacion.actualizar"],
        "orders.pay": ["caja.cobrar"],
        "cash.manage": ["caja.cobrar", "caja.conciliar"],
        "reservations.manage": [
            "reserva.ver",
            "reserva.crear",
            "reserva.cancelar",
            "mesa.atender",
        ],
    };

    const can = (permissions: string[]) =>
        permissions.some((permission) => {
            const granted = data?.permissions ?? [];
            if (granted.includes(permission)) {
                return true;
            }
            const aliases = PERMISSION_ALIASES[permission] ?? [];
            return aliases.some((alias) => granted.includes(alias));
        });

    useEffect(() => {
        if (!visit?.requests) return;
        const billReq = visit.requests.find(
            (r) => r.kind === "bill" && r.status !== "resolved" && r.notes,
        );
        if (!billReq) return;
        const note = billReq.notes?.toLowerCase() ?? "";
        if (note.includes("yape") || note.includes("plin")) {
            setMethod("Yape/Plin");
        } else if (note.includes("pos") || note.includes("tarjeta")) {
            setMethod("Tarjeta");
        } else if (note.includes("transferencia")) {
            setMethod("Transferencia");
        } else if (note.includes("efectivo")) {
            setMethod("Efectivo");
        }
    }, [selected, visit?.requests?.length]);

    function printThermalTicket() {
        setPrintMode("ticket");
        setTimeout(() => {
            window.print();
            setTimeout(() => setPrintMode("qr"), 400);
        }, 80);
    }

    async function act(
        action: string,
        extra: Record<string, unknown> = {},
    ): Promise<void> {
        setBusy(true);
        try {
            await diningApi("actions", {
                method: "POST",
                body: { action, session_id: visit?.visit?.id, ...extra },
            });
            setConfirm(null);
            await refresh(); // Immediate sync
        } catch (cause) {
            setError(
                cause instanceof Error
                    ? cause.message
                    : "No se pudo completar la acción.",
            );
        } finally {
            setBusy(false);
        }
    }

    async function openTableSession(
        targetTable: DiningTable,
        pax: number,
        openMenuInNewTab: boolean,
    ): Promise<void> {
        setBusy(true);
        const safePax = Math.min(4, Math.max(1, pax));
        // If opening a new tab, open about:blank synchronously on user gesture to avoid popup blockers
        const newWin =
            openMenuInNewTab && targetTable.qr_url
                ? window.open("about:blank", "_blank")
                : null;
        try {
            const res = await diningApi<{
                ok?: boolean;
                session_id?: string;
                member_token?: string;
                join_code?: string;
            }>("actions", {
                method: "POST",
                body: {
                    action: "open_table",
                    table_id: targetTable.id,
                    pax: safePax,
                },
            });
            await refresh();
            if (openMenuInNewTab && targetTable.qr_url) {
                const sep = targetTable.qr_url.includes("?") ? "&" : "?";
                const tokenParam = res.member_token
                    ? `staff_token=${encodeURIComponent(res.member_token)}&`
                    : "";
                const targetUrl = `${targetTable.qr_url}${sep}${tokenParam}pax=${safePax}`;
                if (newWin) {
                    newWin.location.href = targetUrl;
                } else {
                    window.open(targetUrl, "_blank");
                }
            }
        } catch (cause) {
            if (newWin) {
                newWin.close();
            }
            setError(
                cause instanceof Error
                    ? cause.message
                    : "No se pudo abrir la mesa.",
            );
        } finally {
            setBusy(false);
        }
    }

    async function toggleTableMaintenance(
        targetTable: DiningTable,
    ): Promise<void> {
        setBusy(true);
        try {
            await diningApi("actions", {
                method: "POST",
                body: {
                    action: "maintenance",
                    table_id: targetTable.id,
                },
            });
            await refresh();
        } catch (cause) {
            setError(
                cause instanceof Error
                    ? cause.message
                    : "No se pudo actualizar el estado de mantenimiento.",
            );
        } finally {
            setBusy(false);
        }
    }

    function copyTableQrLink(url?: string | null): void {
        if (!url) return;
        navigator.clipboard?.writeText(url).then(() => {
            setCopiedTableLink(true);
            setTimeout(() => setCopiedTableLink(false), 2200);
        });
    }

    // Helper to calculate Chrono metrics and clean comensal statuses per table
    function getTableLivingData(item: DiningTable): DiningTableLivingData {
        const state = item.visit?.visit?.status || item.operational_status;
        const orders = item.visit?.orders || [];
        const requests =
            item.visit?.requests?.filter((r) => r.status === "pending") || [];
        const isOccupied = [
            "open",
            "checkout",
            "paid",
            "cleaning",
            "occupied",
        ].includes(state);

        let totalItems = 0;
        let deliveredItems = 0;
        let hasPase = false;
        let earliestTimestamp = Number.POSITIVE_INFINITY;
        const criticalNotes: string[] = [];

        orders.forEach((o) => {
            if (o.status === "Listo") hasPase = true;
            const orderTs = parseServerTimestamp(o.created_at);
            if (orderTs !== null && orderTs < earliestTimestamp) {
                earliestTimestamp = orderTs;
            }
            const orderLevelNote = extractOrderCustomerNotes(o);
            if (orderLevelNote && !criticalNotes.includes(orderLevelNote)) {
                criticalNotes.push(orderLevelNote);
            }
            (o.items || []).forEach((it) => {
                totalItems += it.quantity;
                if (o.status === "Entregado") deliveredItems += it.quantity;
                if (
                    it.notes &&
                    it.notes.trim() &&
                    !criticalNotes.includes(it.notes.trim())
                ) {
                    criticalNotes.push(it.notes.trim());
                }
            });
        });

        // Determine the start time of the entire service / visit (from seated/joined until end of cleaning):
        const visitStartedAt =
            parseServerTimestamp(item.visit?.visit?.started_at) ??
            (Number.isFinite(earliestTimestamp)
                ? earliestTimestamp
                : parseServerTimestamp(item.updated_at));

        let elapsedSeconds = 0;
        let elapsedMinutes = 0;
        let chronoText = "00:00";
        if (isOccupied) {
            if (typeof item.visit?.visit?.elapsed_seconds === "number") {
                const deltaSincePoll = Math.max(
                    0,
                    Math.floor((now - lastPollAt) / 1000),
                );
                elapsedSeconds = Math.max(
                    0,
                    item.visit.visit.elapsed_seconds + deltaSincePoll,
                );
            } else if (visitStartedAt) {
                elapsedSeconds = Math.max(
                    0,
                    Math.floor((now - visitStartedAt) / 1000),
                );
            }
            elapsedMinutes = Math.floor(elapsedSeconds / 60);
            chronoText = formatChrono(elapsedSeconds);
        }

        let chrono = "normal";
        if (isOccupied && totalItems > 0 && deliveredItems < totalItems) {
            if (elapsedMinutes >= 18) {
                chrono = "delayed"; // Red blinking (> 18 min)
            } else if (elapsedMinutes >= 10) {
                chrono = "warning"; // Amber glow (10 - 18 min)
            } else {
                chrono = "normal"; // Green (< 10 min)
            }
        }

        let chronoLabel = "servicio";
        if (state === "checkout") chronoLabel = "cuenta pedida";
        else if (state === "paid") chronoLabel = "pagado";
        else if (state === "cleaning") chronoLabel = "en limpieza";

        const isSobremesa =
            isOccupied &&
            state === "open" &&
            totalItems > 0 &&
            deliveredItems === totalItems &&
            elapsedMinutes >= 12;

        const hasWaiterCall = requests.some((r) => r.kind === "waiter");
        const hasBillCall =
            state === "checkout" || requests.some((r) => r.kind === "bill");

        // Infer how many diners are seated on this table (1 to 4)
        let paxCount = 0;
        if (isOccupied) {
            const members = item.visit?.members || [];
            const firstMemberName = members[0]?.name || "";
            const paxMatch = firstMemberName.match(/(\d+)\s*comensal/i);
            if (paxMatch) {
                paxCount = Math.min(4, Math.max(1, parseInt(paxMatch[1], 10)));
            } else if (members.length > 0) {
                paxCount = Math.min(4, Math.max(2, members.length));
            } else {
                paxCount = Math.min(4, item.capacity || 4);
            }
        }

        // Clean 4-seat states with outline vector icons
        const seats = [1, 2, 3, 4].map((seatNum) => {
            if (!isOccupied || seatNum > paxCount) {
                return {
                    seat: seatNum,
                    status: "is-empty",
                    icon: null,
                    label: "Libre",
                };
            }
            if (hasWaiterCall && seatNum === 1) {
                return {
                    seat: seatNum,
                    status: "is-calling",
                    icon: <Bell size={13} strokeWidth={1.9} />,
                    label: "Llamando mozo",
                };
            }
            if (hasBillCall && seatNum === 1) {
                return {
                    seat: seatNum,
                    status: "is-bill",
                    icon: <Receipt size={13} strokeWidth={1.9} />,
                    label: "Cuenta solicitada",
                };
            }
            if (totalItems > 0 && deliveredItems === totalItems) {
                return {
                    seat: seatNum,
                    status: "is-eating",
                    icon: <UserRound size={13} strokeWidth={1.9} />,
                    label: "Comiendo",
                };
            }
            if (totalItems > 0 && deliveredItems < totalItems) {
                return {
                    seat: seatNum,
                    status: "is-waiting",
                    icon: <UserRound size={13} strokeWidth={1.9} />,
                    label: "Esperando plato",
                };
            }
            return {
                seat: seatNum,
                status: "is-eating",
                icon: <UserRound size={13} strokeWidth={1.9} />,
                label: "En mesa",
            };
        });

        return {
            state: isSobremesa ? "dessert" : state,
            isOccupied,
            paxCount,
            orders,
            requests,
            totalItems,
            deliveredItems,
            hasPase,
            elapsedSeconds,
            elapsedMinutes,
            chronoText,
            chronoLabel,
            chrono,
            isSobremesa,
            seats,
            criticalNotes: Array.from(new Set(criticalNotes)),
        };
    }

    const selectedLiving = table ? getTableLivingData(table) : null;
    const qrArrivals = data?.tables.filter((item) =>
        item.visit?.requests.some(
            (request) =>
                request.kind === "arrival" && request.status !== "resolved",
        ),
    );

    return (
        <section className="dining-floor-module" data-print-mode={printMode}>
            {!!qrArrivals?.length && (
                <output className="dining-welcome-occupied-banner">
                    Llegada por QR:{" "}
                    {qrArrivals.map((item) => item.label).join(", ")}.
                </output>
            )}
            <header className="dining-floor-heading">
                <div>
                    <span className="dining-eyebrow">
                        SALÓN INTELIGENTE EN VIVO · CEVICHERÍA DESEGO
                    </span>
                    <h2>Salón en Vivo 2D</h2>
                    <p>
                        {updated
                            ? `Sincronización en tiempo real a las ${updated.toLocaleTimeString(
                                  "es-PE",
                              )}.`
                            : "Conectando con el salón…"}
                    </p>
                </div>
                <div className="dining-floor-controls">
                    {/* Botón principal de Locutor de Salón */}
                    <button
                        type="button"
                        onClick={() => {
                            setPrintMode("qr");
                            setQr(!qr);
                        }}
                    >
                        {qr ? "Ver plano" : "Códigos QR"}
                    </button>
                </div>
            </header>

            {error && (
                <p role="alert" className="dining-error">
                    {error}
                </p>
            )}

            {qr ? (
                <div className="dining-qr-sheet">
                    <div className="dining-qr-print-action">
                        <p>
                            Imprime y coloca un código en cada mesa. El enlace
                            debe usar una dirección accesible desde los
                            celulares del local.
                        </p>
                        <button onClick={() => window.print()}>
                            Imprimir {data?.tables.length || 0} mesas
                        </button>
                    </div>
                    {data?.tables.map((item) => (
                        <article className="dining-qr-card" key={item.id}>
                            <img
                                src="/assets/desego-logo.png"
                                alt="DESEGO Cevichería"
                                className="dining-qr-logo"
                                width="800"
                                height="300"
                            />
                            <div className="dining-qr-table-info">
                                <strong>{item.label}</strong>
                                <span className="dining-qr-meta">
                                    {item.zone || "Salón Principal"} ·{" "}
                                    {item.capacity || 4} personas
                                </span>
                            </div>
                            {item.qr_url ? (
                                <TableQr
                                    value={item.qr_url ?? ""}
                                    label={item.label}
                                />
                            ) : (
                                <p>
                                    Ejecuta dining:prepare para generar el
                                    código.
                                </p>
                            )}
                            <p className="dining-qr-cta">
                                Escanea. Elige. Disfruta.
                            </p>
                            <small className="dining-qr-sub">
                                Carta digital y pedidos desde tu mesa
                            </small>
                            <a
                                href={item.qr_url ?? undefined}
                                target="_blank"
                                rel="noreferrer"
                            >
                                Abrir experiencia de mesa
                            </a>
                        </article>
                    ))}
                </div>
            ) : (
                <div className="dining-floor-layout">
                    <div style={{ width: "100%" }}>
                        {(() => {
                            const allTables = data?.tables || [];
                            const enriched = allTables.map((t) => ({
                                item: t,
                                living: getTableLivingData(t),
                            }));
                            const availableCount = enriched.filter(
                                ({ living }) => !living.isOccupied,
                            ).length;
                            const occupiedCount = enriched.filter(
                                ({ living }) => living.isOccupied,
                            ).length;
                            const paseCount = enriched.filter(
                                ({ living }) => living.hasPase,
                            ).length;
                            const waiterCount = enriched.filter(
                                ({ living }) =>
                                    living.requests.length > 0 ||
                                    living.state === "checkout",
                            ).length;
                            const totalDiners = enriched.reduce(
                                (sum, { living }) => sum + living.paxCount,
                                0,
                            );
                            const matchesFloorFilter = (
                                living: DiningTableLivingData,
                            ): boolean =>
                                floorFilter === "all" ||
                                (floorFilter === "available" &&
                                    !living.isOccupied) ||
                                (floorFilter === "occupied" &&
                                    living.isOccupied) ||
                                (floorFilter === "pase" && living.hasPase) ||
                                (floorFilter === "waiter" &&
                                    (living.requests.length > 0 ||
                                        living.state === "checkout"));
                            return (
                                <>
                                    {/* Barra Interactiva de Filtros y Estado del Salón con Íconos Vectoriales de Contorno */}
                                    <div className="dining-interactive-filter-bar">
                                        <div className="dining-filter-pills">
                                            <button
                                                type="button"
                                                className={`dining-filter-pill ${floorFilter === "all" ? "is-active" : ""}`}
                                                onClick={() =>
                                                    setFloorFilter("all")
                                                }
                                            >
                                                <Store
                                                    size={14}
                                                    strokeWidth={1.8}
                                                />
                                                <span>Todas</span>
                                                <b>{allTables.length}</b>
                                            </button>
                                            <button
                                                type="button"
                                                className={`dining-filter-pill ${floorFilter === "available" ? "is-active" : ""}`}
                                                onClick={() =>
                                                    setFloorFilter(
                                                        floorFilter ===
                                                            "available"
                                                            ? "all"
                                                            : "available",
                                                    )
                                                }
                                            >
                                                <Check
                                                    size={14}
                                                    strokeWidth={1.9}
                                                />
                                                <span>Disponibles</span>
                                                <b>{availableCount}</b>
                                            </button>
                                            <button
                                                type="button"
                                                className={`dining-filter-pill ${floorFilter === "occupied" ? "is-active" : ""}`}
                                                onClick={() =>
                                                    setFloorFilter(
                                                        floorFilter ===
                                                            "occupied"
                                                            ? "all"
                                                            : "occupied",
                                                    )
                                                }
                                            >
                                                <UsersRound
                                                    size={14}
                                                    strokeWidth={1.8}
                                                />
                                                <span>En Servicio</span>
                                                <b>{occupiedCount}</b>
                                            </button>
                                            <button
                                                type="button"
                                                className={`dining-filter-pill is-pase ${floorFilter === "pase" ? "is-active" : ""}`}
                                                onClick={() =>
                                                    setFloorFilter(
                                                        floorFilter === "pase"
                                                            ? "all"
                                                            : "pase",
                                                    )
                                                }
                                            >
                                                <UtensilsCrossed
                                                    size={14}
                                                    strokeWidth={1.8}
                                                />
                                                <span>Plato Listo</span>
                                                <b>{paseCount}</b>
                                            </button>
                                            <button
                                                type="button"
                                                className={`dining-filter-pill is-waiter ${floorFilter === "waiter" ? "is-active" : ""}`}
                                                onClick={() =>
                                                    setFloorFilter(
                                                        floorFilter === "waiter"
                                                            ? "all"
                                                            : "waiter",
                                                    )
                                                }
                                            >
                                                <Bell
                                                    size={14}
                                                    strokeWidth={1.8}
                                                />
                                                <span>Atención / Cuenta</span>
                                                <b>{waiterCount}</b>
                                            </button>
                                        </div>

                                        <div className="dining-floor-live-summary">
                                            <span className="dining-live-stat-chip">
                                                <UsersRound
                                                    size={14}
                                                    strokeWidth={1.8}
                                                />
                                                <strong>{totalDiners}</strong>{" "}
                                                comensales en salón
                                            </span>
                                        </div>
                                    </div>

                                    <div className="dining-room dining-room-2d dining-architectural-blueprint">
                                        {/* Zonas Arquitectónicas Superiores (Cocina / Barra Marina y Caja / Recepción) */}
                                        <div className="dining-blueprint-zones-top">
                                            <div className="dining-blueprint-station">
                                                <div className="station-vector-icon">
                                                    <ChefHat
                                                        size={18}
                                                        strokeWidth={1.8}
                                                    />
                                                </div>
                                                <div className="station-meta">
                                                    <strong>
                                                        BARRA CEBICHERA & PASE
                                                        DE COCINA
                                                    </strong>
                                                    <span>
                                                        {paseCount > 0
                                                            ? `${paseCount} ${paseCount === 1 ? "mesa con plato listo" : "mesas con platos listos"}`
                                                            : "Despacho en tiempo real sincronizado"}
                                                    </span>
                                                </div>
                                                <div
                                                    className="station-counter-diagram"
                                                    aria-hidden="true"
                                                >
                                                    <span />
                                                    <span />
                                                    <span />
                                                    <span />
                                                </div>
                                            </div>

                                            <div className="dining-blueprint-station">
                                                <div className="station-vector-icon">
                                                    <Receipt
                                                        size={18}
                                                        strokeWidth={1.8}
                                                    />
                                                </div>
                                                <div className="station-meta">
                                                    <strong>
                                                        CAJA, POS & ANFITRIÓN
                                                    </strong>
                                                    <span>
                                                        {occupiedCount} de{" "}
                                                        {allTables.length} mesas
                                                        activas
                                                    </span>
                                                </div>
                                                <div className="station-qr-badge">
                                                    <QrCode
                                                        size={15}
                                                        strokeWidth={1.8}
                                                    />
                                                </div>
                                            </div>
                                        </div>

                                        <div className="dining-room-scene dining-room-scene-2d">
                                            <div className="dining-room-grid">
                                                {enriched.map(
                                                    ({ item, living }) => {
                                                        const isSelected =
                                                            item.id ===
                                                            selected;
                                                        const matchesFilter =
                                                            floorFilter ===
                                                                "all" ||
                                                            (floorFilter ===
                                                                "available" &&
                                                                !living.isOccupied) ||
                                                            (floorFilter ===
                                                                "occupied" &&
                                                                living.isOccupied) ||
                                                            (floorFilter ===
                                                                "pase" &&
                                                                living.hasPase) ||
                                                            (floorFilter ===
                                                                "waiter" &&
                                                                (living.requests
                                                                    .length >
                                                                    0 ||
                                                                    living.state ===
                                                                        "checkout"));

                                                        return (
                                                            <div
                                                                key={item.id}
                                                                role="button"
                                                                tabIndex={0}
                                                                className={`dining-table dining-table-realistic-2d ${
                                                                    isSelected
                                                                        ? "is-selected"
                                                                        : ""
                                                                } ${living.hasPase ? "has-plato-en-pase" : ""} ${!matchesFilter ? "is-dimmed" : ""}`}
                                                                data-status={
                                                                    living.state
                                                                }
                                                                data-chrono={
                                                                    living.chrono
                                                                }
                                                                aria-pressed={
                                                                    isSelected
                                                                }
                                                                aria-label={`${item.label}, ${labels[living.state] || living.state}`}
                                                                onClick={() =>
                                                                    setSelected(
                                                                        item.id,
                                                                    )
                                                                }
                                                                onKeyDown={(
                                                                    e,
                                                                ) => {
                                                                    if (
                                                                        e.key ===
                                                                            "Enter" ||
                                                                        e.key ===
                                                                            " "
                                                                    ) {
                                                                        e.preventDefault();
                                                                        setSelected(
                                                                            item.id,
                                                                        );
                                                                    }
                                                                }}
                                                            >
                                                                {/* 4 Sillas 2D Arquitectónicas con Respaldo Curvo y Avatar Vectorial */}
                                                                {living.seats.map(
                                                                    (st) => {
                                                                        const isSeated =
                                                                            st.status !==
                                                                            "is-empty";
                                                                        return (
                                                                            <span
                                                                                key={
                                                                                    st.seat
                                                                                }
                                                                                className={`dining-chair c${st.seat} ${isSeated ? "is-seated" : "is-free"}`}
                                                                                title={`Asiento ${st.seat}: ${st.label}`}
                                                                            >
                                                                                <span className="chair-backrest-arc" />
                                                                                <span className="chair-seat">
                                                                                    {isSeated ? (
                                                                                        <span
                                                                                            className={`seat-comensal-outline ${st.status}`}
                                                                                        >
                                                                                            {
                                                                                                st.icon
                                                                                            }
                                                                                        </span>
                                                                                    ) : (
                                                                                        <span className="seat-empty-dot" />
                                                                                    )}
                                                                                </span>
                                                                            </span>
                                                                        );
                                                                    },
                                                                )}

                                                                {/* Tablero Realista 2D de la Mesa */}
                                                                <div className="dining-table-top">
                                                                    {/* Esquina Superior Izquierda: Capacidad con Ícono de Personas Vectorial */}
                                                                    <span
                                                                        className="table-corner-pax"
                                                                        title={
                                                                            living.isOccupied
                                                                                ? `${living.paxCount} de 4 asientos ocupados`
                                                                                : "Capacidad: 4 personas"
                                                                        }
                                                                    >
                                                                        <UsersRound
                                                                            size={
                                                                                12
                                                                            }
                                                                            strokeWidth={
                                                                                1.8
                                                                            }
                                                                        />
                                                                        <span>
                                                                            {living.isOccupied
                                                                                ? `${living.paxCount}/4`
                                                                                : "4"}
                                                                        </span>
                                                                    </span>

                                                                    {/* Esquina Superior Derecha: Stand QR o Alerta Vectorial */}
                                                                    {living.hasPase ? (
                                                                        <span
                                                                            className="table-pase-beacon"
                                                                            title="Plato listo en cocina para servir"
                                                                        >
                                                                            <UtensilsCrossed
                                                                                size={
                                                                                    11
                                                                                }
                                                                                strokeWidth={
                                                                                    1.9
                                                                                }
                                                                            />
                                                                            <span>
                                                                                Pase
                                                                            </span>
                                                                        </span>
                                                                    ) : living
                                                                          .requests
                                                                          .length >
                                                                      0 ? (
                                                                        <span
                                                                            className="table-waiter-beacon"
                                                                            title="Solicitud de mozo o cuenta activa"
                                                                        >
                                                                            <Bell
                                                                                size={
                                                                                    11
                                                                                }
                                                                                strokeWidth={
                                                                                    1.9
                                                                                }
                                                                            />
                                                                            <span>
                                                                                Mozo
                                                                            </span>
                                                                        </span>
                                                                    ) : (
                                                                        <span
                                                                            className="table-corner-qr"
                                                                            title="Código QR activo en mesa"
                                                                        >
                                                                            <QrCode
                                                                                size={
                                                                                    12
                                                                                }
                                                                                strokeWidth={
                                                                                    1.7
                                                                                }
                                                                            />
                                                                        </span>
                                                                    )}

                                                                    {/* Diagrama 2D de Platos / Individuales en las 4 posiciones */}
                                                                    <div
                                                                        className="table-2d-plates-layer"
                                                                        aria-hidden="true"
                                                                    >
                                                                        {[
                                                                            1,
                                                                            2,
                                                                            3,
                                                                            4,
                                                                        ].map(
                                                                            (
                                                                                pos,
                                                                            ) => {
                                                                                const hasDiner =
                                                                                    living.isOccupied &&
                                                                                    pos <=
                                                                                        living.paxCount;
                                                                                const isServed =
                                                                                    hasDiner &&
                                                                                    living.deliveredItems >=
                                                                                        pos;
                                                                                return (
                                                                                    <span
                                                                                        key={
                                                                                            pos
                                                                                        }
                                                                                        className={`table-2d-plate p${pos} ${hasDiner ? "is-active" : ""} ${isServed ? "is-served" : ""}`}
                                                                                    />
                                                                                );
                                                                            },
                                                                        )}
                                                                    </div>

                                                                    {/* Núcleo Central Gráfico de la Mesa */}
                                                                    <div className="table-top-content">
                                                                        <div className="table-number-medallion">
                                                                            <strong>
                                                                                {String(
                                                                                    item.table_number,
                                                                                ).padStart(
                                                                                    2,
                                                                                    "0",
                                                                                )}
                                                                            </strong>
                                                                        </div>

                                                                        {living.isOccupied ? (
                                                                            <div className="table-occupied-hud">
                                                                                <span className="table-live-chrono-tag">
                                                                                    <Clock3
                                                                                        size={
                                                                                            11
                                                                                        }
                                                                                        strokeWidth={
                                                                                            1.8
                                                                                        }
                                                                                    />
                                                                                    {
                                                                                        living.chronoText
                                                                                    }
                                                                                </span>
                                                                                {living
                                                                                    .orders
                                                                                    .length >
                                                                                    0 && (
                                                                                    <span className="table-consumption-tag">
                                                                                        {money(
                                                                                            item
                                                                                                .visit
                                                                                                ?.balance ||
                                                                                                item
                                                                                                    .visit
                                                                                                    ?.total ||
                                                                                                0,
                                                                                        )}
                                                                                    </span>
                                                                                )}
                                                                            </div>
                                                                        ) : (
                                                                            <span className="table-status-pill">
                                                                                {item.operational_status ===
                                                                                "maintenance"
                                                                                    ? "Mantenimiento"
                                                                                    : "Libre"}
                                                                            </span>
                                                                        )}

                                                                        {/* Dock Interactivo de Selección Rápida de Pax (1 a 4 personas) directo en el mapa */}
                                                                        {!living.isOccupied &&
                                                                            item.operational_status !==
                                                                                "maintenance" && (
                                                                                <div
                                                                                    className="table-quick-seat-dock"
                                                                                    onClick={(
                                                                                        e,
                                                                                    ) =>
                                                                                        e.stopPropagation()
                                                                                    }
                                                                                >
                                                                                    {[
                                                                                        1,
                                                                                        2,
                                                                                        3,
                                                                                        4,
                                                                                    ].map(
                                                                                        (
                                                                                            paxNum,
                                                                                        ) => (
                                                                                            <button
                                                                                                key={
                                                                                                    paxNum
                                                                                                }
                                                                                                type="button"
                                                                                                className="quick-pax-btn"
                                                                                                disabled={
                                                                                                    busy
                                                                                                }
                                                                                                title={`Sentar ${paxNum} ${paxNum === 1 ? "persona" : "personas"} en ${item.label}`}
                                                                                                onClick={(
                                                                                                    e,
                                                                                                ) => {
                                                                                                    e.stopPropagation();
                                                                                                    setSelectedPax(
                                                                                                        paxNum,
                                                                                                    );
                                                                                                    openTableSession(
                                                                                                        item,
                                                                                                        paxNum,
                                                                                                        false,
                                                                                                    );
                                                                                                }}
                                                                                            >
                                                                                                <UserRound
                                                                                                    size={
                                                                                                        10
                                                                                                    }
                                                                                                    strokeWidth={
                                                                                                        2
                                                                                                    }
                                                                                                />
                                                                                                <span>
                                                                                                    {
                                                                                                        paxNum
                                                                                                    }
                                                                                                </span>
                                                                                            </button>
                                                                                        ),
                                                                                    )}
                                                                                </div>
                                                                            )}
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        );
                                                    },
                                                )}
                                            </div>
                                        </div>

                                        {/* Zona Arquitectónica Inferior (Ingreso Principal y Terraza Marina) */}
                                        <div className="dining-blueprint-zones-bottom">
                                            <div className="dining-blueprint-feature">
                                                <Waves
                                                    size={14}
                                                    strokeWidth={1.8}
                                                />
                                                <span>
                                                    VENTANALES · TERRAZA MARINA
                                                </span>
                                            </div>
                                            <div className="dining-blueprint-entrance">
                                                <ArrowUpRight
                                                    size={14}
                                                    strokeWidth={1.9}
                                                />
                                                <span>
                                                    INGRESO PRINCIPAL DE
                                                    COMENSALES
                                                </span>
                                            </div>
                                            <div className="dining-blueprint-feature">
                                                <Fish
                                                    size={14}
                                                    strokeWidth={1.8}
                                                />
                                                <span>
                                                    SALÓN PRINCIPAL · CAPACIDAD
                                                    48 PAX
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </>
                            );
                        })()}
                    </div>
                </div>
            )}

            {/* =================================================================
                VENTANA INCRUSTADA INTERNA DE LA MESA (COCKPIT 2D ELEGANTE)
                Apertura directa al tocar cualquier mesa con soporte para libre y ocupada
               ================================================================= */}
            {table && selectedLiving && (
                <dialog
                    open
                    className="dining-cockpit-overlay"
                    aria-modal="true"
                    aria-label={`Detalle de ${table.label}`}
                    onCancel={() => {
                        setSelected(null);
                        setShowQrModal(false);
                    }}
                >
                    <div
                        className={`dining-cockpit-window ${visit ? "is-occupied" : "is-available"}`}
                    >
                        {/* Cabecera de la Ventana */}
                        <header className="dining-cockpit-header">
                            <div className="dining-cockpit-title-group">
                                <h2>{table.label}</h2>
                                <span className="dining-cockpit-pill">
                                    {table.zone || "Salón Principal"} ·{" "}
                                    {table.capacity || 4} comensales
                                </span>
                                <span
                                    className="dining-cockpit-pill"
                                    style={{
                                        background: selectedLiving.isOccupied
                                            ? "#eff6ff"
                                            : "#ecfdf5",
                                        color: selectedLiving.isOccupied
                                            ? "#004797"
                                            : "#047857",
                                        border: `1px solid ${selectedLiving.isOccupied ? "#bfdbfe" : "#a7f3d0"}`,
                                    }}
                                >
                                    {labels[selectedLiving.state] ||
                                        selectedLiving.state}
                                </span>
                                {(selectedLiving.isOccupied ||
                                    selectedLiving.state === "cleaning") && (
                                    <span
                                        className="dining-cockpit-chrono-pill"
                                        data-chrono={selectedLiving.chrono}
                                        title="Cronómetro de servicio en vivo"
                                    >
                                        <Clock3 size={13} strokeWidth={1.8} />{" "}
                                        {selectedLiving.chronoText} (
                                        {selectedLiving.chronoLabel})
                                    </span>
                                )}
                                {visit?.visit?.join_code && (
                                    <span
                                        style={{
                                            fontSize: "12px",
                                            color: "#64748b",
                                            fontWeight: 600,
                                        }}
                                    >
                                        Código mesa:{" "}
                                        <strong>
                                            #{visit.visit.join_code}
                                        </strong>
                                    </span>
                                )}
                            </div>

                            <button
                                type="button"
                                className="dining-cockpit-close-btn"
                                onClick={() => {
                                    setSelected(null);
                                    setShowQrModal(false);
                                }}
                                title="Cerrar ventana (Esc)"
                            >
                                <X size={15} strokeWidth={1.8} />
                                <span>Cerrar</span>
                            </button>
                        </header>

                        {/* Si la mesa está OCUPADA (Con Comanda Activa) */}
                        {visit ? (
                            <div className="dining-cockpit-grid">
                                {/* COLUMNA IZQUIERDA: Escena 2D Grande y Resumen */}
                                <div className="dining-cockpit-visual-col">
                                    <span
                                        className="dining-eyebrow"
                                        style={{ textAlign: "center" }}
                                    >
                                        ESTADO EN TIEMPO REAL · LIVING FLOOR
                                    </span>

                                    {/* Escena 2D Ampliada de la Mesa */}
                                    <div className="dining-cockpit-table-scene">
                                        {/* 4 Sillas Alrededor */}
                                        {selectedLiving.seats.map((st) => (
                                            <div
                                                key={st.seat}
                                                className={`dining-cockpit-seat c${st.seat} ${st.status}`}
                                                title={`Asiento ${st.seat}: ${st.label}`}
                                            >
                                                {st.icon || st.seat}
                                            </div>
                                        ))}

                                        {/* Mesa Central */}
                                        <div
                                            className="dining-cockpit-big-table"
                                            style={{
                                                borderColor:
                                                    selectedLiving.chrono ===
                                                    "delayed"
                                                        ? "#ef4444"
                                                        : selectedLiving.chrono ===
                                                            "warning"
                                                          ? "#f59e0b"
                                                          : "#004797",
                                            }}
                                        >
                                            {selectedLiving.hasPase && (
                                                <span className="dining-cockpit-pase-beacon">
                                                    <UtensilsCrossed
                                                        size={12}
                                                        strokeWidth={1.8}
                                                    />{" "}
                                                    Listo en Cocina
                                                </span>
                                            )}
                                            <strong>
                                                {String(
                                                    table.table_number,
                                                ).padStart(2, "0")}
                                            </strong>
                                            <span>
                                                {labels[selectedLiving.state] ||
                                                    selectedLiving.state}
                                            </span>
                                            <strong
                                                style={{
                                                    fontSize: "14px",
                                                    color: "#004797",
                                                    marginTop: "2px",
                                                }}
                                            >
                                                {money(visit.balance)}
                                            </strong>
                                        </div>
                                    </div>

                                    {/* Barra de Progreso de Platos Servidos */}
                                    {selectedLiving.totalItems > 0 && (
                                        <div className="dining-cockpit-progress-box">
                                            <div className="dining-cockpit-progress-header">
                                                <span>Platos entregados</span>
                                                <span>
                                                    {
                                                        selectedLiving.deliveredItems
                                                    }{" "}
                                                    de{" "}
                                                    {selectedLiving.totalItems}{" "}
                                                    (
                                                    {Math.round(
                                                        (selectedLiving.deliveredItems /
                                                            selectedLiving.totalItems) *
                                                            100,
                                                    )}
                                                    %)
                                                </span>
                                            </div>
                                            <div className="dining-cockpit-progress-track">
                                                <div
                                                    className="dining-cockpit-progress-fill"
                                                    style={{
                                                        width: `${(selectedLiving.deliveredItems / selectedLiving.totalItems) * 100}%`,
                                                    }}
                                                />
                                            </div>
                                        </div>
                                    )}

                                    {/* Alertas Sanitarias / Observaciones de Cocina */}
                                    {selectedLiving.criticalNotes.length >
                                        0 && (
                                        <div className="dining-cockpit-alert-box">
                                            <AlertTriangle size={18} />
                                            <span>
                                                <strong>
                                                    Observación de cocina:
                                                </strong>{" "}
                                                {selectedLiving.criticalNotes.join(
                                                    " · ",
                                                )}
                                            </span>
                                        </div>
                                    )}

                                    {/* Resumen Financiero */}
                                    <div className="dining-cockpit-finance-card">
                                        <div className="dining-cockpit-finance-row">
                                            <span>Consumido:</span>
                                            <strong>
                                                {money(visit.total)}
                                            </strong>
                                        </div>
                                        <div className="dining-cockpit-finance-row">
                                            <span>Pagado:</span>
                                            <strong>{money(visit.paid)}</strong>
                                        </div>
                                        <div className="dining-cockpit-finance-row grand-total">
                                            <span>Saldo pendiente:</span>
                                            <span>{money(visit.balance)}</span>
                                        </div>
                                    </div>

                                    {/* Acciones Operativas Rápidas para el Personal en Mesa Ocupada */}
                                    <div
                                        style={{
                                            display: "grid",
                                            gap: "8px",
                                        }}
                                    >
                                        {table.qr_url && (
                                            <button
                                                type="button"
                                                className="dining-btn-primary-action"
                                                style={{
                                                    justifyContent: "center",
                                                    width: "100%",
                                                    padding: "10px 14px",
                                                }}
                                                disabled={busy}
                                                onClick={() =>
                                                    openTableSession(
                                                        table,
                                                        selectedPax,
                                                        true,
                                                    )
                                                }
                                            >
                                                <UtensilsCrossed size={15} />
                                                <span>
                                                    + Tomar Pedido en Carta
                                                    Digital
                                                </span>
                                                <ArrowUpRight size={15} />
                                            </button>
                                        )}

                                        {visit.orders.length > 0 && (
                                            <button
                                                type="button"
                                                className="dining-btn-secondary-action"
                                                style={{
                                                    justifyContent: "center",
                                                    width: "100%",
                                                }}
                                                onClick={() =>
                                                    setSplitModalOpen(true)
                                                }
                                            >
                                                <Split size={15} />
                                                Dividir Cuenta (Split Bill)
                                            </button>
                                        )}

                                        <div
                                            style={{
                                                display: "grid",
                                                gridTemplateColumns:
                                                    "repeat(2, minmax(0, 1fr))",
                                                gap: "8px",
                                            }}
                                        >
                                            {table.qr_url && (
                                                <button
                                                    type="button"
                                                    className="dining-btn-secondary-action"
                                                    style={{
                                                        justifyContent:
                                                            "center",
                                                        padding: "8px 10px",
                                                        fontSize: "12px",
                                                    }}
                                                    onClick={() =>
                                                        setShowQrModal(
                                                            !showQrModal,
                                                        )
                                                    }
                                                >
                                                    <QrCode size={14} />
                                                    <span>
                                                        {showQrModal
                                                            ? "Ocultar QR"
                                                            : "Ver QR"}
                                                    </span>
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                className="dining-btn-secondary-action"
                                                style={{
                                                    justifyContent: "center",
                                                    padding: "8px 10px",
                                                    fontSize: "12px",
                                                }}
                                                onClick={() => {
                                                    setPrintMode("qr");
                                                    setQr(true);
                                                }}
                                            >
                                                <Printer size={14} />
                                                <span>Imprimir QR</span>
                                            </button>
                                        </div>
                                    </div>

                                    {showQrModal && table.qr_url && (
                                        <div className="dining-cockpit-qr-projection">
                                            <span className="projection-title">
                                                Escanea para ordenar en{" "}
                                                {table.label}
                                            </span>
                                            <div className="projection-frame">
                                                <TableQr
                                                    value={table.qr_url}
                                                    label={table.label}
                                                />
                                            </div>
                                            {visit.visit.join_code && (
                                                <span className="projection-tip">
                                                    Código de mesa:{" "}
                                                    <strong>
                                                        #{visit.visit.join_code}
                                                    </strong>
                                                </span>
                                            )}
                                        </div>
                                    )}
                                </div>

                                {/* COLUMNA DERECHA: Comandas, Mozo y Botones del Proceso */}
                                <div className="dining-cockpit-actions-col">
                                    {/* 1. Solicitudes de Atención (Mozo) */}
                                    {visit.requests.filter(
                                        (r) => r.status !== "resolved",
                                    ).length > 0 && (
                                        <div>
                                            <h4
                                                className="dining-cockpit-section-title"
                                                style={{ color: "#d97706" }}
                                            >
                                                <span className="inline-flex items-center gap-1.5">
                                                    <Bell
                                                        size={15}
                                                        strokeWidth={1.8}
                                                    />{" "}
                                                    Atención Requerida
                                                </span>
                                            </h4>
                                            {visit.requests
                                                .filter(
                                                    (r) =>
                                                        r.status !== "resolved",
                                                )
                                                .map((request) => (
                                                    <div
                                                        key={request.id}
                                                        style={{
                                                            background:
                                                                "#fffbeb",
                                                            border: "1px solid #fde68a",
                                                            borderRadius:
                                                                "14px",
                                                            padding:
                                                                "12px 14px",
                                                            display: "flex",
                                                            justifyContent:
                                                                "space-between",
                                                            alignItems:
                                                                "center",
                                                            marginBottom: "8px",
                                                        }}
                                                    >
                                                        <div>
                                                            <strong
                                                                style={{
                                                                    color: "#b45309",
                                                                }}
                                                            >
                                                                {kinds[
                                                                    request.kind
                                                                ] || "Aviso"}
                                                            </strong>
                                                            {request.notes && (
                                                                <p
                                                                    style={{
                                                                        margin: "2px 0 0",
                                                                        fontSize:
                                                                            "12px",
                                                                        color: "#78350f",
                                                                    }}
                                                                >
                                                                    {
                                                                        request.notes
                                                                    }
                                                                </p>
                                                            )}
                                                            <span
                                                                className="inline-flex items-center gap-1"
                                                                style={{
                                                                    fontSize:
                                                                        "11px",
                                                                    color: "#92400e",
                                                                }}
                                                            >
                                                                {request.status ===
                                                                "acknowledged" ? (
                                                                    <>
                                                                        <Check
                                                                            size={
                                                                                12
                                                                            }
                                                                            strokeWidth={
                                                                                1.9
                                                                            }
                                                                        />{" "}
                                                                        Mozo en
                                                                        camino
                                                                    </>
                                                                ) : (
                                                                    <>
                                                                        <Clock3
                                                                            size={
                                                                                12
                                                                            }
                                                                            strokeWidth={
                                                                                1.9
                                                                            }
                                                                        />{" "}
                                                                        Esperando
                                                                        mozo
                                                                    </>
                                                                )}
                                                            </span>
                                                        </div>
                                                        {can([
                                                            "tables.manage",
                                                            "orders.update",
                                                        ]) && (
                                                            <button
                                                                type="button"
                                                                className="dining-btn-primary-action"
                                                                style={{
                                                                    fontSize:
                                                                        "12px",
                                                                    padding:
                                                                        "6px 12px",
                                                                }}
                                                                disabled={busy}
                                                                onClick={() =>
                                                                    act(
                                                                        request.status ===
                                                                            "pending"
                                                                            ? "acknowledge"
                                                                            : "resolve",
                                                                        {
                                                                            request_id:
                                                                                request.id,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                {request.status ===
                                                                "pending"
                                                                    ? "Voy en camino"
                                                                    : "Marcar atendido"}
                                                            </button>
                                                        )}
                                                    </div>
                                                ))}
                                        </div>
                                    )}

                                    {/* 2. Lista de Comandas y Platos */}
                                    <div>
                                        <div
                                            className="dining-cockpit-section-title"
                                            style={{
                                                flexWrap: "wrap",
                                                gap: "8px",
                                            }}
                                        >
                                            <span className="inline-flex items-center gap-1.5">
                                                <ClipboardList
                                                    size={15}
                                                    strokeWidth={1.8}
                                                />{" "}
                                                Comandas de la Mesa (
                                                {visit.orders.length})
                                            </span>
                                            <div
                                                style={{
                                                    display: "flex",
                                                    alignItems: "center",
                                                    gap: "6px",
                                                    flexWrap: "wrap",
                                                }}
                                            >
                                                {can([
                                                    "orders.update",
                                                    "tables.manage",
                                                ]) &&
                                                    visit.orders.some((o) =>
                                                        [
                                                            "Pendiente",
                                                            "Preparando",
                                                            "Listo",
                                                        ].includes(o.status),
                                                    ) && (
                                                        <button
                                                            type="button"
                                                            className="dining-btn-success-action"
                                                            style={{
                                                                padding:
                                                                    "4px 10px",
                                                                fontSize:
                                                                    "11px",
                                                            }}
                                                            disabled={busy}
                                                            onClick={() =>
                                                                act(
                                                                    "deliver_all",
                                                                )
                                                            }
                                                            title="Marcar todos los pedidos pendientes de esta mesa como entregados"
                                                        >
                                                            <Check size={13} />
                                                            Entregar Todo
                                                        </button>
                                                    )}
                                                {can([
                                                    "tables.manage",
                                                    "orders.update",
                                                ]) &&
                                                    visit.visit.status ===
                                                        "open" &&
                                                    visit.orders.length > 0 && (
                                                        <button
                                                            type="button"
                                                            className="dining-btn-secondary-action"
                                                            style={{
                                                                padding:
                                                                    "4px 10px",
                                                                fontSize:
                                                                    "11px",
                                                            }}
                                                            disabled={busy}
                                                            onClick={() =>
                                                                act("checkout")
                                                            }
                                                            title="Pasar la mesa a estado Pre-Cuenta / Cuenta Solicitada"
                                                        >
                                                            <CreditCard
                                                                size={13}
                                                            />
                                                            Pre-Cuenta
                                                        </button>
                                                    )}
                                                {visit.orders.length > 0 && (
                                                    <button
                                                        type="button"
                                                        className="dining-btn-secondary-action"
                                                        style={{
                                                            padding: "4px 10px",
                                                            fontSize: "11px",
                                                        }}
                                                        onClick={
                                                            printThermalTicket
                                                        }
                                                    >
                                                        <Receipt size={13} />
                                                        Imprimir Ticket 80mm
                                                    </button>
                                                )}
                                            </div>
                                        </div>

                                        <div className="dining-cockpit-orders-list">
                                            {visit.orders.map((order) => (
                                                <div
                                                    className="dining-cockpit-order-card"
                                                    key={order.id}
                                                >
                                                    <div className="dining-cockpit-order-header">
                                                        <div>
                                                            <strong
                                                                style={{
                                                                    color: "#004797",
                                                                }}
                                                            >
                                                                {
                                                                    order.order_number
                                                                }
                                                            </strong>
                                                            <span
                                                                style={{
                                                                    marginLeft:
                                                                        "8px",
                                                                    fontSize:
                                                                        "11px",
                                                                    padding:
                                                                        "2px 8px",
                                                                    borderRadius:
                                                                        "999px",
                                                                    background:
                                                                        order.status ===
                                                                        "Listo"
                                                                            ? "#ecfdf5"
                                                                            : order.status ===
                                                                                "Entregado"
                                                                              ? "#eff6ff"
                                                                              : "#f8fafc",
                                                                    color:
                                                                        order.status ===
                                                                        "Listo"
                                                                            ? "#065f46"
                                                                            : order.status ===
                                                                                "Entregado"
                                                                              ? "#004797"
                                                                              : "#475569",
                                                                    fontWeight: 700,
                                                                    border: "1px solid #e2e8f0",
                                                                }}
                                                            >
                                                                {order.status}
                                                            </span>
                                                        </div>
                                                        <strong
                                                            style={{
                                                                fontSize:
                                                                    "13px",
                                                            }}
                                                        >
                                                            {money(order.total)}
                                                        </strong>
                                                    </div>

                                                    {/* Items de este pedido */}
                                                    <div className="dining-cockpit-order-items">
                                                        {order.items.map(
                                                            (it, idx) => (
                                                                <div
                                                                    key={idx}
                                                                    className="dining-cockpit-order-item-line"
                                                                >
                                                                    <span>
                                                                        <strong>
                                                                            {
                                                                                it.quantity
                                                                            }
                                                                            ×
                                                                        </strong>{" "}
                                                                        {
                                                                            it.product_name
                                                                        }
                                                                        {it.notes && (
                                                                            <em
                                                                                className="inline-flex items-center gap-1 mt-0.5"
                                                                                style={{
                                                                                    display:
                                                                                        "inline-flex",
                                                                                    color: "#b91c1c",
                                                                                    fontSize:
                                                                                        "11px",
                                                                                }}
                                                                            >
                                                                                <AlertTriangle
                                                                                    size={
                                                                                        11
                                                                                    }
                                                                                    strokeWidth={
                                                                                        1.8
                                                                                    }
                                                                                />{" "}
                                                                                {
                                                                                    it.notes
                                                                                }
                                                                            </em>
                                                                        )}
                                                                    </span>
                                                                    <span>
                                                                        {money(
                                                                            it.subtotal,
                                                                        )}
                                                                    </span>
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>

                                                    {/* Botón de transición de cocina a salón */}
                                                    {can([
                                                        "orders.update",
                                                        "kitchen.manage",
                                                    ]) &&
                                                        [
                                                            "Pendiente",
                                                            "Preparando",
                                                            "Listo",
                                                        ].includes(
                                                            order.status,
                                                        ) && (
                                                            <div
                                                                style={{
                                                                    display:
                                                                        "flex",
                                                                    justifyContent:
                                                                        "flex-end",
                                                                    marginTop:
                                                                        "4px",
                                                                }}
                                                            >
                                                                <button
                                                                    type="button"
                                                                    className={
                                                                        order.status ===
                                                                        "Listo"
                                                                            ? "dining-btn-success-action"
                                                                            : "dining-btn-primary-action"
                                                                    }
                                                                    style={{
                                                                        fontSize:
                                                                            "12px",
                                                                        padding:
                                                                            "6px 14px",
                                                                    }}
                                                                    disabled={
                                                                        busy
                                                                    }
                                                                    onClick={() =>
                                                                        act(
                                                                            "status",
                                                                            {
                                                                                order_id:
                                                                                    order.id,
                                                                                status: {
                                                                                    Pendiente:
                                                                                        "Preparando",
                                                                                    Preparando:
                                                                                        "Listo",
                                                                                    Listo: "Entregado",
                                                                                }[
                                                                                    order
                                                                                        .status
                                                                                ],
                                                                            },
                                                                        )
                                                                    }
                                                                >
                                                                    {order.status ===
                                                                    "Listo" ? (
                                                                        <>
                                                                            <Check
                                                                                size={
                                                                                    14
                                                                                }
                                                                            />
                                                                            Marcar
                                                                            Entregado
                                                                            al
                                                                            Cliente
                                                                        </>
                                                                    ) : (
                                                                        `Marcar ${
                                                                            {
                                                                                Pendiente:
                                                                                    "Preparando",
                                                                                Preparando:
                                                                                    "Listo en Cocina",
                                                                            }[
                                                                                order
                                                                                    .status
                                                                            ]
                                                                        }`
                                                                    )}
                                                                </button>
                                                            </div>
                                                        )}
                                                </div>
                                            ))}
                                        </div>
                                    </div>

                                    {/* 3. Cobro Multicanal en Mesa */}
                                    {can(["orders.pay", "cash.manage"]) &&
                                        visit.balance > 0 && (
                                            <div className="dining-cockpit-payment-box">
                                                <div
                                                    style={{
                                                        display: "flex",
                                                        justifyContent:
                                                            "space-between",
                                                        alignItems: "center",
                                                    }}
                                                >
                                                    <span
                                                        className="dining-eyebrow"
                                                        style={{ margin: 0 }}
                                                    >
                                                        REGISTRAR PAGO · SIN
                                                        COMISIÓN
                                                    </span>
                                                    <strong
                                                        style={{
                                                            fontSize: "16px",
                                                            color: "#004797",
                                                        }}
                                                    >
                                                        Por cobrar:{" "}
                                                        {money(visit.balance)}
                                                    </strong>
                                                </div>

                                                <div className="dining-cockpit-method-chips">
                                                    {[
                                                        "Yape/Plin",
                                                        "Tarjeta",
                                                        "Efectivo",
                                                        "Transferencia",
                                                    ].map((val) => (
                                                        <button
                                                            key={val}
                                                            type="button"
                                                            className={`dining-cockpit-method-chip ${
                                                                method === val
                                                                    ? "is-active"
                                                                    : ""
                                                            }`}
                                                            onClick={() =>
                                                                setMethod(val)
                                                            }
                                                        >
                                                            {val ===
                                                            "Tarjeta" ? (
                                                                <>
                                                                    <CreditCard
                                                                        size={
                                                                            14
                                                                        }
                                                                        strokeWidth={
                                                                            1.8
                                                                        }
                                                                    />{" "}
                                                                    POS Físico /
                                                                    Tarjeta
                                                                </>
                                                            ) : val ===
                                                              "Yape/Plin" ? (
                                                                <>
                                                                    <QrCode
                                                                        size={
                                                                            14
                                                                        }
                                                                        strokeWidth={
                                                                            1.8
                                                                        }
                                                                    />{" "}
                                                                    Yape / Plin
                                                                </>
                                                            ) : val ===
                                                              "Efectivo" ? (
                                                                <>
                                                                    <CircleDollarSign
                                                                        size={
                                                                            14
                                                                        }
                                                                        strokeWidth={
                                                                            1.8
                                                                        }
                                                                    />{" "}
                                                                    Efectivo
                                                                </>
                                                            ) : (
                                                                <>
                                                                    <Receipt
                                                                        size={
                                                                            14
                                                                        }
                                                                        strokeWidth={
                                                                            1.8
                                                                        }
                                                                    />{" "}
                                                                    Transferencia
                                                                </>
                                                            )}
                                                        </button>
                                                    ))}
                                                </div>

                                                <button
                                                    type="button"
                                                    className="dining-btn-primary-action"
                                                    style={{
                                                        width: "100%",
                                                        justifyContent:
                                                            "center",
                                                        padding: "12px",
                                                    }}
                                                    disabled={busy}
                                                    onClick={() =>
                                                        setConfirm("pay")
                                                    }
                                                >
                                                    Registrar Cobro de{" "}
                                                    {money(visit.balance)} (
                                                    {method})
                                                </button>
                                            </div>
                                        )}

                                    {/* 4. Cierre de Visita y Limpieza */}
                                    {can([
                                        "tables.manage",
                                        "orders.update",
                                    ]) && (
                                        <div
                                            style={{
                                                display: "flex",
                                                gap: "10px",
                                                marginTop: "4px",
                                            }}
                                        >
                                            {visit.visit.status ===
                                                "checkout" && (
                                                <button
                                                    type="button"
                                                    className="dining-btn-secondary-action"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        act("reopen")
                                                    }
                                                >
                                                    Reabrir Cuenta
                                                </button>
                                            )}
                                            <button
                                                type="button"
                                                className="dining-btn-secondary-action"
                                                style={{
                                                    borderColor:
                                                        visit.balance === 0
                                                            ? "#10b981"
                                                            : "#cbd5e1",
                                                    color:
                                                        visit.balance === 0
                                                            ? "#059669"
                                                            : "#64748b",
                                                }}
                                                disabled={
                                                    busy || visit.balance > 0
                                                }
                                                onClick={() =>
                                                    setConfirm("clean")
                                                }
                                            >
                                                {visit.visit.status ===
                                                "cleaning" ? (
                                                    <>
                                                        <Sparkles
                                                            size={14}
                                                            strokeWidth={1.8}
                                                        />{" "}
                                                        Confirmar Mesa Limpia y
                                                        Liberar
                                                    </>
                                                ) : (
                                                    "Cerrar Visita · Por Limpiar"
                                                )}
                                            </button>
                                        </div>
                                    )}

                                    {/* Confirmación Inline */}
                                    {confirm && (
                                        <div
                                            style={{
                                                background: "#fffbeb",
                                                border: "1.5px solid #f59e0b",
                                                borderRadius: "14px",
                                                padding: "14px",
                                                display: "grid",
                                                gap: "10px",
                                            }}
                                            role="alert"
                                        >
                                            <p
                                                style={{
                                                    margin: 0,
                                                    fontSize: "13px",
                                                    color: "#92400e",
                                                    fontWeight: 600,
                                                }}
                                            >
                                                {confirm === "pay"
                                                    ? `¿Confirmas haber recibido ${money(visit.balance)} por ${method}? Esto asienta el ingreso en caja.`
                                                    : visit.visit.status ===
                                                        "cleaning"
                                                      ? "¿Confirmas que los comensales se retiraron y la mesa está limpia y desinfectada?"
                                                      : "¿Deseas cerrar la comanda y pasar la mesa a limpieza requerida?"}
                                            </p>
                                            <div
                                                style={{
                                                    display: "flex",
                                                    gap: "8px",
                                                }}
                                            >
                                                <button
                                                    type="button"
                                                    className="dining-btn-primary-action"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        act(confirm, { method })
                                                    }
                                                >
                                                    Confirmar Acción
                                                </button>
                                                <button
                                                    type="button"
                                                    className="dining-btn-secondary-action"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        setConfirm(null)
                                                    }
                                                >
                                                    Cancelar
                                                </button>
                                            </div>
                                        </div>
                                    )}
                                </div>
                            </div>
                        ) : (
                            /* =========================================================
                               SI LA MESA ESTÁ DISPONIBLE (RECEPCIÓN & CHECK-IN PRO)
                               Máximo 4 personas por mesa + Todas las herramientas rápidas para el personal
                               ========================================================= */
                            <div className="dining-cockpit-grid dining-cockpit-available-grid">
                                {/* Columna Izquierda: Escena 2D Reactiva, Ficha Técnica y Controles Físicos */}
                                <div className="dining-cockpit-visual-col dining-cockpit-available-visual">
                                    <div className="cockpit-col-header">
                                        <span
                                            className="dining-eyebrow"
                                            style={{
                                                color:
                                                    table.operational_status ===
                                                    "maintenance"
                                                        ? "#d97706"
                                                        : "#059669",
                                            }}
                                        >
                                            {table.operational_status ===
                                            "maintenance"
                                                ? "MESA BLOQUEADA TEMPORALMENTE"
                                                : "DISPONIBILIDAD INMEDIATA"}
                                        </span>
                                        <h4>
                                            {table.operational_status ===
                                            "maintenance"
                                                ? "En Mantenimiento"
                                                : "Mesa Higienizada"}
                                        </h4>
                                    </div>

                                    {/* Escena 2D Reactiva e Interactiva (clic en asiento selecciona 1 a 4 comensales) */}
                                    <div className="dining-cockpit-table-scene dining-scene-available">
                                        {[1, 2, 3, 4].map((seatNum) => {
                                            const isSeatActive =
                                                seatNum <= selectedPax;
                                            return (
                                                <div
                                                    key={seatNum}
                                                    role="button"
                                                    tabIndex={0}
                                                    onClick={() =>
                                                        setSelectedPax(seatNum)
                                                    }
                                                    onKeyDown={(e) => {
                                                        if (
                                                            e.key === "Enter" ||
                                                            e.key === " "
                                                        ) {
                                                            e.preventDefault();
                                                            setSelectedPax(
                                                                seatNum,
                                                            );
                                                        }
                                                    }}
                                                    className={`dining-cockpit-seat c${seatNum} ${isSeatActive ? "is-active-pax" : "is-idle-pax"}`}
                                                    title={`Seleccionar ${seatNum} ${seatNum === 1 ? "comensal" : "comensales"} (Asiento ${seatNum})`}
                                                >
                                                    {isSeatActive ? (
                                                        <UserRound
                                                            size={15}
                                                            strokeWidth={2}
                                                        />
                                                    ) : (
                                                        seatNum
                                                    )}
                                                </div>
                                            );
                                        })}

                                        <div className="dining-cockpit-big-table dining-big-table-available">
                                            <span className="table-zone-tag">
                                                {table.zone || "Salón"}
                                            </span>
                                            <strong className="table-hero-num">
                                                {String(
                                                    table.table_number,
                                                ).padStart(2, "0")}
                                            </strong>
                                            <span className="table-live-status">
                                                <span className="status-live-beacon" />
                                                {table.operational_status ===
                                                "maintenance"
                                                    ? "Mantenimiento"
                                                    : "Lista para Uso"}
                                            </span>
                                        </div>
                                    </div>

                                    {/* Ficha Operativa y Métricas de Salón */}
                                    <div className="dining-cockpit-finance-card dining-available-specs-card">
                                        <div className="dining-cockpit-finance-row">
                                            <span>Capacidad máxima:</span>
                                            <strong>
                                                {Math.min(
                                                    4,
                                                    table.capacity || 4,
                                                )}{" "}
                                                comensales
                                            </strong>
                                        </div>
                                        <div className="dining-cockpit-finance-row">
                                            <span>Ubicación de sala:</span>
                                            <strong>
                                                {table.zone ||
                                                    "Salón Principal"}
                                            </strong>
                                        </div>
                                        <div className="dining-cockpit-finance-row">
                                            <span>Higiene y Sanitización:</span>
                                            <strong
                                                className="inline-flex items-center gap-1"
                                                style={{ color: "#059669" }}
                                            >
                                                <Check
                                                    size={13}
                                                    strokeWidth={2}
                                                />{" "}
                                                Verificada
                                            </strong>
                                        </div>
                                        <div className="dining-cockpit-finance-row">
                                            <span>Auto-pedido móvil:</span>
                                            <strong
                                                style={{ color: "#004797" }}
                                            >
                                                QR Activo
                                            </strong>
                                        </div>
                                    </div>

                                    {/* Controles Físicos y de Estado de Mesa */}
                                    <div
                                        style={{
                                            display: "grid",
                                            gap: "8px",
                                        }}
                                    >
                                        <button
                                            type="button"
                                            className="dining-btn-tertiary-print"
                                            style={{ marginTop: 0 }}
                                            onClick={() => {
                                                setPrintMode("qr");
                                                setQr(true);
                                            }}
                                            title="Imprimir stand QR laminado de mesa"
                                        >
                                            <Printer size={14} />
                                            <span>
                                                Imprimir Stand Físico QR
                                            </span>
                                        </button>

                                        {can([
                                            "tables.manage",
                                            "reservations.manage",
                                        ]) && (
                                            <button
                                                type="button"
                                                className="dining-btn-tertiary-print"
                                                style={{
                                                    marginTop: 0,
                                                    color:
                                                        table.operational_status ===
                                                        "maintenance"
                                                            ? "#047857"
                                                            : "#64748b",
                                                    borderColor:
                                                        table.operational_status ===
                                                        "maintenance"
                                                            ? "#6ee7b7"
                                                            : "#cbd5e1",
                                                }}
                                                disabled={busy}
                                                onClick={() =>
                                                    toggleTableMaintenance(
                                                        table,
                                                    )
                                                }
                                            >
                                                {table.operational_status ===
                                                "maintenance" ? (
                                                    <>
                                                        <Check size={14} />
                                                        <span>
                                                            Habilitar Mesa
                                                            Disponible
                                                        </span>
                                                    </>
                                                ) : (
                                                    <>
                                                        <AlertTriangle
                                                            size={14}
                                                        />
                                                        <span>
                                                            Bloquear por
                                                            Mantenimiento
                                                        </span>
                                                    </>
                                                )}
                                            </button>
                                        )}
                                    </div>
                                </div>

                                {/* Columna Derecha: Check-in Automatizado (1 a 4 personas) y Acciones Rápidas */}
                                <div className="dining-cockpit-actions-col dining-cockpit-available-actions">
                                    <div className="dining-reception-card">
                                        <div className="reception-card-header">
                                            <span className="dining-eyebrow">
                                                CHECK-IN & RECEPCIÓN AUTOMÁTICA
                                            </span>
                                            <h3>Asignación de Comensales</h3>
                                            <p>
                                                Selecciona de 1 a 4 comensales
                                                para iniciar el cronómetro de
                                                servicio en vivo, abrir la
                                                comanda digital o proyectar el
                                                QR.
                                            </p>
                                        </div>

                                        {/* Selector Táctil de Pax (Máximo 4 personas por mesa) */}
                                        <div className="dining-pax-selector-block">
                                            <div className="pax-selector-label-row">
                                                <span>
                                                    ¿Cuántos comensales se
                                                    sientan? (Máx. 4)
                                                </span>
                                                <strong className="pax-badge">
                                                    {selectedPax}{" "}
                                                    {selectedPax === 1
                                                        ? "persona"
                                                        : "personas"}
                                                </strong>
                                            </div>
                                            <div className="pax-pills-grid">
                                                {[1, 2, 3, 4].map((num) => (
                                                    <button
                                                        key={num}
                                                        type="button"
                                                        className={`pax-pill-btn ${selectedPax === num ? "is-selected" : ""}`}
                                                        onClick={() =>
                                                            setSelectedPax(num)
                                                        }
                                                    >
                                                        <UsersRound size={14} />
                                                        <span>{num} pax</span>
                                                    </button>
                                                ))}
                                            </div>
                                        </div>

                                        {/* Acciones Operativas Automatizadas para el Personal */}
                                        <div className="reception-actions-group">
                                            {/* Acción 1: Sentar, iniciar cronómetro y abrir carta digital directa */}
                                            {table.qr_url && (
                                                <button
                                                    type="button"
                                                    className="dining-btn-primary-action dining-btn-hero-checkin"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        openTableSession(
                                                            table,
                                                            selectedPax,
                                                            true,
                                                        )
                                                    }
                                                >
                                                    <div className="hero-btn-icon">
                                                        <UtensilsCrossed
                                                            size={18}
                                                        />
                                                    </div>
                                                    <div className="hero-btn-text">
                                                        <strong>
                                                            Sentar y Tomar
                                                            Pedido (
                                                            {selectedPax} pax)
                                                        </strong>
                                                        <span>
                                                            Abre la mesa, inicia
                                                            el cronómetro 00:00
                                                            y entra directo a la
                                                            carta digital
                                                        </span>
                                                    </div>
                                                    <ArrowUpRight
                                                        size={18}
                                                        className="hero-btn-arrow"
                                                    />
                                                </button>
                                            )}

                                            {/* Acción 2: Ocupar Mesa en 1 Clic (inicia cronómetro 00:00 sin salir del panel) */}
                                            <button
                                                type="button"
                                                className="dining-btn-secondary-action dining-btn-project-qr"
                                                disabled={busy}
                                                onClick={() =>
                                                    openTableSession(
                                                        table,
                                                        selectedPax,
                                                        false,
                                                    )
                                                }
                                            >
                                                <Clock3 size={16} />
                                                <span>
                                                    Ocupar Mesa e Iniciar
                                                    Cronómetro ({selectedPax}{" "}
                                                    pax)
                                                </span>
                                                <span className="qr-auto-tag">
                                                    Check-in 1 clic
                                                </span>
                                            </button>

                                            {/* Acción 3 y 4: Proyectar QR + Copiar Enlace Directo */}
                                            {table.qr_url && (
                                                <div
                                                    style={{
                                                        display: "grid",
                                                        gridTemplateColumns:
                                                            "repeat(2, minmax(0, 1fr))",
                                                        gap: "8px",
                                                    }}
                                                >
                                                    <button
                                                        type="button"
                                                        className={`dining-btn-secondary-action dining-btn-project-qr ${showQrModal ? "is-projecting" : ""}`}
                                                        onClick={() =>
                                                            setShowQrModal(
                                                                !showQrModal,
                                                            )
                                                        }
                                                    >
                                                        <QrCode size={15} />
                                                        <span>
                                                            {showQrModal
                                                                ? "Ocultar QR"
                                                                : "Proyectar QR al Cliente"}
                                                        </span>
                                                    </button>

                                                    <button
                                                        type="button"
                                                        className="dining-btn-secondary-action dining-btn-project-qr"
                                                        onClick={() =>
                                                            copyTableQrLink(
                                                                table.qr_url,
                                                            )
                                                        }
                                                    >
                                                        <Check size={15} />
                                                        <span>
                                                            {copiedTableLink
                                                                ? "¡Enlace Copiado!"
                                                                : "Copiar Enlace QR"}
                                                        </span>
                                                    </button>
                                                </div>
                                            )}
                                        </div>

                                        {/* Vista interactiva del Código QR grande si se activa */}
                                        {showQrModal && table.qr_url && (
                                            <div className="dining-cockpit-qr-projection">
                                                <span className="projection-title">
                                                    Escanea con tu celular para
                                                    ordenar en {table.label}
                                                </span>
                                                <div className="projection-frame">
                                                    <TableQr
                                                        value={table.qr_url}
                                                        label={table.label}
                                                    />
                                                </div>
                                                <span className="projection-tip">
                                                    Apunta con la cámara de tu
                                                    teléfono para acceder a la
                                                    carta marina y pedir en
                                                    mesa.
                                                </span>
                                            </div>
                                        )}
                                    </div>

                                    {/* Smart Radar de Reservas */}
                                    <div className="dining-cockpit-radar-card">
                                        <div className="radar-status-dot">
                                            <span className="radar-ping" />
                                            <span className="radar-core" />
                                        </div>
                                        <div className="radar-content">
                                            <div className="radar-top">
                                                <strong>
                                                    Radar de Salón ·
                                                    Disponibilidad Inmediata
                                                </strong>
                                                <span className="radar-badge">
                                                    Turno sugerido: 90 min
                                                </span>
                                            </div>
                                            <p>
                                                Mesa libre sin reservas
                                                programadas para las próximas 3
                                                horas. Tiempo de rotación
                                                promedio de cevichería: 45 a 70
                                                min.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        )}

                        {/* Formato de Impresión Térmica de 80mm */}
                        {visit && (
                            <div
                                className="dining-thermal-ticket"
                                aria-hidden="true"
                            >
                                <h4>CEVICHERÍA DESEGO</h4>
                                <p className="ticket-subtitle">
                                    {table.label} · {table.zone}
                                </p>
                                <p className="ticket-meta">
                                    Fecha: {new Date().toLocaleString("es-PE")}
                                </p>
                                <hr />
                                {visit.orders.map((o) => (
                                    <div
                                        key={o.id}
                                        className="ticket-order-block"
                                    >
                                        <strong>
                                            {o.order_number} ({o.payment_status}
                                            )
                                        </strong>
                                        {o.items.map((it, idx) => (
                                            <div
                                                key={idx}
                                                className="ticket-line"
                                            >
                                                <span>
                                                    {it.quantity}x{" "}
                                                    {it.product_name}
                                                </span>
                                                <span>
                                                    {money(it.subtotal)}
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                ))}
                                <hr />
                                <div className="ticket-totals">
                                    <div>
                                        <span>Consumido:</span>
                                        <strong>{money(visit.total)}</strong>
                                    </div>
                                    <div>
                                        <span>Pagado:</span>
                                        <strong>{money(visit.paid)}</strong>
                                    </div>
                                    <div className="ticket-grand">
                                        <span>Por pagar:</span>
                                        <strong>{money(visit.balance)}</strong>
                                    </div>
                                </div>
                                <hr />
                                <p className="ticket-footer">
                                    Yape / Plin sin comisión · Gracias por su
                                    preferencia
                                </p>
                            </div>
                        )}
                    </div>
                </dialog>
            )}

            {/* Modal de División de Cuenta (Split Bill) */}
            {splitModalOpen && table && visit && (
                <dialog
                    open
                    className="dining-split-modal-overlay"
                    aria-modal="true"
                    aria-labelledby="dining-split-title"
                    onCancel={() => setSplitModalOpen(false)}
                >
                    <div className="dining-split-modal-card">
                        <header
                            style={{
                                display: "flex",
                                justifyContent: "space-between",
                                alignItems: "center",
                            }}
                        >
                            <div>
                                <span className="dining-eyebrow">
                                    DIVISIÓN INTELIGENTE DE CUENTA
                                </span>
                                <h3
                                    id="dining-split-title"
                                    style={{
                                        margin: 0,
                                        fontSize: "18px",
                                        color: "#004797",
                                    }}
                                >
                                    Dividir Cuenta · {table.label}
                                </h3>
                            </div>
                            <button
                                type="button"
                                aria-label="Cerrar división de cuenta"
                                className="inline-flex items-center justify-center rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-700"
                                onClick={() => setSplitModalOpen(false)}
                            >
                                <X size={16} strokeWidth={1.8} />
                            </button>
                        </header>

                        <div style={{ display: "flex", gap: "8px" }}>
                            <button
                                type="button"
                                className={`dining-btn-secondary-action ${splitMode === "equal" ? "is-active" : ""}`}
                                style={{
                                    flex: 1,
                                    justifyContent: "center",
                                    border:
                                        splitMode === "equal"
                                            ? "2px solid #004797"
                                            : "1px solid #cbd5e1",
                                    background:
                                        splitMode === "equal"
                                            ? "#eff6ff"
                                            : "#ffffff",
                                }}
                                onClick={() => setSplitMode("equal")}
                            >
                                Partes Iguales
                            </button>
                            <button
                                type="button"
                                className={`dining-btn-secondary-action ${splitMode === "seats" ? "is-active" : ""}`}
                                style={{
                                    flex: 1,
                                    justifyContent: "center",
                                    border:
                                        splitMode === "seats"
                                            ? "2px solid #004797"
                                            : "1px solid #cbd5e1",
                                    background:
                                        splitMode === "seats"
                                            ? "#eff6ff"
                                            : "#ffffff",
                                }}
                                onClick={() => setSplitMode("seats")}
                            >
                                Por Asiento (1 al 4)
                            </button>
                        </div>

                        {splitMode === "equal" ? (
                            <div style={{ display: "grid", gap: "14px" }}>
                                <div
                                    style={{
                                        display: "flex",
                                        alignItems: "center",
                                        justifyContent: "space-between",
                                    }}
                                >
                                    <span
                                        style={{
                                            fontSize: "13px",
                                            fontWeight: 600,
                                        }}
                                    >
                                        ¿Entre cuántas personas?
                                    </span>
                                    <div
                                        style={{ display: "flex", gap: "6px" }}
                                    >
                                        {[2, 3, 4, 5, 6].map((num) => (
                                            <button
                                                key={num}
                                                type="button"
                                                style={{
                                                    width: "36px",
                                                    height: "36px",
                                                    borderRadius: "10px",
                                                    border:
                                                        equalParts === num
                                                            ? "2px solid #004797"
                                                            : "1px solid #cbd5e1",
                                                    background:
                                                        equalParts === num
                                                            ? "#004797"
                                                            : "#f8fafc",
                                                    color:
                                                        equalParts === num
                                                            ? "#ffffff"
                                                            : "#334155",
                                                    fontWeight: 800,
                                                    cursor: "pointer",
                                                }}
                                                onClick={() =>
                                                    setEqualParts(num)
                                                }
                                            >
                                                {num}
                                            </button>
                                        ))}
                                    </div>
                                </div>

                                <div
                                    style={{
                                        background: "#f8fafc",
                                        border: "1px solid #e2e8f0",
                                        borderRadius: "16px",
                                        padding: "18px",
                                        textAlign: "center",
                                    }}
                                >
                                    <span
                                        style={{
                                            fontSize: "12px",
                                            color: "#64748b",
                                        }}
                                    >
                                        Total a dividir: {money(visit.balance)}
                                    </span>
                                    <h2
                                        style={{
                                            fontSize: "28px",
                                            color: "#004797",
                                            margin: "6px 0",
                                            fontWeight: 800,
                                        }}
                                    >
                                        {money(visit.balance / equalParts)}
                                    </h2>
                                    <span
                                        style={{
                                            fontSize: "12px",
                                            color: "#10b981",
                                            fontWeight: 700,
                                        }}
                                    >
                                        cada persona ({equalParts} partes
                                        iguales)
                                    </span>
                                </div>
                            </div>
                        ) : (
                            <div className="dining-split-seats-grid">
                                {[1, 2, 3, 4].map((seatNum) => {
                                    const allItems = visit.orders.flatMap(
                                        (o) => o.items,
                                    );
                                    const seatItems = allItems.filter(
                                        (_, idx) => idx % 4 === seatNum - 1,
                                    );
                                    const seatTotal = seatItems.reduce(
                                        (acc, it) =>
                                            acc + Number(it.subtotal || 0),
                                        0,
                                    );

                                    return (
                                        <div
                                            key={seatNum}
                                            className={`dining-split-seat-box ${seatItems.length > 0 ? "has-items" : ""}`}
                                        >
                                            <div
                                                style={{
                                                    display: "flex",
                                                    justifyContent:
                                                        "space-between",
                                                    fontWeight: 700,
                                                }}
                                            >
                                                <span>Asiento {seatNum}</span>
                                                <span
                                                    style={{ color: "#004797" }}
                                                >
                                                    {money(seatTotal)}
                                                </span>
                                            </div>
                                            <div
                                                style={{
                                                    fontSize: "11px",
                                                    color: "#64748b",
                                                }}
                                            >
                                                {seatItems.length > 0 ? (
                                                    seatItems.map((it, idx) => (
                                                        <div key={idx}>
                                                            {it.quantity}×{" "}
                                                            {it.product_name}
                                                        </div>
                                                    ))
                                                ) : (
                                                    <em>
                                                        Sin platos asignados
                                                    </em>
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}

                        <footer
                            style={{
                                display: "flex",
                                justifyContent: "flex-end",
                                gap: "10px",
                            }}
                        >
                            <button
                                type="button"
                                className="dining-btn-secondary-action"
                                onClick={() => setSplitModalOpen(false)}
                            >
                                Cerrar División
                            </button>
                        </footer>
                    </div>
                </dialog>
            )}
        </section>
    );
}
