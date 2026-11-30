import { adminText } from "../../lib/adminSpanish";

const GOOD_STATES = [
    "active",
    "available",
    "Entregado",
    "Pagado",
    "Confirmada",
    "Sentada",
    "Completada",
    "Listo",
    "completed",
    "closed",
    "valid",
    "received",
    "resolved",
    "issued",
    "approved",
    "Disponible",
    "Activo",
    "Válido",
    "Abierto",
    "Cerrado",
    "CONFIRMED",
    "CHECKED_IN",
    "IN_SERVICE",
    "PAID",
];
const WARN_STATES = [
    "Pendiente",
    "pending",
    "Preparando",
    "En reparto",
    "draft",
    "in_progress",
    "waiting_user",
    "scheduled",
    "partially_received",
    "open",
    "PENDING_PAYMENT",
    "PARTIALLY_PAID",
    "PARTIALLY_REFUNDED",
    "REFUND_PENDING",
];
const BAD_STATES = [
    "Cancelado",
    "Cancelada",
    "Reembolsado",
    "inactive",
    "unavailable",
    "invalid",
    "failed",
    "cancelled",
    "canceled",
    "voided",
    "deleted",
    "rejected",
    "No disponible",
    "Inactivo",
    "NO_SHOW",
    "RETAINED",
    "EXPIRED",
    "REFUNDED",
];

export default function AdminStatusBadge({
    value,
    field = "status",
    section = "",
}: {
    value: unknown;
    field?: string;
    section?: string;
}) {
    const raw = String(value ?? "");
    const tone = GOOD_STATES.includes(raw)
        ? "good"
        : BAD_STATES.includes(raw)
          ? "bad"
          : WARN_STATES.includes(raw)
            ? "warn"
            : "info";

    return (
        <span className={`glass-badge glass-badge-${tone}`}>
            {adminText(value, field, section)}
        </span>
    );
}
