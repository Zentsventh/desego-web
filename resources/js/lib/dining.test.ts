import { afterEach, describe, expect, it, vi } from "vitest";
import { diningApi, qrMatrix } from "./dining";

afterEach(() => {
    vi.unstubAllGlobals();
});

describe("local dining utilities", () => {
    it("creates a deterministic 37 by 37 QR matrix with finder patterns", () => {
        const matrix = qrMatrix("https://desego.example/mesa/abc");

        expect(matrix).toHaveLength(37);
        expect(matrix.every((row) => row.length === 37)).toBe(true);
        expect(matrix[0][0]).toBe(1);
        expect(matrix[1][1]).toBe(0);
        expect(matrix[3][3]).toBe(1);
        expect(qrMatrix("https://desego.example/mesa/abc")).toEqual(matrix);
    });

    it("rejects QR values that exceed the byte capacity, including multibyte text", () => {
        expect(() => qrMatrix("a".repeat(107))).toThrow(/demasiado largo/);
        expect(() => qrMatrix("á".repeat(54))).toThrow(/demasiado largo/);
    });

    it("sends dining tokens and returns typed server data", async () => {
        const fetchMock = vi.fn().mockResolvedValue({
            ok: true,
            status: 200,
            json: async () => ({ ok: true, order_id: 12 }),
        });
        vi.stubGlobal("fetch", fetchMock);

        const result = await diningApi<{ ok: boolean; order_id: number }>(
            "orders",
            {
                token: "table-token",
                method: "POST",
                body: { product_id: 3 },
            },
        );

        expect(result.order_id).toBe(12);
        expect(fetchMock).toHaveBeenCalledWith(
            "/api/mobile/dining/orders",
            expect.objectContaining({
                method: "POST",
                body: JSON.stringify({ product_id: 3 }),
                headers: expect.objectContaining({
                    "X-Dining-Token": "table-token",
                }),
            }),
        );
    });

    it("uses the first validation error when dining API requests fail", async () => {
        vi.stubGlobal(
            "fetch",
            vi.fn().mockResolvedValue({
                ok: false,
                status: 422,
                json: async () => ({
                    errors: { table: ["La mesa ya no está disponible."] },
                }),
            }),
        );

        await expect(diningApi("join")).rejects.toThrow(
            "La mesa ya no está disponible.",
        );
    });
});
