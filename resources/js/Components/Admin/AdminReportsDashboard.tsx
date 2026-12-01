import React, { useMemo, useState } from "react";
import { router } from "@inertiajs/react";
import {
    ArrowUpRight,
    Award,
    BarChart3,
    Calendar,
    CheckCircle2,
    CircleDollarSign,
    ClipboardList,
    Clock3,
    CreditCard,
    Download,
    Layers,
    Receipt,
    Sparkles,
    TrendingDown,
    TrendingUp,
    Users,
    UtensilsCrossed,
} from "lucide-react";
import { money } from "../Restaurant/ShopParts";

type ReportRow = Record<string, any>;

const CHART_PALETTE = [
    "#004797",
    "#1d72d2",
    "#3b82f6",
    "#0284c7",
    "#60a5fa",
    "#0369a1",
    "#38bdf8",
    "#93c5fd",
];

function formatShortMoney(value: number): string {
    if (value >= 1000) {
        return `S/ ${(value / 1000).toFixed(1)}k`;
    }
    return `S/ ${Math.round(value)}`;
}

function formatShortDate(dateStr: string): string {
    if (!dateStr) return "";
    const parts = String(dateStr).slice(0, 10).split("-");
    if (parts.length !== 3) return dateStr;
    const months = [
        "ene",
        "feb",
        "mar",
        "abr",
        "may",
        "jun",
        "jul",
        "ago",
        "sep",
        "oct",
        "nov",
        "dic",
    ];
    const mIdx = Math.max(0, Math.min(11, Number(parts[1]) - 1));
    return `${parts[2]} ${months[mIdx]}`;
}

