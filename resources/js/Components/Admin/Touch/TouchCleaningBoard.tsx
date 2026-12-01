import React, { useEffect, useMemo, useState } from "react";
import { Check, Sparkles } from "lucide-react";
import { diningApi } from "../../../lib/dining";

interface FloorTable {
    id: number;
    label: string;
    operational_status: string;
    zone?: string | null;
    capacity?: number;
}

export default function TouchCleaningBoard() {
    const [tables, setTables] = useState<FloorTable[]>([]);
    const [loading, setLoading] = useState(true);
    const [busyId, setBusyId] = useState<number | null>(null);
    const [feedback, setFeedback] = useState<{
        type: "ok" | "error";
        text: string;
    } | null>(null);

    const refresh = async () => {
        try {
            const res = await diningApi<{ tables?: FloorTable[] }>("floor");
            if (Array.isArray(res.tables)) {
                setTables(res.tables);
            }
        } catch (err) {
            setFeedback({
                type: "error",
                text:
                    err instanceof Error
                        ? err.message
                        : "Error al actualizar el salón.",
            });
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        let active = true;
        const load = async () => {
            try {
                const res = await diningApi<{ tables?: FloorTable[] }>("floor");
                if (active && Array.isArray(res.tables)) {
                    setTables(res.tables);
                }
            } catch {
                // Silent poll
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

    const pendingTables = useMemo(
        () => tables.filter((t) => t.operational_status === "cleaning"),
        [tables],
    );
    const availableCount = useMemo(
        () => tables.filter((t) => t.operational_status === "available").length,
        [tables],
    );

    const markClean = async (table: FloorTable) => {
        setBusyId(table.id);
        setFeedback(null);
        try {
            await diningApi("actions", {
                method: "POST",
                body: { action: "clean", table_id: table.id },
            });
            await refresh();
            setFeedback({
                type: "ok",
                text: `${table.label} quedó limpia y lista para nuevos clientes.`,
            });
        } catch (err) {
            setFeedback({
                type: "error",
                text:
                    err instanceof Error
                        ? err.message
                        : "No se pudo marcar la mesa como limpia.",
            });
        } finally {
            setBusyId(null);
        }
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

            <div className="dg-touch-summary-strip">
                <div className="dg-touch-stat is-brand">
                    <span>Por limpiar ahora</span>
                    <strong>{pendingTables.length}</strong>
                </div>
                <div className="dg-touch-stat">
                    <span>Mesas libres</span>
                    <strong>{availableCount}</strong>
                </div>
            </div>

            {loading ? (
                <output className="dg-touch-empty">
                    <strong>Cargando mesas...</strong>
                </output>
            ) : pendingTables.length === 0 ? (
                <div className="dg-touch-empty">
                    <Sparkles size={42} />
                    <strong>Todo el salón está limpio</strong>
                    <span>
                        En cuanto un cliente desocupe una mesa, aparecerá aquí
                        para su limpieza.
                    </span>
                </div>
            ) : (
                <div className="dg-touch-grid">
                    {pendingTables.map((table) => (
                        <article
                            key={table.id}
                            className="dg-touch-card is-urgent"
                        >
                            <div className="dg-touch-card-head">
                                <div>
                                    <div className="dg-touch-card-title">
                                        {table.label}
                                    </div>
                                    <div className="dg-touch-card-sub">
                                        {table.zone || "Salón principal"} ·{" "}
                                        {table.capacity ?? 4} personas
                                    </div>
                                </div>
                                <span className="dg-touch-badge is-amber">
                                    Por limpiar
                                </span>
                            </div>

                            <button
                                type="button"
                                className="dg-touch-cta is-emerald"
                                disabled={busyId === table.id}
                                onClick={() => markClean(table)}
                            >
                                <Check size={22} />
                                <span>
                                    {busyId === table.id
                                        ? "Confirmando..."
                                        : "Mesa limpia y lista"}
                                </span>
                            </button>
                        </article>
                    ))}
                </div>
            )}
        </>
    );
}
