import { money } from "../Restaurant/ShopParts";
import { adminText } from "../../lib/adminSpanish";

export function display(value: unknown, key: string, section = ""): string {
    if (value === null || value === undefined || value === "") {
        return "—";
    }
    if (
        [
            "price",
            "total",
            "subtotal",
            "discount",
            "delivery_fee",
            "cost_per_unit",
            "unit_cost",
            "opening_amount",
            "expected_closing",
            "counted_closing",
            "difference_amount",
            "amount",
            "net_total",
            "total_spent",
            "total_purchased",
            "sales_total",
            "sales_today",
            "monthly_sales",
            "net_sales",
            "average_ticket",
            "min_subtotal",
            "minimum_eligible_amount",
            "hourly_rate",
            "inventory_value",
            "advance_amount",
            "applied_credit_amount",
            "discount_amount",
            "purchase_volume",
            "cash_net",
            "digital_net",
            "payments_total",
            "refunds_total",
            "incomes",
            "expenses",
            "month_spend",
            "stock_value",
            "total_amount",
            "tax_amount",
            "shipping_cost",
            "layered_value",
            "previous_unit_cost",
            "new_unit_cost",
            "gross_payments",
            "gross_refunds",
            "paid_order_total",
            "invoice_total",
            "payments",
            "refunds",
            "paid_total",
            "estimated_cost",
            "estimated_margin",
            "previous_net_total",
            "forecast_7_days",
            "revenue",
            "sales",
        ].includes(key)
    ) {
        return money(value);
    }
    if (key === "per_customer_limit") {
        const limit = Number(value);
        return limit === 0
            ? "Sin límite"
            : limit === 1
              ? "Una vez por cliente"
              : `${limit} veces por cliente`;
    }
    if (
        [
            "share_pct",
            "margin_pct",
            "cancel_rate_pct",
            "growth_pct",
            "orders_growth_pct",
            "ticket_growth_pct",
            "tax_rate",
        ].includes(key)
    ) {
        return `${Number(value).toFixed(1)}%`;
    }
    if (
        [
            "reservation_at",
            "created_at",
            "updated_at",
            "paid_at",
            "completed_at",
            "arrival_deadline",
            "checked_in_at",
            "last_login_at",
            "starts_at",
            "ends_at",
            "opened_at",
            "closed_at",
            "order_date",
            "expected_date",
            "received_at",
            "sent_at",
            "issued_at",
            "used_at",
            "verified_at",
            "restored_at",
        ].includes(key) &&
        typeof value === "string"
    ) {
        const str = value.trim();
        let d;
        if (str.endsWith("Z") || /[+-]\d{2}:\d{2}$/.test(str)) {
            d = new Date(str);
        } else {
            d = new Date(str.replace(" ", "T") + "Z");
        }
        if (!isNaN(d.getTime())) {
            return d.toLocaleString("es-PE", {
                timeZone: "America/Lima",
                year: "numeric",
                month: "short",
                day: "2-digit",
                hour: "2-digit",
                minute: "2-digit",
                hour12: true,
            });
        }
    }
    if (typeof value === "object") {
        return JSON.stringify(value);
    }
    return adminText(value, key, section);
}