export function ReportsTrendChart({ series = [] }: { series: ReportRow[] }) {
    const safeSeries = useMemo(() => {
        if (!Array.isArray(series) || series.length === 0) return [];
        return series.map((item) => ({
            day: String(item.day || item.date || ""),
            label: formatShortDate(String(item.day || item.date || "")),
            total: Number(item.net_total ?? item.total ?? 0) || 0,
            orders: Number(item.orders_count ?? item.operation_count ?? 0) || 0,
            ticket: Number(item.average_ticket ?? 0) || 0,
        }));
    }, [series]);

    if (safeSeries.length === 0) {
        return (
            <p className="glass-empty">
                No hay registros de ventas diarias en el rango seleccionado.
            </p>
        );
    }

    const width = 920;
    const height = 250;
    const left = 58;
    const right = 22;
    const top = 26;
    const bottom = 34;
    const innerWidth = width - left - right;
    const innerHeight = height - top - bottom;

    const totals = safeSeries.map((d) => d.total);
    const peak = Math.max(...totals, 100);
    const magnitude = 10 ** Math.floor(Math.log10(peak));
    const ceiling = Math.max(
        100,
        Math.ceil(peak / (magnitude / 2)) * (magnitude / 2),
    );
    const avgDaily =
        totals.reduce((acc, v) => acc + v, 0) / Math.max(1, totals.length);

    const count = safeSeries.length;
    const x = (index: number) =>
        count <= 1
            ? left + innerWidth / 2
            : left + (index / (count - 1)) * innerWidth;
    const y = (value: number) =>
        top + innerHeight - (Math.max(0, value) / ceiling) * innerHeight;

    const points = safeSeries.map((item, idx) => ({
        ...item,
        cx: x(idx),
        cy: y(item.total),
    }));

    const line = points.reduce((path, point, index) => {
        if (index === 0) {
            return `M ${point.cx} ${point.cy}`;
        }
        const prev = points[index - 1];
        const midX = (prev.cx + point.cx) / 2;
        return `${path} C ${midX} ${prev.cy}, ${midX} ${point.cy}, ${point.cx} ${point.cy}`;
    }, "");

    const baseline = top + innerHeight;
    const area =
        points.length > 1
            ? `${line} L ${points[points.length - 1].cx} ${baseline} L ${points[0].cx} ${baseline} Z`
            : "";

    const barWidth = Math.max(
        8,
        Math.min(28, Math.floor(innerWidth / count) - 6),
    );
    const labelStep = Math.max(1, Math.ceil(count / 7));
    const avgY = y(avgDaily);

    const peakPoint = points.reduce(
        (best, cur) => (cur.total > best.total ? cur : best),
        points[0],
    );

    return (
        <div className="reports-trend-chart-wrap">
            <svg
                viewBox={`0 0 ${width} ${height}`}
                className="glass-chart-svg reports-trend-svg"
                aria-label="Evolución diaria de ingresos netos"
            >
                <defs>
                    <linearGradient
                        id="repTrendArea"
                        x1="0"
                        x2="0"
                        y1="0"
                        y2="1"
                    >
                        <stop
                            offset="0%"
                            stopColor="#004797"
                            stopOpacity="0.28"
                        />
                        <stop
                            offset="65%"
                            stopColor="#1d72d2"
                            stopOpacity="0.08"
                        />
                        <stop
                            offset="100%"
                            stopColor="#004797"
                            stopOpacity="0.0"
                        />
                    </linearGradient>
                    <linearGradient
                        id="repTrendBar"
                        x1="0"
                        x2="0"
                        y1="0"
                        y2="1"
                    >
                        <stop
                            offset="0%"
                            stopColor="#004797"
                            stopOpacity="0.18"
                        />
                        <stop
                            offset="100%"
                            stopColor="#004797"
                            stopOpacity="0.03"
                        />
                    </linearGradient>
                </defs>

                {[0, 1, 2, 3, 4].map((step) => {
                    const val = (ceiling / 4) * step;
                    const yPos = y(val);
                    return (
                        <g key={step}>
                            <line
                                className="glass-chart-grid"
                                x1={left}
                                x2={width - right}
                                y1={yPos}
                                y2={yPos}
                            />
                            <text x={left - 10} y={yPos + 4} textAnchor="end">
                                {formatShortMoney(val)}
                            </text>
                        </g>
                    );
                })}

                {avgDaily > 0 && (
                    <line
                        x1={left}
                        x2={width - right}
                        y1={avgY}
                        y2={avgY}
                        stroke="#0284c7"
                        strokeWidth="1.25"
                        strokeDasharray="5 5"
                        opacity="0.65"
                    />
                )}

                {points.map((pt) => (
                    <rect
                        key={`bar-${pt.day}`}
                        className="glass-chart-bar"
                        x={pt.cx - barWidth / 2}
                        y={pt.cy}
                        width={barWidth}
                        height={Math.max(baseline - pt.cy, 0)}
                        rx={Math.min(6, barWidth / 2)}
                        fill="url(#repTrendBar)"
                    >
                        <title>{`${pt.label} (${pt.day}) · Ventas: ${money(pt.total)} · ${pt.orders} pedidos · Ticket prom.: ${money(pt.ticket)}`}</title>
                    </rect>
                ))}

                {area && <path d={area} fill="url(#repTrendArea)" />}
                {line && <path className="glass-chart-line" d={line} />}

                {points.map((pt, idx) => {
                    const isPeak = pt.day === peakPoint.day && pt.total > 0;
                    const isLast = idx === points.length - 1;
                    const showLabel =
                        isLast ||
                        (idx % labelStep === 0 &&
                            points.length - 1 - idx >=
                                Math.ceil(labelStep * 0.65));
                    return (
                        <g key={`pt-${pt.day}`}>
                            {isPeak && (
                                <g
                                    transform={`translate(${Math.min(Math.max(pt.cx, left + 46), width - right - 46)}, ${Math.max(pt.cy - 16, 15)})`}
                                >
                                    <rect
                                        x="-44"
                                        y="-13"
                                        width="88"
                                        height="18"
                                        rx="9"
                                        fill="#004797"
                                    />
                                    <text
                                        x="0"
                                        y="0"
                                        textAnchor="middle"
                                        style={{
                                            fill: "#ffffff",
                                            fontSize: "9.5px",
                                            fontWeight: 700,
                                        }}
                                    >
                                        Máx: {formatShortMoney(pt.total)}
                                    </text>
                                </g>
                            )}
                            <circle
                                className="glass-chart-dot"
                                cx={pt.cx}
                                cy={pt.cy}
                                r={isPeak ? 4.8 : 3.2}
                            >
                                <title>{`${pt.label} · ${money(pt.total)} (${pt.orders} pedidos)`}</title>
                            </circle>
                            {showLabel && (
                                <text
                                    x={pt.cx}
                                    y={height - 9}
                                    textAnchor="middle"
                                >
                                    {pt.label}
                                </text>
                            )}
                        </g>
                    );
                })}
            </svg>
        </div>
    );
}

