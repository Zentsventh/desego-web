import React, { useState } from "react";
import { Head } from "@inertiajs/react";
import { diningApi } from "../../lib/dining";
import "../../../css/dining.css";

type PaymentScope = "mine" | "all";
type BillingField =
    "email" | "phone" | "address" | "city" | "state" | "postal_code";

interface BillingForm {
    scope: PaymentScope;
    email: string;
    phone: string;
    address: string;
    city: string;
    state: string;
    postal_code: string;
}

const billingFields: Array<{
    field: BillingField;
    label: string;
    type: string;
}> = [
    { field: "email", label: "Correo electrónico", type: "email" },
    { field: "phone", label: "Celular", type: "tel" },
    { field: "address", label: "Dirección de facturación", type: "text" },
    { field: "city", label: "Ciudad o distrito", type: "text" },
    { field: "state", label: "Departamento o región", type: "text" },
    { field: "postal_code", label: "Código postal", type: "text" },
];

const billingFieldMaxLengths: Record<BillingField, number> = {
    email: 254,
    phone: 20,
    address: 200,
    city: 100,
    state: 100,
    postal_code: 5,
};

export default function TablePayment() {
    const [form, setForm] = useState<BillingForm>({
        scope: "mine",
        email: "",
        phone: "",
        address: "",
        city: "Lima",
        state: "Lima",
        postal_code: "",
    });
    const [error, setError] = useState("");
    const [busy, setBusy] = useState(false);

    async function submit(
        event: React.FormEvent<HTMLFormElement>,
    ): Promise<void> {
        event.preventDefault();
        setBusy(true);
        setError("");
        try {
            const token = window.location.hash.slice(1);
            const result = await diningApi<{ checkout_url: string }>(
                "payments",
                {
                    token,
                    method: "POST",
                    body: form,
                },
            );
            window.location.assign(result.checkout_url);
        } catch (error: unknown) {
            setError(
                error instanceof Error
                    ? error.message
                    : "No se pudo iniciar el pago.",
            );
            setBusy(false);
        }
    }

    return (
        <main className="dining-client dining-payment-start">
            <Head title="Pago de tu mesa" />
            <header className="dining-client-header">
                <a href="/">DESEGO</a>
            </header>
            <section className="dining-welcome">
                <span className="dining-eyebrow">NIUBIZ · PAGO SEGURO</span>
                <h1>
                    El último detalle
                    <br />
                    de un buen momento.
                </h1>
                <p>
                    Los datos de contacto y facturación se envían a Niubiz para
                    validar el pago. La tarjeta se ingresa directamente en su
                    formulario oficial.
                </p>
                {error && (
                    <p role="alert" className="dining-error">
                        {error}
                    </p>
                )}
                <form onSubmit={submit}>
                    <label>
                        ¿Qué quieres pagar?
                        <select
                            value={form.scope}
                            onChange={(event) =>
                                setForm({
                                    ...form,
                                    scope: event.target.value as PaymentScope,
                                })
                            }
                        >
                            <option value="mine">Solo mis pedidos</option>
                            <option value="all">Toda la mesa</option>
                        </select>
                    </label>
                    {billingFields.map(({ field, label, type }) => (
                        <label key={field}>
                            {label}
                            <input
                                required
                                type={type}
                                maxLength={billingFieldMaxLengths[field]}
                                value={form[field]}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        [field]: event.target.value,
                                    })
                                }
                            />
                        </label>
                    ))}
                    <div
                        style={{
                            display: "flex",
                            gap: "8px",
                            flexDirection: "column",
                            marginTop: "14px",
                        }}
                    >
                        <button disabled={busy}>
                            {busy
                                ? "Conectando con Niubiz…"
                                : "Continuar al pago seguro"}
                        </button>
                    </div>
                </form>
            </section>
        </main>
    );
}
