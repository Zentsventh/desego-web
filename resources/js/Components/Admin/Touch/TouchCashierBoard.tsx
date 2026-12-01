import React, { useMemo, useState } from "react";
import { router } from "@inertiajs/react";
import { Check, CircleDollarSign, CreditCard, FileText } from "lucide-react";
import { money } from "../../Restaurant/ShopParts";

interface OpenAccount {
    id: number;
    customer_name: string;
    table_label?: string | null;
    estado: string;
    total: number;
    saldo_exigible: number;
}

interface RecentPayment {
    id: number;
    cuenta_id?: number | null;
    customer_name?: string;
    method?: string;
    amount: number;
    status: string;
}

interface TouchCashierBoardProps {
    openAccounts?: OpenAccount[];
    payments?: RecentPayment[];
    summary?: {
        payments_total?: number;
        refunds_total?: number;
        net_total?: number;
        open_orders?: number;
    };
}

const METHODS = [
    { id: "efectivo", label: "Efectivo" },
    { id: "yape", label: "Yape" },
    { id: "plin", label: "Plin" },
    { id: "pos", label: "Tarjeta POS" },
];

export default function TouchCashierBoard({
    openAccounts = [],
    payments = [],
    summary = {},
}: TouchCashierBoardProps) {
    const [selectedAccountId, setSelectedAccountId] = useState<number | null>(
        null,
    );
    const [selectedMethod, setSelectedMethod] = useState<string>("efectivo");
    const [busy, setBusy] = useState(false);
    const [feedback, setFeedback] = useState<{
        type: "ok" | "error";
        text: string;
    } | null>(null);

    const sortedAccounts = useMemo(() => {
        return [...openAccounts].sort((a, b) => {
            const aSolicitada = a.estado === "cuenta_solicitada" ? 0 : 1;
            const bSolicitada = b.estado === "cuenta_solicitada" ? 0 : 1;
            return aSolicitada - bSolicitada;
        });
    }, [openAccounts]);

    const collectPayment = (account: OpenAccount, method: string) => {
        setBusy(true);
        setFeedback(null);
        router.post(
            "/admin/acciones/caja",
            {
                action: "cobrar",
                cuenta_id: account.id,
                medio: method,
                monto: account.saldo_exigible.toFixed(2),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSelectedAccountId(null);
                    setFeedback({
                        type: "ok",
                        text: `Cobro de ${money(account.saldo_exigible)} registrado en ${account.table_label || account.customer_name}.`,
                    });
                },
                onError: () => {
                    setFeedback({
                        type: "error",
                        text: "No se pudo registrar el cobro.",
                    });
                },
                onFinish: () => setBusy(false),
            },
        );
    };

    const issueReceipt = (cuentaId: number, tipo: "boleta" | "factura") => {
        setBusy(true);
        setFeedback(null);
        router.post(
            "/admin/acciones/caja",
            {
                action: "comprobante.emitir",
                cuenta_id: cuentaId,
                tipo,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setFeedback({
                        type: "ok",
                        text: `${tipo === "boleta" ? "Boleta" : "Factura"} emitida para la cuenta #${cuentaId}.`,
                    });
                },
                onError: () => {
                    setFeedback({
                        type: "error",
                        text: "No se pudo emitir el comprobante.",
                    });
                },
                onFinish: () => setBusy(false),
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

            <div className="dg-touch-summary-strip">
                <div className="dg-touch-stat is-brand">
                    <span>Cuentas por cobrar</span>
                    <strong>{sortedAccounts.length}</strong>
                </div>
                <div className="dg-touch-stat">
                    <span>Cobrado hoy</span>
                    <strong>{money(summary.payments_total ?? 0)}</strong>
                </div>
                <div className="dg-touch-stat">
                    <span>Neto del día</span>
                    <strong>{money(summary.net_total ?? 0)}</strong>
                </div>
            </div>

            {sortedAccounts.length === 0 ? (
                <div className="dg-touch-empty">
                    <CircleDollarSign size={42} />
                    <strong>No hay cuentas abiertas pendientes de cobro</strong>
                    <span>
                        Las mesas o pedidos con saldo pendiente aparecerán aquí
                        para cobro rápido.
                    </span>
                </div>
            ) : (
                <div className="dg-touch-grid">
                    {sortedAccounts.map((acc) => {
                        const isCheckout = acc.estado === "cuenta_solicitada";
                        const isConfirming = selectedAccountId === acc.id;

                        return (
                            <article
                                key={acc.id}
                                className={`dg-touch-card ${isCheckout ? "is-urgent" : "is-brand"}`}
                            >
                                <div className="dg-touch-card-head">
                                    <div>
                                        <div className="dg-touch-card-title">
                                            {acc.table_label ||
                                                acc.customer_name}
                                        </div>
                                        <div className="dg-touch-card-sub">
                                            Cuenta #{acc.id} · Total{" "}
                                            {money(acc.total)}
                                        </div>
                                    </div>
                                    <span
                                        className={`dg-touch-badge ${isCheckout ? "is-amber" : "is-blue"}`}
                                    >
                                        {isCheckout
                                            ? "Pidió cuenta"
                                            : "Abierta"}
                                    </span>
                                </div>

                                <div className="dg-touch-dish-main">
                                    Por cobrar: {money(acc.saldo_exigible)}
                                </div>

                                {isConfirming ? (
                                    <div className="grid gap-2.5">
                                        <button
                                            type="button"
                                            className="dg-touch-cta is-emerald"
                                            disabled={busy}
                                            onClick={() =>
                                                collectPayment(
                                                    acc,
                                                    selectedMethod,
                                                )
                                            }
                                        >
                                            <Check size={20} />
                                            <span>
                                                Confirmar{" "}
                                                {money(acc.saldo_exigible)} (
                                                {selectedMethod.toUpperCase()})
                                            </span>
                                        </button>
                                        <button
                                            type="button"
                                            className="dg-touch-cta is-outline"
                                            disabled={busy}
                                            onClick={() =>
                                                setSelectedAccountId(null)
                                            }
                                        >
                                            Cancelar
                                        </button>
                                    </div>
                                ) : (
                                    <div className="dg-touch-cta-grid">
                                        {METHODS.map((m) => (
                                            <button
                                                key={m.id}
                                                type="button"
                                                className="dg-touch-cta is-primary"
                                                disabled={
                                                    busy ||
                                                    acc.saldo_exigible <= 0
                                                }
                                                onClick={() => {
                                                    setSelectedMethod(m.id);
                                                    setSelectedAccountId(
                                                        acc.id,
                                                    );
                                                }}
                                            >
                                                <CreditCard size={17} />
                                                <span>{m.label}</span>
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </article>
                        );
                    })}
                </div>
            )}

            {payments.some((p) => p.cuenta_id && p.status === "aprobado") && (
                <section className="dg-touch-card">
                    <div className="dg-touch-card-head">
                        <div>
                            <div className="dg-touch-card-title">
                                Comprobantes rápidos
                            </div>
                            <div className="dg-touch-card-sub">
                                Últimos cobros aprobados listos para emitir
                                boleta o factura
                            </div>
                        </div>
                    </div>
                    <div className="dg-touch-grid">
                        {payments
                            .filter(
                                (p) => p.cuenta_id && p.status === "aprobado",
                            )
                            .slice(0, 4)
                            .map((pay) => (
                                <div
                                    key={pay.id}
                                    className="dg-touch-card"
                                >
                                    <div className="dg-touch-card-head">
                                        <strong>
                                            {pay.customer_name ||
                                                `Cuenta #${pay.cuenta_id}`}
                                        </strong>
                                        <span>{money(pay.amount)}</span>
                                    </div>
                                    <div className="dg-touch-cta-grid">
                                        <button
                                            type="button"
                                            className="dg-touch-cta is-outline"
                                            disabled={busy}
                                            onClick={() =>
                                                issueReceipt(
                                                    Number(pay.cuenta_id),
                                                    "boleta",
                                                )
                                            }
                                        >
                                            <FileText size={16} />
                                            <span>Boleta</span>
                                        </button>
                                        <button
                                            type="button"
                                            className="dg-touch-cta is-outline"
                                            disabled={busy}
                                            onClick={() =>
                                                issueReceipt(
                                                    Number(pay.cuenta_id),
                                                    "factura",
                                                )
                                            }
                                        >
                                            <FileText size={16} />
                                            <span>Factura</span>
                                        </button>
                                    </div>
                                </div>
                            ))}
                    </div>
                </section>
            )}
        </>
    );
}
