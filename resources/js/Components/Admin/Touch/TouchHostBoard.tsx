import React, { useMemo, useState } from "react";
import { router } from "@inertiajs/react";
import { CalendarDays, Check, Phone, Plus, UsersRound } from "lucide-react";

interface ReservationItem {
    id: number;
    reservation_code?: string;
    customer_name: string;
    customer_phone?: string;
    guest_count?: number;
    reservation_at?: string;
    table_label?: string | null;
    estado: string;
    status?: string;
}

interface FreeTable {
    id: number;
    label: string;
    effective_status?: string;
}

interface TouchHostBoardProps {
    reservations?: ReservationItem[];
    tables?: FreeTable[];
    canCreate?: boolean;
    onCreateNew?: () => void;
}

type HostFilter = "confirmadas" | "retenidas" | "atendidas" | "todas";

export default function TouchHostBoard({
    reservations = [],
    tables = [],
    canCreate = false,
    onCreateNew,
}: TouchHostBoardProps) {
    const [filter, setFilter] = useState<HostFilter>("confirmadas");
    const [chosenTables, setChosenTables] = useState<Record<number, number>>(
        {},
    );
    const [busyId, setBusyId] = useState<number | null>(null);
    const [feedback, setFeedback] = useState<{
        type: "ok" | "error";
        text: string;
    } | null>(null);

    const freeTables = useMemo(
        () => tables.filter((t) => t.effective_status === "available"),
        [tables],
    );

    const counts = useMemo(() => {
        let confirmadas = 0;
        let retenidas = 0;
        let atendidas = 0;
        for (const r of reservations) {
            if (r.estado === "confirmada") confirmadas++;
            else if (r.estado === "retenida") retenidas++;
            else if (r.estado === "atendida") atendidas++;
        }
        return {
            confirmadas,
            retenidas,
            atendidas,
            todas: reservations.length,
        };
    }, [reservations]);

    const visible = useMemo(() => {
        return reservations.filter((r) => {
            if (filter === "confirmadas") return r.estado === "confirmada";
            if (filter === "retenidas") return r.estado === "retenida";
            if (filter === "atendidas") return r.estado === "atendida";
            return true;
        });
    }, [reservations, filter]);

    const formatDateTime = (raw?: string) => {
        if (!raw) return "Sin horario";
        const d = new Date(raw.includes("T") ? raw : `${raw.replace(" ", "T")}Z`);
        if (Number.isNaN(d.getTime())) return raw;
        return new Intl.DateTimeFormat("es-PE", {
            timeZone: "America/Lima",
            day: "2-digit",
            month: "short",
            hour: "2-digit",
            minute: "2-digit",
            hour12: true,
        }).format(d);
    };

    const runAction = (
        id: number,
        payload: Record<string, string | number | boolean | null | undefined>,
        okText: string,
    ) => {
        setBusyId(id);
        setFeedback(null);
        router.post("/admin/acciones/reservas", payload, {
            preserveScroll: true,
            onSuccess: () => setFeedback({ type: "ok", text: okText }),
            onError: () =>
                setFeedback({
                    type: "error",
                    text: "No se pudo completar la acción de reserva.",
                }),
            onFinish: () => setBusyId(null),
        });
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
                        className={`dg-touch-pill ${filter === "confirmadas" ? "is-active" : ""}`}
                        onClick={() => setFilter("confirmadas")}
                    >
                        <span>Confirmadas</span>
                        <b>{counts.confirmadas}</b>
                    </button>
                    <button
                        type="button"
                        className={`dg-touch-pill ${filter === "retenidas" ? "is-active" : ""}`}
                        onClick={() => setFilter("retenidas")}
                    >
                        <span>Por confirmar</span>
                        <b>{counts.retenidas}</b>
                    </button>
                    <button
                        type="button"
                        className={`dg-touch-pill ${filter === "atendidas" ? "is-active" : ""}`}
                        onClick={() => setFilter("atendidas")}
                    >
                        <span>En mesa</span>
                        <b>{counts.atendidas}</b>
                    </button>
                    <button
                        type="button"
                        className={`dg-touch-pill ${filter === "todas" ? "is-active" : ""}`}
                        onClick={() => setFilter("todas")}
                    >
                        <span>Todas</span>
                        <b>{counts.todas}</b>
                    </button>
                </div>

                {canCreate && onCreateNew && (
                    <button
                        type="button"
                        className="dg-touch-station-pill is-active"
                        onClick={onCreateNew}
                    >
                        <Plus size={16} />
                        <span>Nueva reserva</span>
                    </button>
                )}
            </div>

            {visible.length === 0 ? (
                <div className="dg-touch-empty">
                    <CalendarDays size={42} />
                    <strong>No hay reservas en esta pestaña</strong>
                    <span>
                        Cambia el filtro o registra una nueva reserva rápida.
                    </span>
                </div>
            ) : (
                <div className="dg-touch-grid">
                    {visible.map((res) => {
                        const isBusy = busyId === res.id;
                        const tableChoice = chosenTables[res.id] ?? "";

                        return (
                            <article
                                key={res.id}
                                className={`dg-touch-card ${
                                    res.estado === "confirmada"
                                        ? "is-brand"
                                        : res.estado === "retenida"
                                          ? "is-urgent"
                                          : res.estado === "atendida"
                                            ? "is-ready"
                                            : ""
                                }`}
                            >
                                <div className="dg-touch-card-head">
                                    <div>
                                        <div className="dg-touch-card-title">
                                            {res.customer_name}
                                        </div>
                                        <div className="dg-touch-card-sub">
                                            {res.reservation_code ||
                                                `RES-${res.id}`}{" "}
                                            ·{" "}
                                            {formatDateTime(res.reservation_at)}
                                        </div>
                                    </div>
                                    <span className="dg-touch-badge is-blue">
                                        <UsersRound size={13} />
                                        {res.guest_count ?? 2} pers.
                                    </span>
                                </div>

                                <div className="grid gap-1 text-sm text-slate-700">
                                    <strong>
                                        Mesa:{" "}
                                        {res.table_label || "Por asignar"}
                                    </strong>
                                    {res.customer_phone && (
                                        <a
                                            href={`tel:${res.customer_phone}`}
                                            className="inline-flex items-center gap-2 font-bold text-blue-800"
                                        >
                                            <Phone size={15} />
                                            <span>{res.customer_phone}</span>
                                        </a>
                                    )}
                                </div>

                                {res.estado === "retenida" && (
                                    <button
                                        type="button"
                                        className="dg-touch-cta is-amber"
                                        disabled={isBusy}
                                        onClick={() =>
                                            runAction(
                                                res.id,
                                                {
                                                    action: "confirmar",
                                                    id: res.id,
                                                },
                                                `Reserva de ${res.customer_name} confirmada.`,
                                            )
                                        }
                                    >
                                        <Check size={20} />
                                        <span>Confirmar reserva</span>
                                    </button>
                                )}

                                {res.estado === "confirmada" && (
                                    <div className="grid gap-2.5">
                                        {freeTables.length > 0 && (
                                            <select
                                                className="dg-touch-select"
                                                aria-label="Mesa asignada"
                                                value={tableChoice}
                                                onChange={(e) =>
                                                    setChosenTables((prev) => ({
                                                        ...prev,
                                                        [res.id]: Number(
                                                            e.target.value,
                                                        ),
                                                    }))
                                                }
                                            >
                                                <option value="">
                                                    Usar mesa reservada (
                                                    {res.table_label ||
                                                        "automática"}
                                                    )
                                                </option>
                                                {freeTables.map((t) => (
                                                    <option
                                                        key={t.id}
                                                        value={t.id}
                                                    >
                                                        Sentar en {t.label}
                                                    </option>
                                                ))}
                                            </select>
                                        )}

                                        <button
                                            type="button"
                                            className="dg-touch-cta is-primary"
                                            disabled={isBusy}
                                            onClick={() =>
                                                runAction(
                                                    res.id,
                                                    {
                                                        action: "sentar",
                                                        id: res.id,
                                                        ...(tableChoice
                                                            ? {
                                                                  mesa_id:
                                                                      tableChoice,
                                                              }
                                                            : {}),
                                                    },
                                                    `${res.customer_name} sentado en mesa.`,
                                                )
                                            }
                                        >
                                            <Check size={20} />
                                            <span>Sentar cliente</span>
                                        </button>
                                    </div>
                                )}

                                {res.estado === "atendida" && (
                                    <button
                                        type="button"
                                        className="dg-touch-cta is-emerald"
                                        disabled={isBusy}
                                        onClick={() =>
                                            runAction(
                                                res.id,
                                                {
                                                    action: "finalizar",
                                                    id: res.id,
                                                },
                                                `Visita de ${res.customer_name} finalizada.`,
                                            )
                                        }
                                    >
                                        <Check size={20} />
                                        <span>Finalizar visita</span>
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
