import { money } from "../Restaurant/ShopParts";
import { adminText } from "../../lib/adminSpanish";

type AdminRow = Record<string, any>;

const BRAND = "#004797";
const DONUT_COLORS = ["#004797", "#1d72d2", "#5b9bdc", "#9dc2ea", "#d3e3f6"];
const WEEKDAYS = ["dom", "lun", "mar", "mié", "jue", "vie", "sáb"];
export const peruDateTime = (value: string | null | undefined): string => {
    if (!value) return "";
    const str = String(value).trim();
    let d;
    if (str.endsWith("Z") || /[+-]\d{2}:\d{2}$/.test(str)) {
        d = new Date(str);
    } else {
        d = new Date(str.replace(" ", "T") + "Z");
    }
    if (isNaN(d.getTime())) return "";
    const limaDate = new Date(d.getTime() - 5 * 60 * 60 * 1000);
    return limaDate.toISOString().slice(0, 16);
};

export function buildWeek(
    dailySales: AdminRow[] = [],
): Array<{ key: string; label: string; total: number }> {
    const safeSales = Array.isArray(dailySales) ? dailySales : [];
    const totals = new Map(
        safeSales.map((item: any) => [
            String(item?.date ?? "").slice(0, 10),
            Number(item?.total) || 0,
        ]),
    );

    return Array.from({ length: 7 }, (_: any, index: number) => {
        const day = new Date();
        day.setDate(day.getDate() - (6 - index));
        const key = `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, "0")}-${String(day.getDate()).padStart(2, "0")}`;

        return {
            key,
            label: WEEKDAYS[day.getDay()],
            total: totals.get(key) ?? 0,
        };
    });
}

function formatTick(value: number): string {
    return value >= 1000
        ? `S/ ${(value / 1000).toFixed(1)}k`
        : `S/ ${Math.round(value)}`;
}

export function SalesChart({
    days,
}: {
    days: Array<{ key: string; label: string; total: number }>;
}) {
    const width = 640;
    const height = 240;
    const left = 54;
    const right = 14;
    const top = 14;
    const bottom = 32;
    const innerWidth = width - left - right;
    const innerHeight = height - top - bottom;
    const peak = Math.max(...days.map((day: any) => day.total), 1);
    const magnitude = 10 ** Math.floor(Math.log10(peak));
    const ceiling = Math.ceil(peak / magnitude) * magnitude;
    const x = (index: number) =>
        left + (index / (days.length - 1)) * innerWidth;
    const y = (value: any) =>
        top + innerHeight - (value / ceiling) * innerHeight;
    const points = days.map((day: any, index: number) => ({
        ...day,
        cx: x(index),
        cy: y(day.total),
    }));
    const line = points.reduce((path, point, index) => {
        if (index === 0) {
            return `M ${point.cx} ${point.cy}`;
        }
        const previous = points[index - 1];
        const middle = (previous.cx + point.cx) / 2;

        return `${path} C ${middle} ${previous.cy}, ${middle} ${point.cy}, ${point.cx} ${point.cy}`;
    }, "");
    const baseline = top + innerHeight;
    const area = `${line} L ${points[points.length - 1].cx} ${baseline} L ${points[0].cx} ${baseline} Z`;

    return (
        <svg
            viewBox={`0 0 ${width} ${height}`}
            className="glass-chart-svg"
            role="img"
            aria-label="Gráfico de ingresos diarios de los últimos 7 días"
        >
            <defs>
                <linearGradient id="salesArea" x1="0" x2="0" y1="0" y2="1">
                    <stop offset="0%" stopColor={BRAND} stopOpacity="0.34" />
                    <stop offset="55%" stopColor="#1d72d2" stopOpacity="0.12" />
                    <stop offset="100%" stopColor={BRAND} stopOpacity="0.0" />
                </linearGradient>
                <linearGradient id="salesBarGrad" x1="0" x2="0" y1="0" y2="1">
                    <stop offset="0%" stopColor={BRAND} stopOpacity="0.22" />
                    <stop offset="100%" stopColor={BRAND} stopOpacity="0.05" />
                </linearGradient>
                <filter
                    id="salesLineGlow"
                    x="-10%"
                    y="-20%"
                    width="120%"
                    height="150%"
                >
                    <feDropShadow
                        dx="0"
                        dy="6"
                        stdDeviation="5"
                        floodColor="#004797"
                        floodOpacity="0.28"
                    />
                </filter>
            </defs>

            {[0, 1, 2, 3, 4].map((step: number) => {
                const value = (ceiling / 4) * step;
                return (
                    <g key={step}>
                        <line
                            className="glass-chart-grid"
                            x1={left}
                            x2={width - right}
                            y1={y(value)}
                            y2={y(value)}
                        />
                        <text x={left - 10} y={y(value) + 4} textAnchor="end">
                            {formatTick(value)}
                        </text>
                    </g>
                );
            })}

            {points.map((point: any) => (
                <rect
                    key={`bar-${point.key}`}
                    className="glass-chart-bar"
                    x={point.cx - 16}
                    y={point.cy}
                    width="32"
                    height={Math.max(baseline - point.cy, 0)}
                    rx="9"
                    fill="url(#salesBarGrad)"
                >
                    <title>{`${point.label} · ${money(point.total)}`}</title>
                </rect>
            ))}

            <path d={area} fill="url(#salesArea)" />
            <path
                className="glass-chart-line"
                d={line}
                filter="url(#salesLineGlow)"
            />

            {points.map((point: any) => (
                <g key={`dot-${point.key}`}>
                    {point.total > 0 && (
                        <g
                            transform={`translate(${point.cx}, ${Math.max(point.cy - 14, 12)})`}
                        >
                            <rect
                                x="-28"
                                y="-11"
                                width="56"
                                height="17"
                                rx="8.5"
                                fill="rgba(0, 71, 151, 0.92)"
                            />
                            <text
                                x="0"
                                y="1"
                                textAnchor="middle"
                                style={{
                                    fill: "#ffffff",
                                    fontSize: "9.5px",
                                    fontWeight: 700,
                                }}
                            >
                                {formatTick(point.total)}
                            </text>
                        </g>
                    )}
                    <circle
                        className="glass-chart-dot-halo"
                        cx={point.cx}
                        cy={point.cy}
                        r="8"
                    />
                    <circle
                        className="glass-chart-dot"
                        cx={point.cx}
                        cy={point.cy}
                        r="4.5"
                    >
                        <title>{`${point.label} · ${money(point.total)}`}</title>
                    </circle>
                    <text x={point.cx} y={height - 8} textAnchor="middle">
                        {point.label}
                    </text>
                </g>
            ))}
        </svg>
    );
}

