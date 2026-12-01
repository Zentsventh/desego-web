import { useSyncExternalStore } from "react";

export type BreakpointTier =
    | "2xs" // <= 359px (Galaxy Fold cover, ultra-compact phones)
    | "xs" // 360px - 479px (Standard & Plus phones)
    | "sm" // 480px - 639px (Large phablets, small foldables)
    | "md" // 640px - 767px (Portrait mini tablets, landscape phones)
    | "lg" // 768px - 1023px (Tablets portrait & compact landscape)
    | "xl" // 1024px - 1279px (Tablets Pro landscape, compact laptops)
    | "2xl" // 1280px - 1599px (Standard laptops & desktops)
    | "3xl" // 1600px - 2299px (Full HD 1080p & QHD monitors)
    | "4k"; // >= 2300px (2K Ultrawide, 4K UHD & TV wallboards)

export interface ViewportSnapshot {
    width: number;
    height: number;
    visualHeight: number;
    keyboardInset: number;
    tier: BreakpointTier;
    isMobile: boolean;
    isTablet: boolean;
    isDesktop: boolean;
    isUltrawide: boolean;
    isLandscapeShort: boolean;
    isCoarsePointer: boolean;
}

function resolveTier(width: number): BreakpointTier {
    if (width < 360) return "2xs";
    if (width < 480) return "xs";
    if (width < 640) return "sm";
    if (width < 768) return "md";
    if (width < 1024) return "lg";
    if (width < 1280) return "xl";
    if (width < 1600) return "2xl";
    if (width < 2300) return "3xl";
    return "4k";
}

function computeSnapshot(): ViewportSnapshot {
    if (typeof window === "undefined") {
        return {
            width: 1280,
            height: 800,
            visualHeight: 800,
            keyboardInset: 0,
            tier: "2xl",
            isMobile: false,
            isTablet: false,
            isDesktop: true,
            isUltrawide: false,
            isLandscapeShort: false,
            isCoarsePointer: false,
        };
    }

    const width = Math.round(window.innerWidth || 1280);
    const height = Math.round(window.innerHeight || 800);
    const vv = window.visualViewport;
    const visualHeight = Math.round(vv ? vv.height : height);
    const rawKeyboard = Math.max(
        0,
        Math.round(height - visualHeight - (vv?.offsetTop ?? 0)),
    );
    const keyboardInset = rawKeyboard > 110 ? rawKeyboard : 0;
    const tier = resolveTier(width);
    const isCoarsePointer =
        typeof window.matchMedia === "function" &&
        window.matchMedia("(pointer: coarse)").matches;

    return {
        width,
        height,
        visualHeight,
        keyboardInset,
        tier,
        isMobile: width < 768,
        isTablet: width >= 768 && width < 1024,
        isDesktop: width >= 1024,
        isUltrawide: width >= 1920,
        isLandscapeShort: width > height && height <= 520,
        isCoarsePointer,
    };
}

let currentSnapshot: ViewportSnapshot = computeSnapshot();
const listeners = new Set<() => void>();
let initialized = false;
let rafId: number | null = null;

function applyRootMetrics(snap: ViewportSnapshot): void {
    if (typeof document === "undefined") {
        return;
    }
    const root = document.documentElement;
    const scrollbarWidth = Math.max(
        0,
        window.innerWidth - root.clientWidth,
    );

    root.style.setProperty("--vw-px", `${snap.width}px`);
    root.style.setProperty("--vh-px", `${snap.height}px`);
    root.style.setProperty("--vvh-px", `${snap.visualHeight}px`);
    root.style.setProperty("--kb-inset", `${snap.keyboardInset}px`);
    root.style.setProperty("--scrollbar-w", `${scrollbarWidth}px`);

    root.dataset.bp = snap.tier;
    root.dataset.orientation =
        snap.width >= snap.height ? "landscape" : "portrait";
    root.dataset.pointer = snap.isCoarsePointer ? "coarse" : "fine";
    root.dataset.kbOpen = snap.keyboardInset > 0 ? "true" : "false";
}

function scheduleUpdate(): void {
    if (rafId !== null || typeof window === "undefined") {
        return;
    }
    rafId = window.requestAnimationFrame(() => {
        rafId = null;
        const next = computeSnapshot();
        applyRootMetrics(next);

        if (
            next.width !== currentSnapshot.width ||
            next.height !== currentSnapshot.height ||
            next.visualHeight !== currentSnapshot.visualHeight ||
            next.keyboardInset !== currentSnapshot.keyboardInset ||
            next.tier !== currentSnapshot.tier ||
            next.isCoarsePointer !== currentSnapshot.isCoarsePointer
        ) {
            currentSnapshot = next;
            listeners.forEach((listener) => listener());
        }
    });
}

export function initViewportEngine(): void {
    if (initialized || typeof window === "undefined") {
        return;
    }
    initialized = true;
    currentSnapshot = computeSnapshot();
    applyRootMetrics(currentSnapshot);

    window.addEventListener("resize", scheduleUpdate, { passive: true });
    window.addEventListener("orientationchange", scheduleUpdate, {
        passive: true,
    });

    if (window.visualViewport) {
        window.visualViewport.addEventListener("resize", scheduleUpdate, {
            passive: true,
        });
        window.visualViewport.addEventListener("scroll", scheduleUpdate, {
            passive: true,
        });
    }

    if (typeof ResizeObserver !== "undefined" && document.documentElement) {
        const ro = new ResizeObserver(scheduleUpdate);
        ro.observe(document.documentElement);
    }
}

function subscribe(callback: () => void): () => void {
    initViewportEngine();
    listeners.add(callback);
    return () => {
        listeners.delete(callback);
    };
}

function getSnapshot(): ViewportSnapshot {
    return currentSnapshot;
}

const SERVER_SNAPSHOT: ViewportSnapshot = {
    width: 1280,
    height: 800,
    visualHeight: 800,
    keyboardInset: 0,
    tier: "2xl",
    isMobile: false,
    isTablet: false,
    isDesktop: true,
    isUltrawide: false,
    isLandscapeShort: false,
    isCoarsePointer: false,
};

export function useViewport(): ViewportSnapshot {
    return useSyncExternalStore(subscribe, getSnapshot, () => SERVER_SNAPSHOT);
}
