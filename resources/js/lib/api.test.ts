import { afterEach, describe, expect, it, vi } from "vitest";
import { ApiError, api } from "./api";

afterEach(() => {
    vi.unstubAllGlobals();
});

describe("api client", () => {
    it("serializes requests and rotates the CSRF token from server responses", async () => {
        const fetchMock = vi
            .fn()
            .mockResolvedValueOnce({
                ok: true,
                status: 200,
                json: async () => ({ ok: true, csrfToken: "rotated-token" }),
            })
            .mockResolvedValueOnce({
                ok: true,
                status: 200,
                json: async () => ({ ok: true }),
            });
        vi.stubGlobal("fetch", fetchMock);

        await api("/api/orders", {
            method: "POST",
            body: { order_id: 7 },
            query: { page: 2, include: "items", ignored: null },
        });
        await api("/api/orders");

        expect(fetchMock).toHaveBeenNthCalledWith(
            1,
            expect.objectContaining({ search: "?page=2&include=items" }),
            expect.objectContaining({
                method: "POST",
                body: JSON.stringify({ order_id: 7 }),
                headers: expect.objectContaining({
                    "Content-Type": "application/json",
                }),
            }),
        );
        expect(fetchMock.mock.calls[1][1]).toEqual(
            expect.objectContaining({
                headers: expect.objectContaining({
                    "X-CSRF-TOKEN": "rotated-token",
                }),
            }),
        );
    });

    it("preserves HTTP status and server message in request errors", async () => {
        vi.stubGlobal(
            "fetch",
            vi.fn().mockResolvedValue({
                ok: false,
                status: 503,
                json: async () => ({
                    message: "Servicio temporalmente no disponible.",
                }),
            }),
        );

        await expect(api("/api/orders")).rejects.toMatchObject({
            name: "ApiError",
            message: "Servicio temporalmente no disponible.",
            status: 503,
        });
    });

    it("treats an application-level failure as an error even with HTTP 200", async () => {
        vi.stubGlobal(
            "fetch",
            vi.fn().mockResolvedValue({
                ok: true,
                status: 200,
                json: async () => ({ ok: false, message: "No autorizado." }),
            }),
        );

        await expect(api("/api/orders")).rejects.toBeInstanceOf(ApiError);
    });
});