export function StatusDonut({ orders = [] }: { orders?: AdminRow[] }) {
    const safeOrders = Array.isArray(orders) ? orders : [];
    const counts = safeOrders.reduce((accumulator: any, order: any) => {
        const label = order?.status || "Sin estado";
        accumulator[label] = (accumulator[label] || 0) + 1;
        return accumulator;
    }, {});
    const entries = Object.entries(counts) as [string, number][];
    const total = safeOrders.length;

    if (!total) {
        return (
            <p className="glass-empty">
                Aún no hay pedidos registrados para mostrar su distribución.
            </p>
        );
    }

    const radius = 52;
    const circumference = 2 * Math.PI * radius;
    let offset = 0;

    return (
        <div className="glass-donut-wrap">
            <svg
                viewBox="0 0 140 140"
                className="glass-chart-svg"
                role="img"
                aria-label="Distribución de los últimos pedidos por estado"
            >
                <circle
                    cx="70"
                    cy="70"
                    r={radius}
                    fill="rgba(255,255,255,0.45)"
                    stroke="rgba(0,71,151,0.09)"
                    strokeWidth="16"
                />
                {entries.map(([label, count], index) => {
                    const length = (count / total) * circumference;
                    const segment = (
                        <circle
                            key={label}
                            cx="70"
                            cy="70"
                            r={radius}
                            fill="none"
                            stroke={DONUT_COLORS[index % DONUT_COLORS.length]}
                            strokeWidth="16"
                            strokeDasharray={`${Math.max(length - 2, 0)} ${circumference - Math.max(length - 2, 0)}`}
                            strokeDashoffset={-offset}
                            strokeLinecap="round"
                            transform="rotate(-90 70 70)"
                        >
                            <title>{`${adminText(label, "status")} · ${count}`}</title>
                        </circle>
                    );
                    offset += length;
                    return segment;
                })}
                <text
                    className="glass-donut-center"
                    x="70"
                    y="72"
                    textAnchor="middle"
                >
                    {total}
                </text>
                <text
                    className="glass-donut-caption"
                    x="70"
                    y="88"
                    textAnchor="middle"
                >
                    pedidos
                </text>
            </svg>
            <ul className="glass-legend">
                {entries.map(([label, count], index) => {
                    const pct = Math.round((count / total) * 100);
                    const color = DONUT_COLORS[index % DONUT_COLORS.length];
                    return (
                        <li key={label}>
                            <div className="glass-legend-row">
                                <span>
                                    <i style={{ background: color }} />
                                    {adminText(label, "status")}
                                </span>
                                <strong>
                                    {count} <small>({pct}%)</small>
                                </strong>
                            </div>
                            <div className="glass-legend-bar">
                                <span
                                    style={{
                                        width: `${pct}%`,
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
