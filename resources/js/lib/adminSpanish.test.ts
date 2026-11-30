import { describe, expect, it } from "vitest";
import { adminDateTime, adminModuleTitle, adminText } from "./adminSpanish";

describe("admin labels and date formatting", () => {
    it("maps common states and support workflow statuses", () => {
        expect(adminText("PAID", "status")).toBe("Pagado");
        expect(adminText("closed", "status", "soporte")).toBe("Resuelto");
        expect(adminText(true)).toBe("Sí");
    });

    it("formats audit event codes and falls back for unknown values safely", () => {
        expect(adminText("orders.order_created", "event_code")).toContain(
            "Pedidos",
        );
        expect(adminText("__proto__")).toBe("__proto__");
        expect(adminText(null)).toBe("—");
    });

    it("uses translated module titles and formats dates in Lima time", () => {
        expect(adminModuleTitle({ key: "delivery", title: "Delivery" })).toBe(
            "Entregas a domicilio",
        );
        expect(adminModuleTitle({ key: "custom", title: "Custom" })).toBe(
            "Custom",
        );
        expect(adminDateTime("not-a-date")).toBe("not-a-date");
        expect(adminDateTime(null)).toBe("—");
    });
});
