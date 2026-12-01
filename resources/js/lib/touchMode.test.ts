import { describe, expect, it } from "vitest";
import {
    availableTouchStations,
    defaultTouchMode,
    isOperationalTouchRole,
    resolveTouchStation,
} from "./touchMode";

describe("touchMode role mapping", () => {
    it("enables touch mode by default for all operational roles and disables it for admin", () => {
        expect(isOperationalTouchRole("cocina_barra")).toBe(true);
        expect(isOperationalTouchRole("mozo")).toBe(true);
        expect(isOperationalTouchRole("limpieza")).toBe(true);
        expect(isOperationalTouchRole("caja")).toBe(true);
        expect(isOperationalTouchRole("despacho")).toBe(true);
        expect(isOperationalTouchRole("recepcion")).toBe(true);

        expect(defaultTouchMode("cocina_barra")).toBe(true);
        expect(defaultTouchMode("mozo")).toBe(true);
        expect(defaultTouchMode("admin")).toBe(false);
        expect(defaultTouchMode("responsable_personal")).toBe(false);
    });

    it("resolves the right touch station based on section, role and permissions", () => {
        expect(resolveTouchStation("cocina", "cocina_barra")).toBe("cocina");
        expect(resolveTouchStation("salon", "mozo", ["mesa.atender"])).toBe(
            "mozo",
        );
        expect(resolveTouchStation("salon", "limpieza", ["mesa.limpiar"])).toBe(
            "limpieza",
        );
        expect(
            resolveTouchStation("salon", "custom_cleaner", ["mesa.limpiar"]),
        ).toBe("limpieza");
        expect(resolveTouchStation("caja", "caja")).toBe("caja");
        expect(resolveTouchStation("delivery", "despacho")).toBe("delivery");
        expect(resolveTouchStation("reservas", "recepcion")).toBe("recepcion");
        expect(resolveTouchStation("configuracion", "admin")).toBeNull();
    });

    it("filters available touch stations according to navigation permissions", () => {
        const adminNav = [
            { key: "dashboard" },
            { key: "salon" },
            { key: "cocina" },
            { key: "caja" },
            { key: "delivery" },
            { key: "reservas" },
            { key: "configuracion" },
        ];
        const stations = availableTouchStations(adminNav, "admin", []);
        expect(stations.map((s) => s.station)).toEqual([
            "mozo",
            "limpieza",
            "cocina",
            "caja",
            "delivery",
            "recepcion",
        ]);
    });
});
