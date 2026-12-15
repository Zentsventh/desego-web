import React, { useEffect, useState } from "react";
import { usePage } from "@inertiajs/react";
import { ArrowUpRight, Check, ArrowRight } from "./Icons";
import { money } from "../../lib/money";

type ReservationTable = {
    id: number;
    table_number: number;
    label: string;
    zone: string | null;
    capacity: number;
    join_group: string | null;
    operational_status: string;
    available: boolean;
};

type Availability = {
    ok: boolean;
    today: string;
    server_now: string;
    slots: string[];
    opening: string | null;
    closing: string | null;
    advance_amount: number;
    tolerance_minutes: number;
    reservations_enabled: boolean;
    is_closed: boolean;
    time: string | null;
    guests: number;
    duration_minutes: number;
    tables: ReservationTable[];
    niubiz_available: boolean;
    suggested_table_count: number;
    phone_verification_required: boolean;
};

type ReservationFormData = {
    customer_name: string;
    email: string;
    phone: string;
    date: string;
    time: string;
    people: number;
    notes: string;
    table_ids: number[];
};

type ReservationHold = {
    ok: true;
    hold_token: string;
    advance_amount: number;
    tables: string[];
    guest_count: number;
    date: string;
    time: string;
    tolerance_minutes: number;
    expires_at: string;
    expires_in_seconds: number;
};

type ConfirmedReservation = {
    ok: true;
    advance_amount: number;
    reservation_code: string;
    customer_name: string;
    guest_count: number;
    tables: Array<{ label: string }>;
    arrival_deadline: string;
    tolerance_minutes: number;
};

type ReservationPageProps = {
    auth?: { user?: { name?: string | null; email?: string | null } | null };
};

type ReservationStep = "select" | "payment" | "confirmed";

function peruDate(): string {
    return new Intl.DateTimeFormat("en-CA", {
        timeZone: "America/Lima",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
    }).format(new Date());
}

