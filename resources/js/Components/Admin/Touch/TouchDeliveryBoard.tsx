import React, { useMemo, useState } from "react";
import { router } from "@inertiajs/react";
import {
    Check,
    CircleDollarSign,
    MapPin,
    Package,
    Phone,
    Truck,
} from "lucide-react";
import { money } from "../../Restaurant/ShopParts";

interface DeliveryOrder {
    id: number;
    order_number: string;
    customer_name?: string;
    recipient_phone?: string;
    address_line?: string;
    zone?: string;
    courier_user_id?: number | null;
    courier_name?: string;
    delivery_status: string;
    status: string;
    total: number;
    payment_status?: string;
}

interface Courier {
    empleado_id?: number;
    id?: number;
    nombre?: string;
    name?: string;
}

interface TouchDeliveryBoardProps {
    orders?: DeliveryOrder[];
    couriers?: Courier[];
}

type DeliveryFilter = "activos" | "por_empaquetar" | "en_ruta" | "entregados";

export default function TouchDeliveryBoard({
    orders = [],
    couriers = [],
}: TouchDeliveryBoardProps) {
    const [filter, setFilter] = useState<DeliveryFilter>("activos");
    const [selectedCouriers, setSelectedCouriers] = useState<
        Record<number, number>
    >({});
    const [busyId, setBusyId] = useState<number | null>(null);
    const [feedback, setFeedback] = useState<{
        type: "ok" | "error";
        text: string;
    } | null>(null);

    const counts = useMemo(() => {
        let porEmpaquetar = 0;
        let enRuta = 0;
        let entregados = 0;
        for (const o of orders) {
            if (o.status === "entregado") {
                entregados++;
            } else if (o.status === "en_ruta") {
                enRuta++;
            } else if (o.status !== "cancelado") {
                porEmpaquetar++;
            }
        }
        return {
            activos: porEmpaquetar + enRuta,
            por_empaquetar: porEmpaquetar,
            en_ruta: enRuta,
            entregados,
        };
    }, [orders]);

    const visibleOrders = useMemo(() => {
        return orders.filter((o) => {
            if (filter === "por_empaquetar") {
                return (
                    o.status !== "en_ruta" &&
                    o.status !== "entregado" &&
                    o.status !== "cancelado"
                );
            }
            if (filter === "en_ruta") {
                return o.status === "en_ruta";
            }
            if (filter === "entregados") {
                return o.status === "entregado";
            }
            return o.status !== "entregado" && o.status !== "cancelado";
        });
    }, [orders, filter]);

    const runAction = (
        orderId: number,
        payload: Record<string, string | number | boolean | null | undefined>,
        okText: string,
    ) => {
        setBusyId(orderId);
        setFeedback(null);
        router.post("/admin/acciones/delivery", payload, {
            preserveScroll: true,
            onSuccess: () => setFeedback({ type: "ok", text: okText }),
            onError: () =>
                setFeedback({
                    type: "error",
                    text: "No se pudo actualizar el despacho. Verifica el estado o repartidor.",
                }),
            onFinish: () => setBusyId(null),
        });
    };

    const defaultCourierId = Number(
        couriers[0]?.empleado_id ?? couriers[0]?.id ?? 0,
    );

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
                        className={`dg-touch-pill ${filter === "activos" ? "is-active" : ""}`}
                        onClick={() => setFilter("activos")}
                    >
                        <span>Activos</span>
                        <b>{counts.activos}</b>
                    </button>
                    <button
                        type="button"
                        className={`dg-touch-pill ${filter === "por_empaquetar" ? "is-active" : ""}`}
                        onClick={() => setFilter("por_empaquetar")}
                    >
                        <span>Por salir</span>
                        <b>{counts.por_empaquetar}</b>
                    </button>
                    <button
                        type="button"
                        className={`dg-touch-pill ${filter === "en_ruta" ? "is-active" : ""}`}
                        onClick={() => setFilter("en_ruta")}
                    >
                        <span>En ruta</span>
                        <b>{counts.en_ruta}</b>
                    </button>
                    <button
                        type="button"
                        className={`dg-touch-pill ${filter === "entregados" ? "is-active" : ""}`}
                        onClick={() => setFilter("entregados")}
                    >
                        <span>Entregados</span>
                        <b>{counts.entregados}</b>
                    </button>
                </div>
            </div>

            {visibleOrders.length === 0 ? (
                <div className="dg-touch-empty">
                    <Truck size={42} />
                    <strong>No hay despachos en esta vista</strong>
                    <span>
                        Los pedidos con envío a domicilio aparecerán aquí en
                        tiempo real.
                    </span>
                </div>
            ) : (
                <div className="dg-touch-grid">
                    {visibleOrders.map((ord) => {
                        const chosenCourier =
                            selectedCouriers[ord.id] ??
                            Number(ord.courier_user_id || defaultCourierId);
                        const isBusy = busyId === ord.id;

                        return (
                            <article
                                key={ord.id}
                                className={`dg-touch-card ${
                                    ord.status === "en_ruta"
                                        ? "is-brand"
                                        : ord.status === "entregado"
                                          ? "is-ready"
                                          : "is-urgent"
                                }`}
                            >
                                <div className="dg-touch-card-head">
                                    <div>
                                        <div className="dg-touch-card-title">
                                            {ord.order_number}
                                        </div>
                                        <div className="dg-touch-card-sub">
                                            {ord.customer_name || "Cliente"} ·{" "}
                                            {money(ord.total)}
                                        </div>
                                    </div>
                                    <span
                                        className={`dg-touch-badge ${
                                            ord.status === "entregado"
                                                ? "is-green"
                                                : ord.status === "en_ruta"
                                                  ? "is-blue"
                                                  : "is-amber"
                                        }`}
                                    >
                                        {ord.delivery_status}
                                    </span>
                                </div>

                                <div className="grid gap-1.5 text-sm text-slate-700">
                                    <div className="flex items-start gap-2">
                                        <MapPin size={16} />
                                        <span>
                                            {ord.address_line ||
                                                "Sin dirección"}
                                            {ord.zone ? ` (${ord.zone})` : ""}
                                        </span>
                                    </div>
                                    {ord.recipient_phone && (
                                        <a
                                            href={`tel:${ord.recipient_phone}`}
                                            className="inline-flex items-center gap-2 font-bold text-blue-800"
                                        >
                                            <Phone size={15} />
                                            <span>{ord.recipient_phone}</span>
                                        </a>
                                    )}
                                </div>

                                {ord.status === "empaquetado" &&
                                    couriers.length > 0 && (
                                        <select
                                            className="dg-touch-select"
                                            aria-label="Seleccionar repartidor"
                                            value={chosenCourier}
                                            onChange={(e) =>
                                                setSelectedCouriers((prev) => ({
                                                    ...prev,
                                                    [ord.id]: Number(
                                                        e.target.value,
                                                    ),
                                                }))
                                            }
                                        >
                                            {couriers.map((c) => {
                                                const cid = Number(
                                                    c.empleado_id ?? c.id ?? 0,
                                                );
                                                return (
                                                    <option
                                                        key={cid}
                                                        value={cid}
                                                    >
                                                        Repartidor:{" "}
                                                        {c.nombre ||
                                                            c.name ||
                                                            `#${cid}`}
                                                    </option>
                                                );
                                            })}
                                        </select>
                                    )}

                                {ord.status === "pendiente" ||
                                ord.status === "creado" ? (
                                    <button
                                        type="button"
                                        className="dg-touch-cta is-amber"
                                        disabled={isBusy}
                                        onClick={() =>
                                            runAction(
                                                ord.id,
                                                {
                                                    action: "empaquetar",
                                                    id: ord.id,
                                                },
                                                `${ord.order_number} empaquetado.`,
                                            )
                                        }
                                    >
                                        <Package size={20} />
                                        <span>Empaquetar pedido</span>
                                    </button>
                                ) : ord.status === "empaquetado" ? (
                                    <button
                                        type="button"
                                        className="dg-touch-cta is-primary"
                                        disabled={isBusy || !chosenCourier}
                                        onClick={() =>
                                            runAction(
                                                ord.id,
                                                {
                                                    action: "salir_ruta",
                                                    id: ord.id,
                                                    repartidor_id:
                                                        chosenCourier,
                                                },
                                                `${ord.order_number} salió a ruta.`,
                                            )
                                        }
                                    >
                                        <Truck size={20} />
                                        <span>Enviar a ruta</span>
                                    </button>
                                ) : ord.status === "en_ruta" ? (
                                    <button
                                        type="button"
                                        className="dg-touch-cta is-emerald"
                                        disabled={isBusy}
                                        onClick={() =>
                                            runAction(
                                                ord.id,
                                                {
                                                    action: "entregar",
                                                    id: ord.id,
                                                },
                                                `${ord.order_number} marcado como entregado.`,
                                            )
                                        }
                                    >
                                        <Check size={20} />
                                        <span>Confirmar entrega</span>
                                    </button>
                                ) : (
                                    ord.payment_status !== "Pagado" && (
                                        <button
                                            type="button"
                                            className="dg-touch-cta is-primary"
                                            disabled={isBusy}
                                            onClick={() =>
                                                runAction(
                                                    ord.id,
                                                    {
                                                        action: "liquidar",
                                                        id: ord.id,
                                                        monto: ord.total,
                                                    },
                                                    `Cobro de ${ord.order_number} liquidado.`,
                                                )
                                            }
                                        >
                                            <CircleDollarSign size={20} />
                                            <span>Liquidar efectivo</span>
                                        </button>
                                    )
                                )}
                            </article>
                        );
                    })}
                </div>
            )}
        </>
    );
}
