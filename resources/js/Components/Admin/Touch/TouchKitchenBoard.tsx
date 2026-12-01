import React, { useEffect, useMemo, useState } from "react";
import { router } from "@inertiajs/react";
import { Check, ChefHat, Clock3, Flame } from "lucide-react";

interface KdsOrder {
    id: number;
    preparacion_id?: number;
    order_number: string;
    customer_name?: string;
    order_type?: string;
    item_summary: string;
    category?: string;
    table_label?: string;
    status: string;
    estado: string;
    next_status?: { value: string; label: string } | null;
    elapsed_minutes?: number;
    notes?: string;
}

interface KdsStation {
    id: number;
    nombre: string;
}

interface TouchKitchenBoardProps {
    orders?: KdsOrder[];
    stations?: KdsStation[];
}

type KitchenFilter = "activas" | "pendientes" | "preparando" | "listos";

export default function TouchKitchenBoard({
    orders = [],
    stations = [],
}: TouchKitchenBoardProps) {
    const [stationFilter, setStationFilter] = useState<string>("all");
    const [statusFilter, setStatusFilter] = useState<KitchenFilter>("activas");
    const [busyId, setBusyId] = useState<number | null>(null);
    const [feedback, setFeedback] = useState<{
        type: "ok" | "error";
        text: string;
    } | null>(null);

    useEffect(() => {
        const timer = window.setInterval(() => {
            router.reload({ only: ["data"] });
        }, 12000);
        return () => window.clearInterval(timer);
    }, []);

    const counts = useMemo(() => {
        let pendientes = 0;
        let preparando = 0;
        let listos = 0;
        for (const o of orders) {
            if (o.estado === "registrada" || o.estado === "aceptada") {
                pendientes++;
            } else if (o.estado === "en_preparacion") {
                preparando++;
            } else if (o.estado === "lista") {
                listos++;
            }
        }
        return {
            activas: pendientes + preparando + listos,
            pendientes,
            preparando,
            listos,
        };
    }, [orders]);

    const filteredOrders = useMemo(() => {
        return orders.filter((order) => {
            if (
                stationFilter !== "all" &&
                (order.category || "").toLowerCase() !==
                    stationFilter.toLowerCase()
            ) {
                return false;
            }
            if (statusFilter === "pendientes") {
                return (
                    order.estado === "registrada" ||
                    order.estado === "aceptada"
                );
            }
            if (statusFilter === "preparando") {
                return order.estado === "en_preparacion";
            }
            if (statusFilter === "listos") {
                return order.estado === "lista";
            }
            return order.estado !== "servida" && order.estado !== "cancelada";
        });
    }, [orders, stationFilter, statusFilter]);

    const advanceOrder = (order: KdsOrder) => {
        if (!order.next_status || busyId !== null) {
            return;
        }
        const prepId = Number(order.preparacion_id ?? order.id);
        setBusyId(prepId);
        setFeedback(null);
        router.post(
            "/admin/acciones/cocina",
            {
                action: "kitchen.status",
                preparacion_id: prepId,
                estado: order.next_status.value,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setFeedback({
                        type: "ok",
                        text: `${order.item_summary} actualizado a ${order.next_status?.label}.`,
                    });
                },
                onError: () => {
                    setFeedback({
                        type: "error",
                        text: "No se pudo actualizar la preparación. Se recargó la cola.",
                    });
                    router.reload({ only: ["data"] });
                },
                onFinish: () => setBusyId(null),
            },
        );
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
                        className={`dg-touch-pill ${statusFilter === "activas" ? "is-active" : ""}`}
                        onClick={() => setStatusFilter("activas")}
                    >
                        <span>En cola</span>
                        <b>{counts.activas}</b>
                    </button>
                    <button
                        type="button"
                        className={`dg-touch-pill ${statusFilter === "pendientes" ? "is-active" : ""}`}
                        onClick={() => setStatusFilter("pendientes")}
                    >
                        <span>Por hacer</span>
                        <b>{counts.pendientes}</b>
                    </button>
                    <button
                        type="button"
                        className={`dg-touch-pill ${statusFilter === "preparando" ? "is-active" : ""}`}
                        onClick={() => setStatusFilter("preparando")}
                    >
                        <span>En cocina</span>
                        <b>{counts.preparando}</b>
                    </button>
                    <button
                        type="button"
                        className={`dg-touch-pill ${statusFilter === "listos" ? "is-active" : ""}`}
                        onClick={() => setStatusFilter("listos")}
                    >
                        <span>Listos para pase</span>
                        <b>{counts.listos}</b>
                    </button>
                </div>

                {stations.length > 1 && (
                    <div className="dg-touch-pills">
                        <button
                            type="button"
                            className={`dg-touch-pill ${stationFilter === "all" ? "is-active" : ""}`}
                            onClick={() => setStationFilter("all")}
                        >
                            Todas las áreas
                        </button>
                        {stations.map((st) => (
                            <button
                                key={st.id}
                                type="button"
                                className={`dg-touch-pill ${stationFilter === st.nombre ? "is-active" : ""}`}
                                onClick={() => setStationFilter(st.nombre)}
                            >
                                {st.nombre}
                            </button>
                        ))}
                    </div>
                )}
            </div>

            {filteredOrders.length === 0 ? (
                <div className="dg-touch-empty">
                    <ChefHat size={42} />
                    <strong>Sin comandas pendientes en esta vista</strong>
                    <span>
                        Los pedidos nuevos de mesa, recojo y delivery aparecerán
                        aquí automáticamente.
                    </span>
                </div>
            ) : (
                <div className="dg-touch-grid">
                    {filteredOrders.map((order) => {
                        const prepId = Number(order.preparacion_id ?? order.id);
                        const elapsed = Number(order.elapsed_minutes ?? 0);
                        const isLate = elapsed >= 20;
                        const isWarn = elapsed >= 10 && elapsed < 20;
                        const isReady = order.estado === "lista";

                        const cardTone = isReady
                            ? "is-ready"
                            : isLate
                              ? "is-danger"
                              : isWarn
                                ? "is-urgent"
                                : "";

                        const ctaClass = isReady
                            ? "is-emerald"
                            : order.estado === "en_preparacion"
                              ? "is-amber"
                              : "is-primary";

                        return (
                            <article
                                key={prepId}
                                className={`dg-touch-card ${cardTone}`}
                            >
                                <div className="dg-touch-card-head">
                                    <div>
                                        <div className="dg-touch-card-title">
                                            {order.table_label ||
                                                order.customer_name ||
                                                "Salón"}
                                        </div>
                                        <div className="dg-touch-card-sub">
                                            {order.order_number}
                                            {order.category
                                                ? ` · ${order.category}`
                                                : ""}
                                        </div>
                                    </div>
                                    <span
                                        className={`dg-touch-badge ${
                                            isReady
                                                ? "is-green"
                                                : isLate
                                                  ? "is-red"
                                                  : isWarn
                                                    ? "is-amber"
                                                    : "is-blue"
                                        }`}
                                    >
                                        <Clock3 size={13} />
                                        {elapsed} min
                                    </span>
                                </div>

                                <div className="dg-touch-dish-main">
                                    {order.item_summary}
                                </div>

                                {order.notes && order.notes.trim() !== "" && (
                                    <div className="dg-touch-note-alert">
                                        Nota: {order.notes}
                                    </div>
                                )}

                                {order.next_status && (
                                    <button
                                        type="button"
                                        className={`dg-touch-cta ${ctaClass}`}
                                        disabled={busyId === prepId}
                                        onClick={() => advanceOrder(order)}
                                    >
                                        {isReady ? (
                                            <Check size={20} />
                                        ) : (
                                            <Flame size={20} />
                                        )}
                                        <span>
                                            {busyId === prepId
                                                ? "Guardando..."
                                                : order.next_status.label}
                                        </span>
                                    </button>
                                )}
                            </article>
                        );
                    })}
                </div>
            )}
        </>
    );
}
