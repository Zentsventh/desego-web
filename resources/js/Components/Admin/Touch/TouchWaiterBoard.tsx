import React, { useEffect, useMemo, useRef, useState } from "react";
import {
    Bell,
    Check,
    CreditCard,
    Plus,
    Receipt,
    Sparkles,
    UtensilsCrossed,
    X,
} from "lucide-react";
import { diningApi } from "../../../lib/dining";
import { money } from "../../Restaurant/ShopParts";

interface CatalogProduct {
    id: number | string;
    name: string;
    category?: string;
    price: number | string;
    can_order?: boolean;
}

interface DiningRequest {
    id: number;
    kind: string;
    status: string;
    notes?: string | null;
}

interface DiningOrderItem {
    id: number;
    quantity: number;
    product_name: string;
    notes?: string | null;
}

interface DiningOrder {
    id: number;
    order_number: string;
    status: string;
    total: number | string;
    items: DiningOrderItem[];
}

interface DiningVisit {
    visit: {
        id: number;
        status: string;
    };
    orders: DiningOrder[];
    requests: DiningRequest[];
    balance: number;
    total: number;
    paid: number;
}

interface DiningTable {
    id: number;
    label: string;
    table_number: number;
    operational_status: string;
    zone?: string | null;
    capacity?: number;
    visit?: DiningVisit | null;
}

interface TouchWaiterBoardProps {
    catalogProducts?: CatalogProduct[];
    canClean?: boolean;
    canOrder?: boolean;
}

type TableFilter = "all" | "occupied" | "available" | "alerts";