export default function ReservationForm() {
    const { auth } = usePage<ReservationPageProps>().props;
    const [step, setStep] = useState<ReservationStep>("select");
    const [formData, setFormData] = useState<ReservationFormData>({
        customer_name: auth?.user?.name || "",
        email: auth?.user?.email || "",
        phone: "",
        date: peruDate(),
        time: "",
        people: 2,
        notes: "",
        table_ids: [],
    });

    const [availability, setAvailability] = useState<Availability | null>(null);
    const [loading, setLoading] = useState(true);
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState("");
    const [revision, setRevision] = useState(0);
    const [today, setToday] = useState(peruDate());

    // Estado del bloqueo temporal y confirmación
    const [hold, setHold] = useState<ReservationHold | null>(null);
    const [confirmedReservation, setConfirmedReservation] =
        useState<ConfirmedReservation | null>(null);
    const [acceptedTerms, setAcceptedTerms] = useState(false);
    const [verificationCode, setVerificationCode] = useState("");
    const [verificationSent, setVerificationSent] = useState(false);
    const [verifiedPhone, setVerifiedPhone] = useState("");
    const [verificationNotice, setVerificationNotice] = useState("");
    useEffect(() => {
        if (step !== "select") {
            return undefined;
        }
        const timer = setInterval(() => {
            const currentDate = peruDate();
            setToday(currentDate);
            setFormData((prev) =>
                prev.date < currentDate
                    ? { ...prev, date: currentDate, time: "", table_ids: [] }
                    : prev,
            );
            setLoading(true);
            setError("");
            setRevision((v) => v + 1);
        }, 30000);
        return () => clearInterval(timer);
    }, [step]);

    useEffect(() => {
        const controller = new AbortController();
        const params = new URLSearchParams({
            date: formData.date,
            time: formData.time || "",
            people: String(formData.people),
        });

        fetch(`/api/reservas/disponibilidad?${params}`, {
            signal: controller.signal,
            headers: { Accept: "application/json" },
            cache: "no-store",
        })
            .then(async (response): Promise<Availability> => {
                const body = (await response.json()) as Availability & {
                    errors?: Record<string, string[]>;
                    message?: string;
                };
                if (!response.ok) {
                    throw new Error(
                        Object.values(body.errors || {}).flat()[0] ||
                            body.message ||
                            "No pudimos consultar las mesas.",
                    );
                }
                return body;
            })
            .then((body) => {
                if (controller.signal.aborted) {
                    return;
                }
                setAvailability(body);
                setToday(body.today);
                setFormData((prev) => ({
                    ...prev,
                    time: body.time || "",
                    table_ids: prev.table_ids.filter((id) =>
                        body.tables.some(
                            (table) => table.id === id && table.available,
                        ),
                    ),
                }));
            })
            .catch((reason: unknown) => {
                if (reason instanceof Error && reason.name !== "AbortError") {
                    setError(reason.message);
                }
            })
            .finally(() => {
                if (!controller.signal.aborted) {
                    setLoading(false);
                }
            });

        return () => controller.abort();
    }, [formData.date, formData.time, formData.people, revision]);

    const selectedTables = (availability?.tables || []).filter((table) =>
        formData.table_ids.includes(table.id),
    );
    const capacity = selectedTables.reduce(
        (sum, table) => sum + table.capacity,
        0,
    );
    const together =
        selectedTables.length > 1 &&
        selectedTables[0].join_group &&
        selectedTables.every(
            (t) => t.join_group === selectedTables[0].join_group,
        );
    const groups = (availability?.tables || []).reduce<
        Record<string, ReservationTable[]>
    >((acc, table) => {
        const zone = table.zone || "Salón Principal";
        if (!acc[zone]) acc[zone] = [];
        acc[zone].push(table);
        return acc;
    }, {});
    const configuredAdvance = Number(availability?.advance_amount ?? 10);
    const requiresAdvance = configuredAdvance > 0;
    const configuredTolerance = Number(availability?.tolerance_minutes ?? 15);
    const estimatedTableCount =
        formData.table_ids.length > 0
            ? formData.table_ids.length
            : (availability?.suggested_table_count ?? 0);
    const estimatedAdvance = configuredAdvance * estimatedTableCount;

    const verifyPhone = async (confirm: boolean): Promise<void> => {
        setSubmitting(true);
        setError("");
        setVerificationNotice("");
        try {
            const response = await fetch(
                confirm
                    ? "/api/reservas/validar-otp"
                    : "/api/reservas/verificar-cliente",
                {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        Accept: "application/json",
                        "X-CSRF-Token":
                            document
                                .querySelector('meta[name="csrf-token"]')
                                ?.getAttribute("content") || "",
                    },
                    body: JSON.stringify({
                        phone: formData.phone,
                        ...(confirm ? { code: verificationCode } : {}),
                    }),
                },
            );
            const body = await response.json();
            if (!response.ok || !body.ok) {
                throw new Error(
                    (Object.values(body.errors || {}).flat()[0] as string) ||
                        body.message ||
                        "No se pudo verificar el teléfono.",
                );
            }
            if (confirm) {
                setVerifiedPhone(formData.phone);
            } else {
                setVerificationSent(true);
            }
            setVerificationNotice(
                body.debug_code
                    ? `${body.message} Código de prueba: ${body.debug_code}`
                    : body.message,
            );
        } catch (reason) {
            setError(
                reason instanceof Error
                    ? reason.message
                    : "No se pudo verificar el teléfono.",
            );
        } finally {
            setSubmitting(false);
        }
    };

    const changeSchedule = (field: "date" | "time", value: string): void => {
        setAvailability(null);
        setLoading(true);
        setError("");
        setFormData((prev) => ({
            ...prev,
            [field]: value,
            ...(field === "date" ? { time: "" } : {}),
            table_ids: [],
        }));
    };

    const refreshAvailability = (): void => {
        setLoading(true);
        setError("");
        setRevision((v) => v + 1);
    };

    const handleCreateHold = async (
        e: React.FormEvent<HTMLFormElement>,
    ): Promise<void> => {
        e.preventDefault();
        setError("");
        if (
            !formData.customer_name.trim() ||
            !formData.phone.trim() ||
            !formData.date ||
            !formData.time
        ) {
            setError("Por favor completa todos los campos obligatorios.");
            return;
        }
        if (requiresAdvance && !availability?.niubiz_available) {
            setError(
                "El pago seguro de Niubiz no está configurado. No se bloqueó tu mesa; contacta al restaurante.",
            );
            return;
        }
        if (
            availability?.phone_verification_required &&
            !auth?.user &&
            verifiedPhone !== formData.phone
        ) {
            setError("Verifica tu número de teléfono antes de continuar.");
            return;
        }

        setSubmitting(true);
        try {
            const csrfToken =
                document
                    .querySelector('meta[name="csrf-token"]')
                    ?.getAttribute("content") || "";
            const res = await fetch("/api/reservas/crear-bloqueo", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-Token": csrfToken,
                },
                body: JSON.stringify({
                    customer_name: formData.customer_name.trim(),
                    phone: formData.phone.trim(),
                    email: formData.email.trim() || null,
                    date: formData.date,
                    time: formData.time,
                    people: formData.people,
                    notes: formData.notes.trim() || null,
                    table_ids: formData.table_ids.length
                        ? formData.table_ids
                        : undefined,
                }),
            });

            const body = (await res.json()) as ReservationHold & {
                errors?: Record<string, string[]>;
                message?: string;
            };
            if (!res.ok || !body.ok) {
                throw new Error(
                    Object.values(body.errors || {}).flat()[0] ||
                        body.message ||
                        "No se pudo crear el bloqueo de reserva.",
                );
            }

            setHold(body);
            setStep("payment");
        } catch (err: unknown) {
            setError(
                err instanceof Error
                    ? err.message
                    : "No se pudo crear el bloqueo de reserva.",
            );
        } finally {
            setSubmitting(false);
        }
    };

    const handleProcessPayment = async (): Promise<void> => {
        if (!hold) {
            return;
        }
        if (!acceptedTerms) {
            setError(
                "Debes aceptar las condiciones de reserva antes de continuar.",
            );
            return;
        }
        setSubmitting(true);
        setError("");

        try {
            const csrfToken =
                document
                    .querySelector('meta[name="csrf-token"]')
                    ?.getAttribute("content") || "";
            const requiresPayment = Number(hold.advance_amount) > 0;
            const res = await fetch(
                requiresPayment
                    ? "/api/reservas/pagos/niubiz"
                    : "/api/reservas/pagos/sin-anticipo",
                {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        Accept: "application/json",
                        "X-CSRF-Token": csrfToken,
                    },
                    body: JSON.stringify({
                        hold_token: hold.hold_token,
                    }),
                },
            );

            const body = (await res.json()) as ConfirmedReservation & {
                checkout_url?: string;
                message?: string;
                ok?: boolean;
            };
            if (!res.ok || !body.ok) {
                throw new Error(
                    body.message ||
                        "No se pudo iniciar el pago seguro del anticipo.",
                );
            }
            if (body.checkout_url) {
                window.location.assign(body.checkout_url);
                return;
            }

            setConfirmedReservation(
                (
                    body as ConfirmedReservation & {
                        reservation?: ConfirmedReservation;
                    }
                ).reservation ?? body,
            );
            setStep("confirmed");
        } catch (err: unknown) {
            setError(
                err instanceof Error
                    ? err.message
                    : "No se pudo iniciar el pago seguro del anticipo.",
            );
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <section className="im-reservation-container">
            {step === "select" && (
                <form
                    className="im-reservation-form"
                    onSubmit={handleCreateHold}
                >
                    <span className="im-eyebrow">TU MESA EMPIEZA AQUÍ.</span>
                    {error && (
                        <div role="alert" className="reservation-alert">
                            {error}
                        </div>
                    )}

                    <div className="im-form-grid">
                        <label className="im-full">
                            01 / Tu nombre
                            <input
                                required
                                minLength={3}
                                maxLength={100}
                                autoComplete="name"
                                placeholder="¿A nombre de quién?"
                                value={formData.customer_name}
                                onChange={(e) =>
                                    setFormData((p) => ({
                                        ...p,
                                        customer_name: e.target.value,
                                    }))
                                }
                            />
                        </label>
                        <label>
                            02 / Fecha
                            <input
                                required
                                type="date"
                                min={today}
                                value={formData.date}
                                onChange={(e) =>
                                    changeSchedule("date", e.target.value)
                                }
                            />
                        </label>
                        <label>
                            03 / Hora
                            <select
                                required
                                value={formData.time}
                                onChange={(e) =>
                                    changeSchedule("time", e.target.value)
                                }
                            >
                                <option value="">
                                    {loading
                                        ? "Consultando…"
                                        : "Elige un horario"}
                                </option>
                                {availability?.slots?.map((time) => (
                                    <option key={time} value={time}>
                                        {time}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            04 / Personas
                            <select
                                value={formData.people}
                                onChange={(e) => {
                                    setAvailability(null);
                                    setLoading(true);
                                    setError("");
                                    setFormData((p) => ({
                                        ...p,
                                        people: Number(e.target.value),
                                        table_ids: [],
                                    }));
                                }}
                            >
                                {Array.from(
                                    { length: 40 },
                                    (_, i) => i + 1,
                                ).map((num) => (
                                    <option key={num} value={num}>
                                        {num}{" "}
                                        {num === 1 ? "persona" : "personas"}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            05 / Celular
                            <input
                                required
                                type="tel"
                                maxLength={30}
                                autoComplete="tel"
                                placeholder="Tu número para confirmación"
                                value={formData.phone}
                                onChange={(e) => {
                                    setVerifiedPhone("");
                                    setVerificationSent(false);
                                    setVerificationCode("");
                                    setVerificationNotice("");
                                    setFormData((p) => ({
                                        ...p,
                                        phone: e.target.value,
                                    }));
                                }}
                            />
                        </label>
                    </div>

                    {availability?.phone_verification_required &&
                        !auth?.user && (
                            <div className="im-policy-item">
                                <button
                                    type="button"
                                    disabled={
                                        submitting || !formData.phone.trim()
                                    }
                                    onClick={() => void verifyPhone(false)}
                                >
                                    {verificationSent
                                        ? "Reenviar código"
                                        : "Enviar código de verificación"}
                                </button>
                                {verificationSent &&
                                    verifiedPhone !== formData.phone && (
                                        <>
                                            <label>
                                                Código de verificación
                                                <input
                                                    inputMode="numeric"
                                                    maxLength={6}
                                                    value={verificationCode}
                                                    onChange={(event) =>
                                                        setVerificationCode(
                                                            event.target.value.replace(
                                                                /\D/g,
                                                                "",
                                                            ),
                                                        )
                                                    }
                                                />
                                            </label>
                                            <button
                                                type="button"
                                                disabled={
                                                    submitting ||
                                                    verificationCode.length !==
                                                        6
                                                }
                                                onClick={() =>
                                                    void verifyPhone(true)
                                                }
                                            >
                                                Verificar teléfono
                                            </button>
                                        </>
                                    )}
                                {verificationNotice && (
                                    <p role="status">{verificationNotice}</p>
                                )}
                            </div>
                        )}

                    <fieldset
                        className="reservation-picker"
                        aria-busy={loading}
                    >
                        <legend>06 / Mapa de mesas en salón</legend>
                        <p>
                            Selecciona tus mesas preferidas o deja la selección
                            libre para asignación óptima.{" "}
                            {requiresAdvance
                                ? `Anticipo de ${money(configuredAdvance)} por mesa${estimatedTableCount ? ` (estimado ${money(estimatedAdvance)} para ${estimatedTableCount} ${estimatedTableCount === 1 ? "mesa" : "mesas"})` : ""}, descontable al 100% de tu consumo.`
                                : "Reserva directa sin costo de anticipo."}
                        </p>

                        <div className="reservation-legend">
                            <span>
                                <i />
                                Disponible
                            </span>
                            <span>
                                <i className="is-selected" />
                                Tu selección
                            </span>
                            <span>
                                <i className="is-unavailable" />
                                Ocupada
                            </span>
                        </div>

                        {loading ? (
                            <output className="reservation-loading">
                                Consultando disponibilidad de mesas en tiempo
                                real…
                            </output>
                        ) : !error && !availability?.slots?.length ? (
                            <div className="reservation-alert">
                                Ya no quedan horarios disponibles para esta
                                fecha. Prueba eligiendo otro día.
                            </div>
                        ) : !error && !formData.time ? (
                            <p>
                                Elige un horario arriba para ver las mesas
                                libres del salón.
                            </p>
                        ) : (
                            !error &&
                            Object.entries(groups).map(([zone, tables]) => (
                                <section
                                    className="reservation-zone"
                                    key={zone}
                                    aria-label={zone}
                                >
                                    <h3>{zone}</h3>
                                    <div className="reservation-table-grid">
                                        {tables.map((table) => {
                                            const active =
                                                formData.table_ids.includes(
                                                    table.id,
                                                );
                                            return (
                                                <button
                                                    type="button"
                                                    className={`reservation-table ${active ? "is-selected" : ""}`}
                                                    key={table.id}
                                                    disabled={
                                                        !table.available ||
                                                        submitting
                                                    }
                                                    aria-pressed={active}
                                                    onClick={() => {
                                                        setFormData((p) => ({
                                                            ...p,
                                                            table_ids: active
                                                                ? p.table_ids.filter(
                                                                      (id) =>
                                                                          id !==
                                                                          table.id,
                                                                  )
                                                                : [
                                                                      ...p.table_ids,
                                                                      table.id,
                                                                  ],
                                                        }));
                                                    }}
                                                >
                                                    <span
                                                        className="reservation-table-shape"
                                                        aria-hidden="true"
                                                    >
                                                        {active ? (
                                                            <Check size={18} />
                                                        ) : (
                                                            table.label.replace(
                                                                /^Mesa\s*/i,
                                                                "M",
                                                            )
                                                        )}
                                                    </span>
                                                    <strong>
                                                        {table.label}
                                                    </strong>
                                                    <small>
                                                        {table.capacity}{" "}
                                                        personas
                                                    </small>
                                                    {table.join_group && (
                                                        <small className="reservation-join-tag">
                                                            Unible
                                                        </small>
                                                    )}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </section>
                            ))
                        )}

                        <output
                            className={`reservation-selection ${formData.table_ids.length > 0 && capacity < formData.people ? "has-warning" : ""}`}
                        >
                            <strong>
                                {selectedTables.length
                                    ? selectedTables
                                          .map((t) => t.label)
                                          .join(" + ")
                                    : "Asignación inteligente de salón"}
                            </strong>
                            <span>
                                {capacity > 0
                                    ? `${capacity} asientos seleccionados para ${formData.people} ${formData.people === 1 ? "comensal" : "comensales"}`
                                    : `Seleccionaremos automáticamente la mejor ubicación para ${formData.people} ${formData.people === 1 ? "persona" : "personas"}.`}
                            </span>
                            {formData.table_ids.length > 0 &&
                                capacity < formData.people && (
                                    <span className="reservation-capacity-error">
                                        Faltan {formData.people - capacity}{" "}
                                        asiento(s): suma otra mesa disponible o
                                        desmarca para asignación automática.
                                    </span>
                                )}
                            {selectedTables.length > 0 &&
                                capacity >= formData.people && (
                                    <span>
                                        {selectedTables.length === 1
                                            ? "Mesa lista para tu grupo."
                                            : together
                                              ? "Mesas continuas que se integran juntas."
                                              : "Mesas cercanas dentro del salón."}
                                    </span>
                                )}
                        </output>

                        <button
                            className="reservation-refresh"
                            type="button"
                            disabled={loading}
                            onClick={refreshAvailability}
                        >
                            ↻ Actualizar disponibilidad ahora
                        </button>
                    </fieldset>

                    <div className="im-form-grid">
                        <label className="im-full">
                            07 / Correo electrónico (opcional)
                            <input
                                type="email"
                                autoComplete="email"
                                maxLength={190}
                                placeholder="hola@tucorreo.com"
                                value={formData.email}
                                onChange={(e) =>
                                    setFormData((p) => ({
                                        ...p,
                                        email: e.target.value,
                                    }))
                                }
                            />
                        </label>
                        <label className="im-full">
                            08 / Notas o pedidos especiales (opcional)
                            <textarea
                                rows={2}
                                maxLength={500}
                                placeholder="Celebración, preferencia de ubicación, etc."
                                value={formData.notes}
                                onChange={(e) =>
                                    setFormData((p) => ({
                                        ...p,
                                        notes: e.target.value,
                                    }))
                                }
                            />
                        </label>
                    </div>

                    <div className="im-reservation-policy-card">
                        <div className="im-policy-item">
                            <strong>
                                {requiresAdvance
                                    ? `Anticipo de ${money(configuredAdvance)} por mesa (${money(estimatedAdvance)})`
                                    : "Reserva directa"}
                            </strong>
                            <p>
                                {requiresAdvance
                                    ? `${money(configuredAdvance)} por cada mesa asignada (${estimatedTableCount} ${estimatedTableCount === 1 ? "mesa" : "mesas"}). Descontable al 100% de tu consumo final en el local.`
                                    : "Sujeta a confirmación y puntualidad en recepción."}
                            </p>
                        </div>
                        <div className="im-policy-item">
                            <strong>
                                Tolerancia de {configuredTolerance} minutos
                            </strong>
                            <p>
                                Tu mesa queda asegurada hasta{" "}
                                {configuredTolerance} min después de tu hora
                                reservada.
                            </p>
                        </div>
                    </div>

                    <button
                        type="submit"
                        className="im-reservation-submit"
                        disabled={
                            submitting ||
                            loading ||
                            !formData.time ||
                            (formData.table_ids.length > 0 &&
                                capacity < formData.people)
                        }
                    >
                        {submitting
                            ? "Bloqueando mesa…"
                            : requiresAdvance
                              ? `Continuar al pago de ${money(estimatedAdvance)}`
                              : "Revisar y confirmar reserva"}
                        <span className="im-circle-arrow">
                            <ArrowUpRight size={27} />
                        </span>
                    </button>
                </form>
            )}

            {step === "payment" && hold && (
                <div className="im-reservation-summary-card">
                    <header className="im-summary-header">
                        <span className="im-eyebrow">RESUMEN DE RESERVA</span>
                        <h2>
                            {Number(hold.advance_amount) > 0
                                ? "Anticipo de Reserva"
                                : "Confirmar Reserva"}
                        </h2>
                        <p>
                            {Number(hold.advance_amount) > 0
                                ? "Completa el pago del anticipo para asegurar tu mesa."
                                : "Verifica los datos de tu mesa para finalizar."}
                        </p>
                    </header>

                    {error && (
                        <div role="alert" className="reservation-alert">
                            {error}
                        </div>
                    )}

                    <div className="im-summary-details">
                        <div className="im-summary-row">
                            <span>Fecha:</span>
                            <strong>{hold.date}</strong>
                        </div>
                        <div className="im-summary-row">
                            <span>Hora:</span>
                            <strong>{hold.time}</strong>
                        </div>
                        <div className="im-summary-row">
                            <span>Personas:</span>
                            <strong>{hold.guest_count}</strong>
                        </div>
                        <div className="im-summary-row">
                            <span>Mesa asignada:</span>
                            <strong>{hold.tables?.join(" + ")}</strong>
                        </div>
                        <div className="im-summary-row im-highlight-row">
                            <span>Anticipo de reserva:</span>
                            <strong className="im-amount">
                                {Number(hold.advance_amount) > 0
                                    ? money(hold.advance_amount)
                                    : "Sin cargo"}
                            </strong>
                        </div>
                    </div>

                    <div className="im-policy-box">
                        {Number(hold.advance_amount) > 0 && (
                            <p>
                                <strong>✓ Descuento en tu cuenta:</strong> El
                                monto de {money(hold.advance_amount)} se usará
                                como crédito para tu consumo final.
                            </p>
                        )}
                        <p>
                            <strong>✓ Tolerancia de llegada:</strong>{" "}
                            {configuredTolerance} minutos tras la hora
                            programada.
                        </p>
                        <p>
                            <strong>✓ Cancelación:</strong> Puedes gestionar o
                            reprogramar tu reserva desde Mi Cuenta.
                        </p>
                    </div>

                    {Number(hold.advance_amount) > 0 && (
                        <div className="im-payment-options">
                            <div className="im-pay-option">
                                <span>
                                    Tarjeta de débito o crédito en la pasarela
                                    segura de Niubiz
                                </span>
                            </div>
                            {!availability?.niubiz_available && (
                                <p role="alert" className="reservation-alert">
                                    Niubiz no está configurado. No podrás
                                    reservar con anticipo en este momento.
                                </p>
                            )}
                        </div>
                    )}

                    <label className="im-consent-check">
                        <input
                            type="checkbox"
                            checked={acceptedTerms}
                            onChange={(e) => setAcceptedTerms(e.target.checked)}
                        />
                        <span>
                            Acepto las condiciones de reserva, tolerancia de{" "}
                            {configuredTolerance} minutos y política de
                            cancelación.
                        </span>
                    </label>

                    <div className="im-summary-actions">
                        <button
                            type="button"
                            className="im-reservation-submit"
                            disabled={
                                submitting ||
                                !acceptedTerms ||
                                (Number(hold.advance_amount) > 0 &&
                                    !availability?.niubiz_available)
                            }
                            onClick={handleProcessPayment}
                        >
                            {submitting
                                ? Number(hold.advance_amount) > 0
                                    ? "Conectando con Niubiz…"
                                    : "Confirmando…"
                                : Number(hold.advance_amount) > 0
                                  ? `Pagar ${money(hold.advance_amount)} y Confirmar Reserva`
                                  : "Confirmar Reserva Ahora"}
                            <span className="im-circle-arrow">
                                <ArrowRight size={22} />
                            </span>
                        </button>
                        <button
                            type="button"
                            className="im-btn-secondary"
                            onClick={() => setStep("select")}
                            disabled={submitting}
                        >
                            Modificar selección
                        </button>
                    </div>
                </div>
            )}

            {step === "confirmed" && confirmedReservation && (
                <div className="im-success-reservation-card">
                    <div className="im-success-circle">
                        <Check size={40} />
                    </div>
                    <span className="im-eyebrow">¡RESERVA CONFIRMADA!</span>
                    <h2>Te esperamos en DESEGO</h2>
                    <p className="im-success-lead">
                        {Number(confirmedReservation.advance_amount) > 0
                            ? `Tu anticipo de ${money(confirmedReservation.advance_amount)} fue verificado exitosamente.`
                            : "Tu mesa quedó reservada y registrada en nuestro salón."}
                    </p>

                    <div className="im-code-box">
                        <span>Código de Reserva</span>
                        <strong>{confirmedReservation.reservation_code}</strong>
                    </div>

                    <div className="im-confirmation-details">
                        <div>
                            <span>Cliente:</span>
                            <strong>
                                {confirmedReservation.customer_name}
                            </strong>
                        </div>
                        <div>
                            <span>Personas:</span>
                            <strong>
                                {confirmedReservation.guest_count} comensales
                            </strong>
                        </div>
                        <div>
                            <span>Mesas:</span>
                            <strong>
                                {confirmedReservation.tables
                                    ?.map((t) => t.label)
                                    .join(" + ")}
                            </strong>
                        </div>
                        <div>
                            <span>Hora límite de llegada:</span>
                            <strong className="text-coral-600">
                                {new Date(
                                    confirmedReservation.arrival_deadline,
                                ).toLocaleTimeString("es-PE", {
                                    hour: "2-digit",
                                    minute: "2-digit",
                                    timeZone: "America/Lima",
                                })}
                            </strong>
                        </div>
                        <div>
                            <span>Crédito disponible para consumo:</span>
                            <strong className="text-emerald-700">
                                {money(confirmedReservation.advance_amount)}
                            </strong>
                        </div>
                    </div>

                    <p className="im-reminder-text">
                        Guarda tu código o muéstralo en recepción al llegar.
                        Cuentas con {confirmedReservation.tolerance_minutes}{" "}
                        minutos de tolerancia.
                    </p>

                    <button
                        type="button"
                        className="im-btn-primary"
                        onClick={() => {
                            setStep("select");
                            setConfirmedReservation(null);
                            setHold(null);
                        }}
                    >
                        Hacer otra reserva
                    </button>
                </div>
            )}
        </section>
    );
}