export function ReportsDistributionDonut({
    items = [],
    labelKey,
    valueKey = "sales_total",
    countKey = "order_count",
    centerCaption = "ingresos",
}: {
    items: ReportRow[];
    labelKey: string;
    valueKey?: string;
    countKey?: string;
    centerCaption?: string;
}) {
    const safeItems = Array.isArray(items) ? items : [];
    const total = safeItems.reduce(
        (acc, row) => acc + (Number(row[valueKey]) || 0),
        0,
    );

    if (total <= 0) {
        return (
            <p className="glass-empty">
                Sin operaciones registradas en este periodo.
            </p>
        );
    }

    const radius = 52;
    const circumference = 2 * Math.PI * radius;
    const segments = safeItems.reduce<
        Array<{
            key: string;
            label: string;
            val: number;
            length: number;
            offset: number;
            color: string;
        }>
    >((acc, row, idx) => {
        const val = Number(row[valueKey]) || 0;
        const length = (val / total) * circumference;
        const prevOffset =
            acc.length > 0
                ? acc[acc.length - 1].offset + acc[acc.length - 1].length
                : 0;
        acc.push({
            key: String(row[labelKey] || idx),
            label: String(row[labelKey] || ""),
            val,
            length,
            offset: prevOffset,
            color: CHART_PALETTE[idx % CHART_PALETTE.length],
        });
        return acc;
    }, []);

    return (
        <div className="glass-donut-wrap">
            <svg
                viewBox="0 0 140 140"
                className="glass-chart-svg"
                aria-label="Distribución proporcional"
            >
                <circle
                    cx="70"
                    cy="70"
                    r={radius}
                    fill="rgba(255,255,255,0.48)"
                    stroke="rgba(0,71,151,0.09)"
                    strokeWidth="16"
                />
                {segments.map((seg) => (
                    <circle
                        key={seg.key}
                        cx="70"
                        cy="70"
                        r={radius}
                        fill="none"
                        stroke={seg.color}
                        strokeWidth="16"
                        strokeDasharray={`${Math.max(seg.length - 2, 0)} ${circumference - Math.max(seg.length - 2, 0)}`}
                        strokeDashoffset={-seg.offset}
                        strokeLinecap="round"
                        transform="rotate(-90 70 70)"
                    >
                        <title>{`${seg.label} · ${money(seg.val)}`}</title>
                    </circle>
                ))}
                <text
                    className="reports-donut-center"
                    x="70"
                    y="69"
                    textAnchor="middle"
                >
                    {formatShortMoney(total)}
                </text>
                <text
                    className="glass-donut-caption"
                    x="70"
                    y="85"
                    textAnchor="middle"
                >
                    {centerCaption}
                </text>
            </svg>

            <ul className="glass-legend">
                {safeItems.map((row, idx) => {
                    const val = Number(row[valueKey]) || 0;
                    const cnt = Number(row[countKey] ?? 0);
                    const pct =
                        Number(row.share_pct) ||
                        Math.round((val / total) * 100);
                    const color = CHART_PALETTE[idx % CHART_PALETTE.length];
                    return (
                        <li key={String(row[labelKey] || idx)}>
                            <div className="glass-legend-row">
                                <span>
                                    <i style={{ background: color }} />
                                    {row[labelKey]}
                                </span>
                                <strong>
                                    {money(val)}{" "}
                                    <small>
                                        · {pct}%{cnt > 0 ? ` (${cnt})` : ""}
                                    </small>
                                </strong>
                            </div>
                            <div className="glass-legend-bar">
                                <span
                                    style={{
                                        width: `${Math.min(100, Math.max(4, pct))}%`,
                                        background: color,
                                    }}
                                />
                            </div>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

export default function AdminReportsDashboard({
    data,
    activeSubTab,
    onChangeSubTab,
}: {
    data: Record<string, any>;
    activeSubTab: string;
    onChangeSubTab: (tab: string) => void;
}) {
    const period = data?.period || {};
    const summary = data?.summary || {};
    const dailySeries: ReportRow[] = useMemo(
        () =>
            Array.isArray(data?.daily_series) && data.daily_series.length > 0
                ? data.daily_series
                : Array.isArray(data?.daily)
                  ? data.daily
                  : [],
        [data],
    );
    const topProducts: ReportRow[] = useMemo(
        () =>
            Array.isArray(data?.top_products)
                ? data.top_products
                : Array.isArray(data?.topProducts)
                  ? data.topProducts
                  : [],
        [data],
    );
    const categories: ReportRow[] = useMemo(
        () =>
            Array.isArray(data?.sales_by_category)
                ? data.sales_by_category
                : [],
        [data],
    );
    const channels: ReportRow[] = useMemo(
        () => (Array.isArray(data?.channels) ? data.channels : []),
        [data],
    );
    const methods: ReportRow[] = useMemo(
        () => (Array.isArray(data?.methods) ? data.methods : []),
        [data],
    );
    const peakHours: ReportRow[] = useMemo(
        () => (Array.isArray(data?.peak_hours) ? data.peak_hours : []),
        [data],
    );
    const weekdays: ReportRow[] = useMemo(
        () =>
            Array.isArray(data?.weekday_performance)
                ? data.weekday_performance
                : [],
        [data],
    );
    const topCustomers: ReportRow[] = useMemo(
        () => (Array.isArray(data?.top_customers) ? data.top_customers : []),
        [data?.top_customers],
    );

    const [customFrom, setCustomFrom] = useState<string>(
        String(period.from || ""),
    );
    const [customTo, setCustomTo] = useState<string>(String(period.to || ""));
    const currentRange = String(period.range || "30d");

    const applyQuickRange = (rangeKey: string) => {
        router.get(
            "/admin/seccion/reportes",
            { range: rangeKey },
            { preserveState: true, preserveScroll: true },
        );
    };

    const applyCustomDates = (e: React.FormEvent) => {
        e.preventDefault();
        if (!customFrom || !customTo) return;
        router.get(
            "/admin/seccion/reportes",
            { from: customFrom, to: customTo, range: "custom" },
            { preserveState: true, preserveScroll: true },
        );
    };

    const exportCsv = () => {
        const rowsToExport =
            activeSubTab === "products"
                ? topProducts
                : activeSubTab === "categories"
                  ? categories
                  : activeSubTab === "hours"
                    ? peakHours
                    : dailySeries;
        if (!rowsToExport.length) return;
        const headers = Object.keys(rowsToExport[0]);
        const sanitizeCsvCell = (raw: unknown): string => {
            const text = String(raw ?? "");
            const safe = /^[=+\-@\t\r]/.test(text) ? `'${text}` : text;
            return `"${safe.replace(/"/g, '""')}"`;
        };
        const csvLines = [
            headers.map(sanitizeCsvCell).join(","),
            ...rowsToExport.map((row) =>
                headers.map((h) => sanitizeCsvCell(row[h])).join(","),
            ),
        ];
        const blob = new Blob(["\uFEFF" + csvLines.join("\n")], {
            type: "text/csv;charset=utf-8;",
        });
        const url = URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.href = url;
        link.download = `reporte-desego-${activeSubTab}-${period.from || "mes"}-a-${period.to || "hoy"}.csv`;
        link.click();
        URL.revokeObjectURL(url);
    };

    const starProduct = topProducts[0] || null;
    const starCategory = categories[0] || null;
    const starChannel = channels[0] || null;
    const starMethod = methods[0] || null;
    const busiestHour = useMemo(() => {
        if (!peakHours.length) return null;
        return peakHours.reduce(
            (best, cur) =>
                (Number(cur.order_count) || 0) > (Number(best.order_count) || 0)
                    ? cur
                    : best,
            peakHours[0],
        );
    }, [peakHours]);
    const busiestWeekday = useMemo(() => {
        if (!weekdays.length) return null;
        return weekdays.reduce(
            (best, cur) =>
                (Number(cur.sales_total) || 0) > (Number(best.sales_total) || 0)
                    ? cur
                    : best,
            weekdays[0],
        );
    }, [weekdays]);

    const growthPct = Number(summary.growth_pct ?? 0);
    const ordersGrowthPct = Number(summary.orders_growth_pct ?? 0);
    const marginPct = Number(summary.margin_pct ?? 66);
    const avgDailyNet =
        (Number(summary.net_total) || 0) /
        Math.max(1, Number(period.days) || 30);

    const maxProductSales = Math.max(
        ...topProducts.map((p) => Number(p.sales_total) || 0),
        1,
    );
    const maxHourOrders = Math.max(
        ...peakHours.map((h) => Number(h.order_count) || 0),
        1,
    );
    const maxWeekdaySales = Math.max(
        ...weekdays.map((w) => Number(w.sales_total) || 0),
        1,
    );

    return (
        <div className="admin-reports-bi">
            {/* BARRA DE FILTROS DE PERIODO Y EXPORTACIÓN */}
            <section className="glass-panel reports-filter-bar">
                <div className="reports-filter-left">
                    <span className="glass-eyebrow">
                        INTELIGENCIA DE NEGOCIO · PERIODO ANALIZADO
                    </span>
                    <div className="reports-period-summary">
                        <Calendar size={15} className="text-[#004797]" />
                        <strong>
                            {period.from || "—"} al {period.to || "—"}
                        </strong>
                        {period.days && (
                            <span className="reports-days-badge">
                                {period.days} días
                            </span>
                        )}
                    </div>
                </div>

                <div className="reports-filter-controls">
                    <div className="reports-range-pills">
                        {[
                            { key: "7d", label: "7 días" },
                            { key: "30d", label: "30 días (1 mes)" },
                            { key: "month", label: "Este mes" },
                            { key: "90d", label: "90 días" },
                        ].map((item) => (
                            <button
                                key={item.key}
                                type="button"
                                onClick={() => applyQuickRange(item.key)}
                                className={`reports-range-pill${currentRange === item.key ? " is-active" : ""}`}
                            >
                                {item.label}
                            </button>
                        ))}
                    </div>

                    <form
                        onSubmit={applyCustomDates}
                        className="reports-custom-dates"
                    >
                        <input
                            type="date"
                            value={customFrom}
                            onChange={(e) => setCustomFrom(e.target.value)}
                            aria-label="Fecha inicial"
                        />
                        <span>—</span>
                        <input
                            type="date"
                            value={customTo}
                            onChange={(e) => setCustomTo(e.target.value)}
                            aria-label="Fecha final"
                        />
                        <button
                            type="submit"
                            className="glass-btn glass-btn-sm"
                        >
                            Aplicar
                        </button>
                    </form>

                    <button
                        type="button"
                        onClick={exportCsv}
                        className="glass-btn glass-btn-sm reports-export-btn"
                        title="Descargar datos en formato CSV compatible con Excel"
                    >
                        <Download size={13} />
                        <span>Exportar CSV</span>
                    </button>
                </div>
            </section>

            {/* 6 KPIS EJECUTIVOS CON EL SISTEMA UNIFICADO .glass-metrics */}
            <div className="glass-metrics">
                <article className="glass-panel glass-metric glass-metric-featured">
                    <div className="glass-metric-top">
                        <span className="glass-metric-icon">
                            <CircleDollarSign size={20} strokeWidth={1.7} />
                        </span>
                        <span className="glass-metric-detail inline-flex items-center gap-1">
                            {growthPct >= 0 ? (
                                <TrendingUp size={12} />
                            ) : (
                                <TrendingDown size={12} />
                            )}
                            {growthPct >= 0
                                ? `+${growthPct}%`
                                : `${growthPct}%`}
                        </span>
                    </div>
                    <h2>Ingresos netos cobrados</h2>
                    <strong className="glass-metric-value">
                        {money(summary.net_total || 0)}
                    </strong>
                    <small className="reports-metric-sub is-featured">
                        Previo: {money(summary.previous_net_total || 0)} ·{" "}
                        {summary.operation_count || 0} cobros
                    </small>
                </article>

                <article className="glass-panel glass-metric">
                    <div className="glass-metric-top">
                        <span className="glass-metric-icon">
                            <TrendingUp size={20} strokeWidth={1.7} />
                        </span>
                        <span className="glass-metric-detail">
                            {summary.estimated_margin != null
                                ? `${marginPct}% margen`
                                : `${summary.refunds_count ?? 0} devoluciones`}
                        </span>
                    </div>
                    <h2>
                        {summary.estimated_margin != null
                            ? "Utilidad bruta estimada"
                            : "Reembolsos del periodo"}
                    </h2>
                    <strong className="glass-metric-value">
                        {money(
                            summary.estimated_margin != null
                                ? summary.estimated_margin
                                : summary.refunds_total || 0,
                        )}
                    </strong>
                    <small className="reports-metric-sub">
                        {summary.estimated_margin != null
                            ? `Costo receta: ${money(summary.estimated_cost || 0)}`
                            : `Cobrado bruto: ${money(summary.gross_total || summary.net_total || 0)}`}
                    </small>
                </article>

                <article className="glass-panel glass-metric">
                    <div className="glass-metric-top">
                        <span className="glass-metric-icon">
                            <ClipboardList size={20} strokeWidth={1.7} />
                        </span>
                        <span className="glass-metric-detail">
                            {ordersGrowthPct >= 0
                                ? `+${ordersGrowthPct}%`
                                : `${ordersGrowthPct}%`}
                        </span>
                    </div>
                    <h2>Pedidos pagados</h2>
                    <strong className="glass-metric-value">
                        {summary.paid_orders ?? 0}
                    </strong>
                    <small className="reports-metric-sub">
                        Previo: {summary.previous_paid_orders ?? 0} · Cancel.:{" "}
                        {summary.cancel_rate_pct ?? 0}%
                    </small>
                </article>

                <article className="glass-panel glass-metric">
                    <div className="glass-metric-top">
                        <span className="glass-metric-icon">
                            <Award size={20} strokeWidth={1.7} />
                        </span>
                        <span className="glass-metric-detail">Por comanda</span>
                    </div>
                    <h2>Ticket promedio</h2>
                    <strong className="glass-metric-value">
                        {money(summary.average_ticket || 0)}
                    </strong>
                    <small className="reports-metric-sub">
                        Previo: {money(summary.previous_average_ticket || 0)}
                    </small>
                </article>

                <article className="glass-panel glass-metric">
                    <div className="glass-metric-top">
                        <span className="glass-metric-icon">
                            <BarChart3 size={20} strokeWidth={1.7} />
                        </span>
                        <span className="glass-metric-detail">
                            Proyección 7d
                        </span>
                    </div>
                    <h2>Proyección próx. 7 días</h2>
                    <strong className="glass-metric-value">
                        {money(summary.forecast_7_days || 0)}
                    </strong>
                    <small className="reports-metric-sub">
                        Ritmo actual: {money(avgDailyNet)}/día
                    </small>
                </article>

                <article className="glass-panel glass-metric">
                    <div className="glass-metric-top">
                        <span className="glass-metric-icon">
                            <Receipt size={20} strokeWidth={1.7} />
                        </span>
                        <span className="glass-metric-detail">
                            {summary.invoice_count ?? 0} emitidos
                        </span>
                    </div>
                    <h2>Total facturado</h2>
                    <strong className="glass-metric-value">
                        {money(summary.invoice_total || 0)}
                    </strong>
                    <small className="reports-metric-sub">
                        Boletas y facturas internas
                    </small>
                </article>
            </div>

            {/* DIAGNÓSTICO EJECUTIVO PARA TOMA DE DECISIONES */}
            {activeSubTab === "primary" && (
                <section className="glass-panel glass-panel-pad reports-insights-strip">
                    <div className="reports-insights-header">
                        <h3 className="glass-section-title">
                            <Sparkles size={18} />
                            <span>
                                Diagnóstico ejecutivo para toma de decisiones
                            </span>
                        </h3>
                    </div>
                    <div className="reports-insights-grid">
                        <div className="reports-insight-item">
                            <span className="reports-insight-tag">
                                <Award size={13} /> Producto y categoría líder
                            </span>
                            <p>
                                {starProduct ? (
                                    <>
                                        <strong>
                                            {starProduct.product_name}
                                        </strong>{" "}
                                        lidera las ventas con{" "}
                                        <strong>
                                            {money(starProduct.sales_total)}
                                        </strong>{" "}
                                        ({starProduct.units_sold} porciones ·{" "}
                                        {starProduct.share_pct}% del total).
                                        {starCategory
                                            ? ` La familia "${starCategory.category}" concentra el ${starCategory.share_pct}% de la facturación.`
                                            : ""}
                                    </>
                                ) : (
                                    "Aún no hay suficientes platos vendidos en este rango."
                                )}
                            </p>
                        </div>

                        <div className="reports-insight-item">
                            <span className="reports-insight-tag">
                                <Clock3 size={13} /> Hora pico y día clave
                            </span>
                            <p>
                                {busiestHour ? (
                                    <>
                                        La franja de mayor demanda es{" "}
                                        <strong>{busiestHour.hour_slot}</strong>{" "}
                                        con{" "}
                                        <strong>
                                            {busiestHour.order_count} pedidos
                                        </strong>{" "}
                                        ({money(busiestHour.sales_total)}).
                                        {busiestWeekday
                                            ? ` El día más fuerte de la semana es ${busiestWeekday.weekday_name} (${money(busiestWeekday.sales_total)}). Refuerza cocina y salón en ese bloque.`
                                            : ""}
                                    </>
                                ) : (
                                    "Sin datos horarios suficientes para el periodo."
                                )}
                            </p>
                        </div>

                        <div className="reports-insight-item">
                            <span className="reports-insight-tag">
                                <CreditCard size={13} /> Canal y flujo de caja
                            </span>
                            <p>
                                {starChannel ? (
                                    <>
                                        El canal{" "}
                                        <strong>
                                            {starChannel.order_type}
                                        </strong>{" "}
                                        aporta el{" "}
                                        <strong>
                                            {starChannel.share_pct}%
                                        </strong>{" "}
                                        de los ingresos (
                                        {starChannel.order_count} pedidos,
                                        ticket prom.{" "}
                                        {money(starChannel.average_ticket)}).
                                        {starMethod
                                            ? ` El medio de cobro preferido es ${starMethod.method} (${starMethod.share_pct}%).`
                                            : ""}
                                    </>
                                ) : (
                                    "Sin distribución de canales en el periodo."
                                )}
                            </p>
                        </div>
                    </div>
                </section>
            )}

            {/* GRÁFICA PRINCIPAL DE EVOLUCIÓN DIARIA (Visible en Resumen y Ventas Diarias) */}
            {(activeSubTab === "primary" || activeSubTab === "daily") && (
                <section className="glass-panel glass-panel-pad reports-section-gap">
                    <div className="glass-panel-head">
                        <div>
                            <h3 className="glass-section-title">
                                <BarChart3 size={18} />
                                <span>
                                    Evolución diaria de ingresos netos y ritmo
                                    operativo
                                </span>
                            </h3>
                            <p className="glass-panel-sub">
                                Curva de ventas cobradas día por día con línea
                                punteada de promedio diario (
                                {money(avgDailyNet)}
                                /día) y detección de pico
                            </p>
                        </div>
                        <div className="reports-chart-header-stats">
                            <div className="reports-header-stat-pill">
                                <span>Promedio diario</span>
                                <strong>{money(avgDailyNet)}</strong>
                            </div>
                            <div className="reports-header-stat-pill is-brand">
                                <span>Total del periodo</span>
                                <strong>{money(summary.net_total || 0)}</strong>
                            </div>
                        </div>
                    </div>
                    <ReportsTrendChart series={dailySeries} />
                </section>
            )}

            {/* DISTRIBUCIÓN POR CANAL DE VENTA Y MEDIOS DE PAGO (Visible en Resumen) */}
            {activeSubTab === "primary" && (
                <div className="reports-two-col-grid">
                    <section className="glass-panel glass-panel-pad">
                        <div className="glass-panel-head">
                            <div>
                                <h3 className="glass-section-title">
                                    <Layers size={18} />
                                    <span>Ingresos por canal de atención</span>
                                </h3>
                                <p className="glass-panel-sub">
                                    Comparativa entre Salón (Mesa), Delivery y
                                    Para llevar
                                </p>
                            </div>
                        </div>
                        <ReportsDistributionDonut
                            items={channels}
                            labelKey="order_type"
                            valueKey="sales_total"
                            countKey="order_count"
                            centerCaption="por canal"
                        />
                    </section>

                    <section className="glass-panel glass-panel-pad">
                        <div className="glass-panel-head">
                            <div>
                                <h3 className="glass-section-title">
                                    <CreditCard size={18} />
                                    <span>Arqueo por medio de pago</span>
                                </h3>
                                <p className="glass-panel-sub">
                                    Participación de Yape/Plin, Efectivo y
                                    Tarjeta en el periodo
                                </p>
                            </div>
                        </div>
                        <ReportsDistributionDonut
                            items={methods}
                            labelKey="method"
                            valueKey="net_total"
                            countKey="operations"
                            centerCaption="recaudado"
                        />
                    </section>
                </div>
            )}

            {/* RANKING DE PLATOS TOP Y RENDIMIENTO POR CATEGORÍA */}
            {(activeSubTab === "primary" ||
                activeSubTab === "products" ||
                activeSubTab === "categories") && (
                <div
                    className={
                        activeSubTab === "primary"
                            ? "reports-two-col-grid"
                            : "reports-section-gap"
                    }
                >
                    {(activeSubTab === "primary" ||
                        activeSubTab === "products") && (
                        <section className="glass-panel glass-panel-pad">
                            <div className="glass-panel-head">
                                <div>
                                    <h3 className="glass-section-title">
                                        <UtensilsCrossed size={18} />
                                        <span>
                                            Platos estrella por facturación
                                        </span>
                                    </h3>
                                    <p className="glass-panel-sub">
                                        Especialidades marinas con mayor aporte
                                        a los ingresos del restaurante
                                    </p>
                                </div>
                                {activeSubTab === "primary" && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            onChangeSubTab("products")
                                        }
                                        className="glass-link inline-flex items-center gap-1"
                                    >
                                        <span>Ver tabla</span>
                                        <ArrowUpRight size={13} />
                                    </button>
                                )}
                            </div>

                            <div className="reports-bars-list">
                                {topProducts.slice(0, 7).map((item, idx) => {
                                    const sales = Number(item.sales_total) || 0;
                                    const pctWidth = Math.max(
                                        6,
                                        Math.round(
                                            (sales / maxProductSales) * 100,
                                        ),
                                    );
                                    return (
                                        <div
                                            key={item.product_name || idx}
                                            className="reports-bar-row"
                                        >
                                            <div className="reports-bar-meta">
                                                <span className="reports-rank-num">
                                                    #{idx + 1}
                                                </span>
                                                <div className="reports-bar-title">
                                                    <strong>
                                                        {item.product_name}
                                                    </strong>
                                                    <small>
                                                        {item.category ||
                                                            "Carta oficial"}{" "}
                                                        · {item.units_sold}{" "}
                                                        porciones vendidas
                                                    </small>
                                                </div>
                                                <div className="reports-bar-numbers">
                                                    <strong>
                                                        {money(sales)}
                                                    </strong>
                                                    <span>
                                                        {item.share_pct ?? 0}%
                                                    </span>
                                                </div>
                                            </div>
                                            <div className="reports-bar-track">
                                                <span
                                                    style={{
                                                        width: `${pctWidth}%`,
                                                        background:
                                                            CHART_PALETTE[
                                                                idx %
                                                                    CHART_PALETTE.length
                                                            ],
                                                    }}
                                                />
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </section>
                    )}

                    {(activeSubTab === "primary" ||
                        activeSubTab === "categories") && (
                        <section className="glass-panel glass-panel-pad">
                            <div className="glass-panel-head">
                                <div>
                                    <h3 className="glass-section-title">
                                        <Layers size={18} />
                                        <span>Ventas por categoría</span>
                                    </h3>
                                    <p className="glass-panel-sub">
                                        Distribución de ingresos y porciones por
                                        línea gastronómica
                                    </p>
                                </div>
                                {activeSubTab === "primary" && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            onChangeSubTab("categories")
                                        }
                                        className="glass-link inline-flex items-center gap-1"
                                    >
                                        <span>Ver detalle</span>
                                        <ArrowUpRight size={13} />
                                    </button>
                                )}
                            </div>
                            <ReportsDistributionDonut
                                items={categories}
                                labelKey="category"
                                valueKey="sales_total"
                                countKey="units_sold"
                                centerCaption="categorías"
                            />
                        </section>
                    )}
                </div>
            )}

            {/* HORAS PICO Y RENDIMIENTO POR DÍA DE LA SEMANA */}
            {(activeSubTab === "primary" || activeSubTab === "hours") && (
                <div className="reports-two-col-grid">
                    <section className="glass-panel glass-panel-pad">
                        <div className="glass-panel-head">
                            <div>
                                <h3 className="glass-section-title">
                                    <Clock3 size={18} />
                                    <span>Demanda por hora del día</span>
                                </h3>
                                <p className="glass-panel-sub">
                                    Concentración de pedidos por franja horaria
                                    para planificar turnos de cocina y salón
                                </p>
                            </div>
                        </div>

                        <div className="reports-bars-list">
                            {peakHours.map((slot, idx) => {
                                const count = Number(slot.order_count) || 0;
                                const widthPct = Math.max(
                                    6,
                                    Math.round((count / maxHourOrders) * 100),
                                );
                                return (
                                    <div
                                        key={slot.hour_slot || idx}
                                        className="reports-bar-row"
                                    >
                                        <div className="reports-bar-meta">
                                            <span className="reports-rank-num">
                                                {slot.hour_slot}
                                            </span>
                                            <div className="reports-bar-title">
                                                <strong>
                                                    {count} pedidos atendidos
                                                </strong>
                                                <small>
                                                    Ticket prom.:{" "}
                                                    {money(slot.average_ticket)}
                                                </small>
                                            </div>
                                            <div className="reports-bar-numbers">
                                                <strong>
                                                    {money(slot.sales_total)}
                                                </strong>
                                                <span>
                                                    {slot.share_pct ?? 0}%
                                                </span>
                                            </div>
                                        </div>
                                        <div className="reports-bar-track">
                                            <span
                                                style={{
                                                    width: `${widthPct}%`,
                                                    background:
                                                        count === maxHourOrders
                                                            ? "#004797"
                                                            : "#1d72d2",
                                                }}
                                            />
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </section>

                    <section className="glass-panel glass-panel-pad">
                        <div className="glass-panel-head">
                            <div>
                                <h3 className="glass-section-title">
                                    <Calendar size={18} />
                                    <span>Facturación por día de semana</span>
                                </h3>
                                <p className="glass-panel-sub">
                                    Identifica los días de mayor rotación para
                                    compras de pescado y mariscos frescos
                                </p>
                            </div>
                        </div>

                        <div className="reports-bars-list">
                            {weekdays.map((dayItem) => {
                                const sales = Number(dayItem.sales_total) || 0;
                                const widthPct =
                                    maxWeekdaySales > 0
                                        ? Math.max(
                                              4,
                                              Math.round(
                                                  (sales / maxWeekdaySales) *
                                                      100,
                                              ),
                                          )
                                        : 4;
                                return (
                                    <div
                                        key={dayItem.weekday_index}
                                        className="reports-bar-row"
                                    >
                                        <div className="reports-bar-meta">
                                            <span className="reports-rank-num">
                                                {dayItem.weekday_name.slice(
                                                    0,
                                                    3,
                                                )}
                                            </span>
                                            <div className="reports-bar-title">
                                                <strong>
                                                    {dayItem.weekday_name}
                                                </strong>
                                                <small>
                                                    {dayItem.order_count}{" "}
                                                    pedidos · Ticket prom.:{" "}
                                                    {money(
                                                        dayItem.average_ticket,
                                                    )}
                                                </small>
                                            </div>
                                            <div className="reports-bar-numbers">
                                                <strong>{money(sales)}</strong>
                                            </div>
                                        </div>
                                        <div className="reports-bar-track">
                                            <span
                                                style={{
                                                    width: `${widthPct}%`,
                                                    background:
                                                        sales ===
                                                            maxWeekdaySales &&
                                                        sales > 0
                                                            ? "#004797"
                                                            : "#3b82f6",
                                                }}
                                            />
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </section>
                </div>
            )}

            {/* CLIENTES MÁS FRECUENTES DEL PERIODO (Visible en Resumen) */}
            {activeSubTab === "primary" && topCustomers.length > 0 && (
                <section className="glass-panel glass-panel-pad reports-section-gap">
                    <div className="glass-panel-head">
                        <div>
                            <h3 className="glass-section-title">
                                <Users size={18} />
                                <span>
                                    Principales clientes del periodo (Top VIP)
                                </span>
                            </h3>
                            <p className="glass-panel-sub">
                                Comensales y empresas con mayor volumen de
                                consumo pagado en las fechas seleccionadas
                            </p>
                        </div>
                    </div>

                    <div className="reports-vip-grid">
                        {topCustomers.map((cust, idx) => (
                            <article
                                key={cust.customer_name || idx}
                                className="reports-vip-card"
                            >
                                <div className="reports-vip-head">
                                    <span className="reports-vip-rank">
                                        #{idx + 1}
                                    </span>
                                    <div>
                                        <strong>{cust.customer_name}</strong>
                                        <span>
                                            {cust.orders_count} pedidos pagados
                                            · Ticket prom.{" "}
                                            {money(cust.average_ticket)}
                                        </span>
                                    </div>
                                </div>
                                <strong className="reports-vip-amount">
                                    {money(cust.total_spent)}
                                </strong>
                            </article>
                        ))}
                    </div>

                    {data?.tax_note && (
                        <p className="reports-tax-note">
                            <CheckCircle2 size={13} />
                            <span>{data.tax_note}</span>
                        </p>
                    )}
                </section>
            )}
        </div>
    );
}