export default function TouchWaiterBoard({
    catalogProducts = [],
    canClean = true,
    canOrder = true,
}: TouchWaiterBoardProps) {
    const [tables, setTables] = useState<DiningTable[]>([]);
    const [loading, setLoading] = useState(true);
    const [filter, setFilter] = useState<TableFilter>("all");
    const [selectedTableId, setSelectedTableId] = useState<number | null>(null);
    const [posMode, setPosMode] = useState(false);
    const [posCategory, setPosCategory] = useState<string>("all");
    const [posSearch, setPosSearch] = useState("");
    const [posCart, setPosCart] = useState<Record<number, number>>({});
    const [busy, setBusy] = useState(false);
    const [feedback, setFeedback] = useState<{
        type: "ok" | "error";
        text: string;
    } | null>(null);
    const dialogRef = useRef<HTMLDialogElement>(null);

    const refreshFloor = async () => {
        try {
            const res = await diningApi<{ tables?: DiningTable[] }>("floor");
            if (Array.isArray(res.tables)) {
                setTables(res.tables);
            }
        } catch (err) {
            setFeedback({
                type: "error",
                text:
                    err instanceof Error
                        ? err.message
                        : "No se pudo sincronizar el salón.",
            });
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        let active = true;
        const load = async () => {
            try {
                const res = await diningApi<{ tables?: DiningTable[] }>(
                    "floor",
                );
                if (active && Array.isArray(res.tables)) {
                    setTables(res.tables);
                }
            } catch {
                // Handled gracefully
            } finally {
                if (active) {
                    setLoading(false);
                }
            }
        };
        load();
        const timer = window.setInterval(load, 10000);
        return () => {
            active = false;
            window.clearInterval(timer);
        };
    }, []);

    const selectedTable = useMemo(
        () => tables.find((t) => t.id === selectedTableId) ?? null,
        [tables, selectedTableId],
    );

    useEffect(() => {
        const dialog = dialogRef.current;
        if (!dialog) {
            return;
        }
        if (selectedTable && !dialog.open) {
            dialog.showModal();
        } else if (!selectedTable && dialog.open) {
            dialog.close();
        }
    }, [selectedTable]);

    const closeModal = () => {
        setSelectedTableId(null);
        setPosMode(false);
        setPosCart({});
        setPosSearch("");
    };

    const categories = useMemo(() => {
        const set = new Set<string>();
        for (const p of catalogProducts) {
            if (p.category && p.can_order !== false) {
                set.add(p.category);
            }
        }
        return Array.from(set);
    }, [catalogProducts]);

    const filteredPosProducts = useMemo(() => {
        const q = posSearch.trim().toLowerCase();
        return catalogProducts.filter((p) => {
            if (p.can_order === false) {
                return false;
            }
            if (posCategory !== "all" && p.category !== posCategory) {
                return false;
            }
            if (q && !p.name.toLowerCase().includes(q)) {
                return false;
            }
            return true;
        });
    }, [catalogProducts, posCategory, posSearch]);

    const hasAlert = (table: DiningTable): boolean => {
        const reqs = table.visit?.requests || [];
        const orders = table.visit?.orders || [];
        const hasReq = reqs.some(
            (r) => r.status === "pending" || r.status === "pendiente",
        );
        const hasReady = orders.some((o) =>
            ["Listo", "listo", "lista"].includes(o.status),
        );
        return hasReq || hasReady || table.operational_status === "checkout";
    };

    const counts = useMemo(() => {
        let occupied = 0;
        let available = 0;
        let alerts = 0;
        for (const t of tables) {
            if (
                t.operational_status === "open" ||
                t.operational_status === "checkout"
            ) {
                occupied++;
            } else if (t.operational_status === "available") {
                available++;
            }
            if (hasAlert(t)) {
                alerts++;
            }
        }
        return { all: tables.length, occupied, available, alerts };
    }, [tables]);

    const visibleTables = useMemo(() => {
        return tables.filter((t) => {
            if (filter === "occupied") {
                return (
                    t.operational_status === "open" ||
                    t.operational_status === "checkout"
                );
            }
            if (filter === "available") {
                return t.operational_status === "available";
            }
            if (filter === "alerts") {
                return hasAlert(t);
            }
            return true;
        });
    }, [tables, filter]);

    const runAction = async (
        payload: Record<string, unknown>,
        successMessage: string,
        closeAfter = false,
    ) => {
        setBusy(true);
        setFeedback(null);
        try {
            await diningApi("actions", { method: "POST", body: payload });
            await refreshFloor();
            setFeedback({ type: "ok", text: successMessage });
            if (closeAfter) {
                closeModal();
            }
        } catch (err) {
            setFeedback({
                type: "error",
                text:
                    err instanceof Error
                        ? err.message
                        : "No se pudo completar la acción.",
            });
        } finally {
            setBusy(false);
        }
    };

    const updateCartQty = (productId: number, delta: number) => {
        setPosCart((prev) => {
            const nextQty = Math.max(0, (prev[productId] || 0) + delta);
            const next = { ...prev };
            if (nextQty === 0) {
                delete next[productId];
            } else {
                next[productId] = nextQty;
            }
            return next;
        });
    };

    const posItemsArray = useMemo(() => {
        return Object.entries(posCart).map(([id, quantity]) => {
            const prod = catalogProducts.find(
                (p) => Number(p.id) === Number(id),
            );
            return {
                id: Number(id),
                name: prod?.name || `Plato #${id}`,
                price: Number(prod?.price ?? 0),
                quantity,
            };
        });
    }, [posCart, catalogProducts]);

    const posTotal = useMemo(
        () =>
            posItemsArray.reduce(
                (acc, item) => acc + item.price * item.quantity,
                0,
            ),
        [posItemsArray],
    );

    const submitPosOrder = async () => {
        if (!selectedTable || posItemsArray.length === 0) {
            return;
        }
        await runAction(
            {
                action: "quick_order",
                table_id: selectedTable.id,
                session_id: selectedTable.visit?.visit?.id || 0,
                items: posItemsArray.map((i) => ({
                    variante_id: i.id,
                    cantidad: i.quantity,
                })),
            },
            `Comanda enviada a cocina para ${selectedTable.label}.`,
            true,
        );
    };

    const statusBadge = (table: DiningTable) => {
        if (table.operational_status === "available") {
            return <span className="dg-touch-badge is-green">Libre</span>;
        }
        if (table.operational_status === "cleaning") {
            return <span className="dg-touch-badge is-amber">Por limpiar</span>;
        }
        if (table.operational_status === "checkout") {
            return <span className="dg-touch-badge is-red">Pidió cuenta</span>;
        }
        if (table.operational_status === "maintenance") {
            return <span className="dg-touch-badge is-slate">Inactiva</span>;
        }
        return <span className="dg-touch-badge is-blue">En servicio</span>;
    };

    return (
        <>
            {feedback && (
                <output
                    className={`dg-touch-feedback ${feedback.type === "ok" ? "is-ok" : "is-error"}`}
                >
                    <span>{feedback.text}</span>
                </output>
            )}

            <div className="dg-touch-filterbar">
                <div className="dg-touch-pills">
                    <button
                        type="button"
                        className={`dg-touch-pill ${filter === "all" ? "is-active" : ""}`}
                        onClick={() => setFilter("all")}
                    >
                        <span>Todas</span>
                        <b>{counts.all}</b>
                    </button>
                    <button
                        type="button"
                        className={`dg-touch-pill ${filter === "occupied" ? "is-active" : ""}`}
                        onClick={() => setFilter("occupied")}
                    >
                        <span>Ocupadas</span>
                        <b>{counts.occupied}</b>
                    </button>
                    <button
                        type="button"
                        className={`dg-touch-pill ${filter === "available" ? "is-active" : ""}`}
                        onClick={() => setFilter("available")}
                    >
                        <span>Libres</span>
                        <b>{counts.available}</b>
                    </button>
                    <button
                        type="button"
                        className={`dg-touch-pill ${filter === "alerts" ? "is-active" : ""}`}
                        onClick={() => setFilter("alerts")}
                    >
                        <span>Alertas</span>
                        <b>{counts.alerts}</b>
                    </button>
                </div>
            </div>

            {loading ? (
                <output className="dg-touch-empty">
                    <strong>Cargando mesas del salón...</strong>
                </output>
            ) : (
                <div className="dg-touch-grid-tables">
                    {visibleTables.map((table) => {
                        const alert = hasAlert(table);
                        const visit = table.visit;
                        const statusClass =
                            table.operational_status === "available"
                                ? "is-available"
                                : table.operational_status === "cleaning"
                                  ? "is-cleaning"
                                  : table.operational_status === "checkout"
                                    ? "is-checkout"
                                    : table.operational_status === "open"
                                      ? "is-open"
                                      : "";

                        return (
                            <button
                                key={table.id}
                                type="button"
                                className={`dg-touch-table-btn ${statusClass} ${alert ? "is-alert" : ""}`}
                                onClick={() => {
                                    setSelectedTableId(table.id);
                                    setPosMode(false);
                                    setPosCart({});
                                }}
                            >
                                <div className="dg-touch-card-head">
                                    <span className="dg-touch-table-num">
                                        {table.label}
                                    </span>
                                    {statusBadge(table)}
                                </div>

                                {visit ? (
                                    <div>
                                        <div className="dg-touch-card-title">
                                            {money(visit.balance)}
                                        </div>
                                        <div className="dg-touch-card-sub">
                                            {visit.orders.length} pedido(s)
                                            {alert
                                                ? " · ¡Requiere atención!"
                                                : ""}
                                        </div>
                                    </div>
                                ) : (
                                    <div className="dg-touch-card-sub">
                                        {table.capacity ?? 4} personas ·{" "}
                                        {table.zone || "Salón"}
                                    </div>
                                )}
                            </button>
                        );
                    })}
                </div>
            )}

            <dialog
                ref={dialogRef}
                className="dg-touch-dialog"
                onClose={closeModal}
                aria-label="Acciones rápidas de mesa"
            >
                {selectedTable && (
                    <>
                        <header className="dg-touch-dialog-head">
                            <div>
                                <div className="dg-touch-card-title">
                                    {selectedTable.label}
                                </div>
                                <div className="dg-touch-card-sub">
                                    {selectedTable.zone || "Salón principal"} ·{" "}
                                    {selectedTable.capacity ?? 4} personas
                                </div>
                            </div>
                            <button
                                type="button"
                                className="dg-touch-btn-ghost"
                                onClick={closeModal}
                                aria-label="Cerrar panel de mesa"
                            >
                                <X size={18} />
                            </button>
                        </header>

                        <div className="dg-touch-dialog-body">
                            {posMode ? (
                                <>
                                    <div className="dg-touch-card-head">
                                        <button
                                            type="button"
                                            className="dg-touch-btn-ghost"
                                            onClick={() => setPosMode(false)}
                                        >
                                            ← Volver a acciones
                                        </button>
                                        <strong>
                                            {posItemsArray.reduce(
                                                (a, i) => a + i.quantity,
                                                0,
                                            )}{" "}
                                            platos · {money(posTotal)}
                                        </strong>
                                    </div>

                                    <input
                                        type="search"
                                        className="dg-touch-input"
                                        placeholder="Buscar ceviche, arroz, bebida..."
                                        value={posSearch}
                                        onChange={(e) =>
                                            setPosSearch(e.target.value)
                                        }
                                    />

                                    <div className="dg-touch-pills">
                                        <button
                                            type="button"
                                            className={`dg-touch-pill ${posCategory === "all" ? "is-active" : ""}`}
                                            onClick={() =>
                                                setPosCategory("all")
                                            }
                                        >
                                            Todos
                                        </button>
                                        {categories.map((cat) => (
                                            <button
                                                key={cat}
                                                type="button"
                                                className={`dg-touch-pill ${posCategory === cat ? "is-active" : ""}`}
                                                onClick={() =>
                                                    setPosCategory(cat)
                                                }
                                            >
                                                {cat}
                                            </button>
                                        ))}
                                    </div>

                                    <div className="dg-touch-pos-grid">
                                        {filteredPosProducts.map((prod) => {
                                            const pid = Number(prod.id);
                                            const qty = posCart[pid] || 0;
                                            return (
                                                <div
                                                    key={pid}
                                                    className={`dg-touch-pos-item ${qty > 0 ? "is-selected" : ""}`}
                                                >
                                                    <strong>{prod.name}</strong>
                                                    <span>
                                                        {money(prod.price)}
                                                    </span>
                                                    <div className="dg-touch-cta-grid">
                                                        <button
                                                            type="button"
                                                            className="dg-touch-btn-ghost"
                                                            onClick={() =>
                                                                updateCartQty(
                                                                    pid,
                                                                    -1,
                                                                )
                                                            }
                                                            disabled={qty === 0}
                                                            aria-label={`Quitar ${prod.name}`}
                                                        >
                                                            -
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="dg-touch-btn-ghost"
                                                            onClick={() =>
                                                                updateCartQty(
                                                                    pid,
                                                                    1,
                                                                )
                                                            }
                                                            aria-label={`Agregar ${prod.name}`}
                                                        >
                                                            +
                                                            {qty > 0
                                                                ? ` (${qty})`
                                                                : ""}
                                                        </button>
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>

                                    <button
                                        type="button"
                                        className="dg-touch-cta is-primary"
                                        disabled={
                                            busy || posItemsArray.length === 0
                                        }
                                        onClick={submitPosOrder}
                                    >
                                        <Check size={20} />
                                        <span>
                                            {busy
                                                ? "Enviando comanda..."
                                                : `Enviar comanda (${money(posTotal)})`}
                                        </span>
                                    </button>
                                </>
                            ) : (
                                <>
                                    {selectedTable.operational_status ===
                                        "available" && (
                                        <div className="dg-touch-cta-grid">
                                            <button
                                                type="button"
                                                className="dg-touch-cta is-primary"
                                                disabled={busy}
                                                onClick={() =>
                                                    runAction(
                                                        {
                                                            action: "open_table",
                                                            table_id:
                                                                selectedTable.id,
                                                        },
                                                        `${selectedTable.label} abierta.`,
                                                    )
                                                }
                                            >
                                                <UtensilsCrossed size={20} />
                                                <span>Abrir mesa</span>
                                            </button>

                                            {canOrder &&
                                                catalogProducts.length > 0 && (
                                                    <button
                                                        type="button"
                                                        className="dg-touch-cta is-emerald"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            setPosMode(true)
                                                        }
                                                    >
                                                        <Plus size={20} />
                                                        <span>
                                                            Abrir y tomar pedido
                                                        </span>
                                                    </button>
                                                )}
                                        </div>
                                    )}

                                    {selectedTable.operational_status ===
                                        "cleaning" &&
                                        canClean && (
                                            <button
                                                type="button"
                                                className="dg-touch-cta is-emerald"
                                                disabled={busy}
                                                onClick={() =>
                                                    runAction(
                                                        {
                                                            action: "clean",
                                                            table_id:
                                                                selectedTable.id,
                                                        },
                                                        `${selectedTable.label} marcada como limpia y disponible.`,
                                                        true,
                                                    )
                                                }
                                            >
                                                <Sparkles size={20} />
                                                <span>
                                                    Marcar mesa limpia y lista
                                                </span>
                                            </button>
                                        )}

                                    {selectedTable.visit && (
                                        <>
                                            <div className="dg-touch-summary-strip">
                                                <div className="dg-touch-stat">
                                                    <span>Consumo</span>
                                                    <strong>
                                                        {money(
                                                            selectedTable.visit
                                                                .total,
                                                        )}
                                                    </strong>
                                                </div>
                                                <div className="dg-touch-stat is-brand">
                                                    <span>Saldo pendiente</span>
                                                    <strong>
                                                        {money(
                                                            selectedTable.visit
                                                                .balance,
                                                        )}
                                                    </strong>
                                                </div>
                                            </div>

                                            <div className="dg-touch-cta-grid">
                                                {canOrder &&
                                                    catalogProducts.length >
                                                        0 && (
                                                        <button
                                                            type="button"
                                                            className="dg-touch-cta is-primary"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                setPosMode(true)
                                                            }
                                                        >
                                                            <Plus size={20} />
                                                            <span>
                                                                Tomar pedido
                                                            </span>
                                                        </button>
                                                    )}

                                                {selectedTable.visit.requests
                                                    .filter(
                                                        (r) =>
                                                            r.status ===
                                                                "pending" ||
                                                            r.status ===
                                                                "pendiente",
                                                    )
                                                    .slice(0, 1)
                                                    .map((req) => (
                                                        <button
                                                            key={req.id}
                                                            type="button"
                                                            className="dg-touch-cta is-amber"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                runAction(
                                                                    {
                                                                        action: "resolve",
                                                                        request_id:
                                                                            req.id,
                                                                    },
                                                                    `Llamado atendido en ${selectedTable.label}.`,
                                                                )
                                                            }
                                                        >
                                                            <Bell size={20} />
                                                            <span>
                                                                Atender llamado
                                                            </span>
                                                        </button>
                                                    ))}

                                                {selectedTable.visit.orders
                                                    .length > 0 && (
                                                    <button
                                                        type="button"
                                                        className="dg-touch-cta is-emerald"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            runAction(
                                                                {
                                                                    action: "deliver_all",
                                                                    session_id:
                                                                        selectedTable
                                                                            .visit
                                                                            ?.visit
                                                                            .id,
                                                                },
                                                                `Platos marcados como servidos en ${selectedTable.label}.`,
                                                            )
                                                        }
                                                    >
                                                        <Check size={20} />
                                                        <span>
                                                            Entregar platos
                                                        </span>
                                                    </button>
                                                )}

                                                {selectedTable.operational_status !==
                                                    "checkout" &&
                                                    selectedTable.visit
                                                        .balance > 0 && (
                                                        <button
                                                            type="button"
                                                            className="dg-touch-cta is-outline"
                                                            disabled={busy}
                                                            onClick={() =>
                                                                runAction(
                                                                    {
                                                                        action: "checkout",
                                                                        session_id:
                                                                            selectedTable
                                                                                .visit
                                                                                ?.visit
                                                                                .id,
                                                                    },
                                                                    `Cuenta solicitada para ${selectedTable.label}.`,
                                                                )
                                                            }
                                                        >
                                                            <Receipt
                                                                size={20}
                                                            />
                                                            <span>
                                                                Solicitar cuenta
                                                            </span>
                                                        </button>
                                                    )}

                                                {selectedTable.visit.balance <=
                                                    0.01 && (
                                                    <button
                                                        type="button"
                                                        className="dg-touch-cta is-outline"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            runAction(
                                                                {
                                                                    action: "close",
                                                                    session_id:
                                                                        selectedTable
                                                                            .visit
                                                                            ?.visit
                                                                            .id,
                                                                },
                                                                `${selectedTable.label} cerrada y pasada a limpieza.`,
                                                                true,
                                                            )
                                                        }
                                                    >
                                                        <CreditCard size={20} />
                                                        <span>Cerrar mesa</span>
                                                    </button>
                                                )}
                                            </div>

                                            {selectedTable.visit.orders.length >
                                                0 && (
                                                <div className="dg-touch-card">
                                                    <strong>
                                                        Pedidos de la mesa
                                                    </strong>
                                                    {selectedTable.visit.orders.map(
                                                        (ord) => (
                                                            <div
                                                                key={ord.id}
                                                                className="dg-touch-card-sub"
                                                            >
                                                                <strong>
                                                                    {
                                                                        ord.order_number
                                                                    }
                                                                </strong>{" "}
                                                                ({ord.status}) —{" "}
                                                                {(
                                                                    ord.items ||
                                                                    []
                                                                )
                                                                    .map(
                                                                        (it) =>
                                                                            `${it.quantity}x ${it.product_name}`,
                                                                    )
                                                                    .join(", ")}
                                                            </div>
                                                        ),
                                                    )}
                                                </div>
                                            )}
                                        </>
                                    )}
                                </>
                            )}
                        </div>
                    </>
                )}
            </dialog>
        </>
    );
}
