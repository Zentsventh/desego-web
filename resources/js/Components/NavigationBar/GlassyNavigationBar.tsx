import React, { useState, useEffect, useRef } from "react";
import "./GlassyNavigationBar.css";

export interface GlassyNavTab {
    id: string;
    label: string;
    icon: React.ComponentType<{ size?: number; className?: string }>;
    badge?: number;
    hasDot?: boolean;
}

export interface GlassyNavigationBarProps {
    activeTab?: string;
    onChangeTab?: (tabId: string) => void;
    tabs?: GlassyNavTab[];
    className?: string;
}

export function HomeVectorIcon({
    size = 20,
    className = "",
}: {
    size?: number;
    className?: string;
}) {
    return (
        <svg
            width={size}
            height={size}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.9"
            strokeLinecap="round"
            strokeLinejoin="round"
            className={className}
            aria-hidden="true"
        >
            <path d="M3 10.5L12 3l9 7.5" />
            <path d="M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5" />
            <path d="M9 21V13a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v8" />
        </svg>
    );
}

export function SearchVectorIcon({
    size = 20,
    className = "",
}: {
    size?: number;
    className?: string;
}) {
    return (
        <svg
            width={size}
            height={size}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.9"
            strokeLinecap="round"
            strokeLinejoin="round"
            className={className}
            aria-hidden="true"
        >
            <circle cx="11" cy="11" r="7" />
            <path d="M21 21l-4.35-4.35" />
        </svg>
    );
}

export function CreateVectorIcon({
    size = 20,
    className = "",
}: {
    size?: number;
    className?: string;
}) {
    return (
        <svg
            width={size}
            height={size}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2.1"
            strokeLinecap="round"
            strokeLinejoin="round"
            className={className}
            aria-hidden="true"
        >
            <path d="M12 5v14M5 12h14" />
        </svg>
    );
}

export function InboxVectorIcon({
    size = 20,
    className = "",
}: {
    size?: number;
    className?: string;
}) {
    return (
        <svg
            width={size}
            height={size}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.9"
            strokeLinecap="round"
            strokeLinejoin="round"
            className={className}
            aria-hidden="true"
        >
            <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5z" />
        </svg>
    );
}

export function SavedVectorIcon({
    size = 20,
    className = "",
}: {
    size?: number;
    className?: string;
}) {
    return (
        <svg
            width={size}
            height={size}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.9"
            strokeLinecap="round"
            strokeLinejoin="round"
            className={className}
            aria-hidden="true"
        >
            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
            <circle cx="12" cy="7" r="4" />
        </svg>
    );
}

function generateWavePath(
    cx: number,
    totalWidth = 500,
    baselineY = 55,
    peakY = 8,
    W = 42,
    R = 19,
): string {
    const leftX = Math.max(0, cx - W);
    const rightX = Math.min(totalWidth, cx + W);

    const cpL1 = leftX + 14;
    const cpL2 = cx - R - 6;
    const midYL = peakY + 26;
    const targetYL = peakY + 16;

    const cpR1 = cx + R + 6;
    const cpR2 = rightX - 14;

    const p1 = `C ${cpL1.toFixed(2)},${baselineY} ${cpL2.toFixed(2)},${midYL.toFixed(2)} ${(cx - R).toFixed(2)},${targetYL.toFixed(2)}`;
    const p2 = `C ${(cx - R + 2).toFixed(2)},${(peakY + 4).toFixed(2)} ${(cx - 11).toFixed(2)},${peakY} ${cx.toFixed(2)},${peakY}`;
    const p3 = `C ${(cx + 11).toFixed(2)},${peakY} ${(cx + R - 2).toFixed(2)},${(peakY + 4).toFixed(2)} ${(cx + R).toFixed(2)},${targetYL.toFixed(2)}`;
    const p4 = `C ${cpR1.toFixed(2)},${midYL.toFixed(2)} ${cpR2.toFixed(2)},${baselineY} ${rightX.toFixed(2)},${baselineY}`;

    return `M 0,${baselineY} L ${leftX.toFixed(2)},${baselineY} ${p1} ${p2} ${p3} ${p4} L ${totalWidth},${baselineY}`;
}

/**
 * Glassy Navigation Tabs V5 — Exact Circular Dome & Fine Laser Line
 * Modo claro azul corporativo (#004797) con cúpula circular y trazo láser delgado.
 */
