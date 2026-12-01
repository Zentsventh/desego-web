export type TouchStation =
    | "mozo"
    | "cocina"
    | "limpieza"
    | "caja"
    | "delivery"
    | "recepcion";

export interface TouchStationMeta {
    station: TouchStation;
    sectionKey: string;
    label: string;
    subtitle: string;
}

export const TOUCH_STORAGE_KEY = "desego.admin.touch_mode.v1";

const OPERATIONAL_TOUCH_ROLES = new Set<string>([
    "cocina_barra",
    "mozo",
    "limpieza",
    "caja",
    "despacho",
    "recepcion",
]);

export const TOUCH_STATIONS: Record<TouchStation, TouchStationMeta> = {
    mozo: {
        station: "mozo",
        sectionKey: "salon",
        label: "Salón · Mozo",
        subtitle: "Mesas, comandas y llamados en 1 toque",
    },
    cocina: {
        station: "cocina",
        sectionKey: "cocina",
        label: "Cocina (KDS)",
        subtitle: "Comandas por estación y entrega en 1 toque",
    },
    limpieza: {
        station: "limpieza",
        sectionKey: "salon",
        label: "Limpieza",
        subtitle: "Mesas por limpiar listas en 1 toque",
    },
    caja: {
        station: "caja",
        sectionKey: "caja",
        label: "Caja POS",
        subtitle: "Cobros rápidos y comprobantes",
    },
    delivery: {
        station: "delivery",
        sectionKey: "delivery",
        label: "Despacho",
        subtitle: "Empaque, ruta y entrega a domicilio",
    },
    recepcion: {
        station: "recepcion",
        sectionKey: "reservas",
        label: "Recepción",
        subtitle: "Confirmar reservas y asignar mesa",
    },
};

export function isOperationalTouchRole(roleCode?: string | null): boolean {
    if (!roleCode) {
        return false;
    }
    return OPERATIONAL_TOUCH_ROLES.has(roleCode);
}

export function defaultTouchMode(roleCode?: string | null): boolean {
    return isOperationalTouchRole(roleCode);
}

export function readTouchModePreference(roleCode?: string | null): boolean {
    try {
        if (typeof window !== "undefined") {
            const saved = window.localStorage.getItem(TOUCH_STORAGE_KEY);
            if (saved === "1") {
                return true;
            }
            if (saved === "0") {
                return false;
            }
        }
    } catch {
        // Ignore storage restrictions
    }
    return defaultTouchMode(roleCode);
}

export function saveTouchModePreference(enabled: boolean): void {
    try {
        if (typeof window !== "undefined") {
            window.localStorage.setItem(TOUCH_STORAGE_KEY, enabled ? "1" : "0");
        }
    } catch {
        // Ignore storage restrictions
    }
}

export function resolveTouchStation(
    section: string,
    roleCode?: string | null,
    permissions: string[] = [],
): TouchStation | null {
    if (section === "cocina") {
        return "cocina";
    }
    if (section === "salon") {
        const onlyCleaning =
            roleCode === "limpieza" ||
            (permissions.includes("mesa.limpiar") &&
                !permissions.includes("mesa.atender"));
        return onlyCleaning ? "limpieza" : "mozo";
    }
    if (section === "caja") {
        return "caja";
    }
    if (section === "delivery") {
        return "delivery";
    }
    if (section === "reservas") {
        return "recepcion";
    }
    return null;
}

export function availableTouchStations(
    navigation: Array<{ key: string; title?: string }>,
    roleCode?: string | null,
    permissions: string[] = [],
): TouchStationMeta[] {
    const keys = new Set(navigation.map((item) => item.key));
    const list: TouchStationMeta[] = [];

    if (keys.has("salon")) {
        const canClean =
            roleCode === "admin" || permissions.includes("mesa.limpiar");
        const canAttend =
            roleCode === "admin" || permissions.includes("mesa.atender");

        if (roleCode === "limpieza") {
            list.push(TOUCH_STATIONS.limpieza);
        } else {
            if (canAttend) {
                list.push(TOUCH_STATIONS.mozo);
            }
            if (canClean) {
                list.push(TOUCH_STATIONS.limpieza);
            }
            if (!canAttend && !canClean) {
                list.push(TOUCH_STATIONS.mozo);
            }
        }
    }
    if (keys.has("cocina")) {
        list.push(TOUCH_STATIONS.cocina);
    }
    if (keys.has("caja")) {
        list.push(TOUCH_STATIONS.caja);
    }
    if (keys.has("delivery")) {
        list.push(TOUCH_STATIONS.delivery);
    }
    if (keys.has("reservas")) {
        list.push(TOUCH_STATIONS.recepcion);
    }

    return list;
}
