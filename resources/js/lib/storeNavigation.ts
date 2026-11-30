import { router } from "@inertiajs/react";

export const STORE_SECTION_PATHS = {
    inicio: "/",
    carta: "/carta",
    esencia: "/nuestra-esencia",
    reservas: "/reservar",
    contacto: "/ubicacion",
} as const;

type StoreSection = keyof typeof STORE_SECTION_PATHS;

const STORE_PATH_SECTIONS = Object.fromEntries(
    Object.entries(STORE_SECTION_PATHS).map(([section, path]) => [
        path,
        section,
    ]),
) as Record<string, StoreSection>;

function scrollToStoreSection(section: StoreSection): void {
    if (section === "inicio") {
        window.scrollTo({ top: 0, behavior: "smooth" });
        return;
    }

    document.getElementById(section)?.scrollIntoView({
        behavior: "smooth",
        block: "start",
    });
}

export function navigateToStoreSection(
    section: string,
    event?: { preventDefault(): void },
): void {
    event?.preventDefault();

    if (!Object.hasOwn(STORE_SECTION_PATHS, section)) {
        return;
    }

    const storeSection = section as StoreSection;
    const path = STORE_SECTION_PATHS[storeSection];

    if (window.location.pathname === path) {
        if (window.location.hash) {
            window.history.replaceState(window.history.state, "", path);
        }
        scrollToStoreSection(storeSection);
        return;
    }

    router.visit(path, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => scrollToStoreSection(storeSection),
    });
}

export function syncStoreSectionLocation(): void {
    const legacySection = window.location.hash.slice(1);
    if (Object.hasOwn(STORE_SECTION_PATHS, legacySection)) {
        const storeSection = legacySection as StoreSection;
        const path = STORE_SECTION_PATHS[storeSection];
        window.history.replaceState(window.history.state, "", path);
        requestAnimationFrame(() => scrollToStoreSection(storeSection));
        return;
    }

    const section = STORE_PATH_SECTIONS[window.location.pathname];
    if (section) {
        requestAnimationFrame(() => scrollToStoreSection(section));
    }
}