export default function GlassyNavigationBar({
    activeTab = "home",
    onChangeTab = () => {},
    tabs,
    className = "",
}: GlassyNavigationBarProps) {
    const defaultTabs: GlassyNavTab[] = [
        { id: "home", label: "Home", icon: HomeVectorIcon },
        { id: "search", label: "Search", icon: SearchVectorIcon },
        { id: "create", label: "Create", icon: CreateVectorIcon },
        { id: "inbox", label: "Inbox", icon: InboxVectorIcon, hasDot: true },
        { id: "saved", label: "Saved", icon: SavedVectorIcon },
    ];

    const currentTabs = tabs && tabs.length > 0 ? tabs : defaultTabs;
    const numTabs = currentTabs.length;

    const activeIndex = Math.max(
        0,
        currentTabs.findIndex((t) => t.id === activeTab),
    );

    const tabWidth = 500 / numTabs;
    const targetX = (activeIndex + 0.5) * tabWidth;

    const [renderX, setRenderX] = useState<number>(targetX);
    const currentXRef = useRef<number>(targetX);
    const animRef = useRef<number | null>(null);

    useEffect(() => {
        let startTime: number | null = null;
        const duration = 360;
        const startX = currentXRef.current;
        const dist = targetX - startX;

        const easeOutBack = (t: number) => {
            const c1 = 1.25;
            const c3 = c1 + 1;
            return 1 + c3 * Math.pow(t - 1, 3) + c1 * Math.pow(t - 1, 2);
        };

        const animate = (timestamp: number) => {
            if (!startTime) startTime = timestamp;
            const elapsed = timestamp - startTime;
            const progress = Math.min(elapsed / duration, 1);
            const eased = easeOutBack(progress);

            const nextX = startX + dist * eased;
            currentXRef.current = nextX;
            setRenderX(nextX);

            if (progress < 1) {
                animRef.current = requestAnimationFrame(animate);
            } else {
                currentXRef.current = targetX;
                setRenderX(targetX);
            }
        };

        if (animRef.current) cancelAnimationFrame(animRef.current);
        animRef.current = requestAnimationFrame(animate);

        return () => {
            if (animRef.current) cancelAnimationFrame(animRef.current);
        };
    }, [targetX]);

    const wavePath = generateWavePath(renderX, 500, 55, 8, 42, 19);

    return (
        <div className={`glassy-nav-wrapper ${className}`.trim()}>
            <div className="glassy-nav-ambient-glow" aria-hidden="true" />

            <nav className="glassy-nav-dock" aria-label="Navegación principal">
                <div
                    className="glassy-active-radial-glow"
                    style={{
                        left: `${(renderX / 500) * 100}%`,
                    }}
                    aria-hidden="true"
                />

                <svg
                    viewBox="0 0 500 64"
                    preserveAspectRatio="none"
                    className="glassy-neon-dynamic-svg"
                    aria-hidden="true"
                >
                    <defs>
                        <linearGradient
                            id="glassyNeonGrad"
                            x1="0"
                            y1="0"
                            x2="500"
                            y2="0"
                            gradientUnits="userSpaceOnUse"
                        >
                            <stop
                                offset="0%"
                                stopColor="#004797"
                                stopOpacity="0.35"
                            />
                            <stop
                                offset={`${Math.max(0, (renderX - 55) / 5)}%`}
                                stopColor="#075DB8"
                                stopOpacity="0.7"
                            />
                            <stop
                                offset={`${Math.max(0, (renderX - 18) / 5)}%`}
                                stopColor="#00D4FF"
                                stopOpacity="0.95"
                            />
                            <stop
                                offset={`${renderX / 5}%`}
                                stopColor="#FFFFFF"
                                stopOpacity="1"
                            />
                            <stop
                                offset={`${Math.min(100, (renderX + 18) / 5)}%`}
                                stopColor="#00D4FF"
                                stopOpacity="0.95"
                            />
                            <stop
                                offset={`${Math.min(100, (renderX + 55) / 5)}%`}
                                stopColor="#075DB8"
                                stopOpacity="0.7"
                            />
                            <stop
                                offset="100%"
                                stopColor="#004797"
                                stopOpacity="0.35"
                            />
                        </linearGradient>

                        <filter
                            id="glassyFineLaserGlow"
                            x="-20%"
                            y="-40%"
                            width="140%"
                            height="180%"
                        >
                            <feDropShadow
                                dx="0"
                                dy="0"
                                stdDeviation="1.5"
                                floodColor="#00D4FF"
                                floodOpacity="0.85"
                            />
                            <feDropShadow
                                dx="0"
                                dy="0"
                                stdDeviation="3.5"
                                floodColor="#004797"
                                floodOpacity="0.35"
                            />
                        </filter>

                        <radialGradient
                            id="glassyOrbGrad"
                            cx="35%"
                            cy="35%"
                            r="65%"
                        >
                            <stop offset="0%" stopColor="#FFFFFF" />
                            <stop offset="50%" stopColor="#00D4FF" />
                            <stop offset="100%" stopColor="#004797" />
                        </radialGradient>

                        <filter
                            id="glassyOrbGlow"
                            x="-60%"
                            y="-60%"
                            width="220%"
                            height="220%"
                        >
                            <feDropShadow
                                dx="0"
                                dy="0"
                                stdDeviation="1.5"
                                floodColor="#FFFFFF"
                                floodOpacity="1"
                            />
                            <feDropShadow
                                dx="0"
                                dy="0"
                                stdDeviation="3"
                                floodColor="#00D4FF"
                                floodOpacity="0.9"
                            />
                            <feDropShadow
                                dx="0"
                                dy="0"
                                stdDeviation="6"
                                floodColor="#004797"
                                floodOpacity="0.5"
                            />
                        </filter>
                    </defs>

                    <path
                        d={wavePath}
                        fill="none"
                        stroke="url(#glassyNeonGrad)"
                        strokeWidth="1.6"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        filter="url(#glassyFineLaserGlow)"
                    />

                    <circle
                        cx={renderX}
                        cy={33}
                        r={2.2}
                        fill="url(#glassyOrbGrad)"
                        filter="url(#glassyOrbGlow)"
                    />
                </svg>

                <div className="glassy-tabs-row">
                    {currentTabs.map((tab, idx) => {
                        const Icon = tab.icon;
                        const isActive = activeIndex === idx;

                        return (
                            <button
                                key={tab.id || idx}
                                type="button"
                                className={`glassy-tab-item ${isActive ? "is-active" : ""}`}
                                onClick={() => onChangeTab(tab.id)}
                                aria-label={tab.label}
                                aria-current={isActive ? "page" : undefined}
                            >
                                <div className="glassy-tab-icon-wrap">
                                    <Icon
                                        size={20}
                                        className="glassy-vector-svg"
                                    />
                                    {(tab.badge ?? 0) > 0 && (
                                        <span className="glassy-badge-counter">
                                            {tab.badge}
                                        </span>
                                    )}
                                    {tab.hasDot && (
                                        <span className="glassy-badge-dot" />
                                    )}
                                </div>
                                <span className="glassy-tab-label">
                                    {tab.label}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </nav>
        </div>
    );
}
