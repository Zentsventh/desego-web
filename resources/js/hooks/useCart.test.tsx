import { act, renderHook } from "@testing-library/react";
import { beforeEach, describe, expect, it } from "vitest";
import { useCart, type CartProduct } from "./useCart";

const STORAGE_KEY = "desego.cart.v1";

beforeEach(() => {
    localStorage.clear();
});

describe("useCart", () => {
    it("recalculates saved options from current catalog prices", () => {
        localStorage.setItem(
            STORAGE_KEY,
            JSON.stringify([
                {
                    id: 1,
                    quantity: 2,
                    notes: "  sin cebolla  ",
                    selected_options: [{ id: 10, price_delta: 999 }],
                },
            ]),
        );

        const products: CartProduct[] = [
            {
                id: 1,
                price: 10,
                option_groups: [
                    {
                        name: "Acompañamiento",
                        options: [
                            { id: 10, name: "Camote extra", price_delta: 2.5 },
                        ],
                    },
                ],
            },
        ];

        const { result } = renderHook(() => useCart(products));

        expect(result.current.items[0]).toMatchObject({
            quantity: 2,
            notes: "  sin cebolla  ",
            unitPrice: 12.5,
            lineTotal: 25,
            selected_options: [{ id: 10, price_delta: 2.5 }],
        });
        expect(result.current.subtotal).toBe(25);
    });

    it("ignores options no longer present in the current catalog", () => {
        localStorage.setItem(
            STORAGE_KEY,
            JSON.stringify([{ id: 1, quantity: 1, selected_options: [999] }]),
        );

        const { result } = renderHook(() => useCart([{ id: 1, price: 12 }]));

        expect(result.current.items[0].selected_options).toEqual([]);
        expect(result.current.subtotal).toBe(12);
    });

    it("caps quantities and removes a line when its quantity reaches zero", () => {
        const { result } = renderHook(() => useCart([{ id: 1, price: 12 }]));

        act(() => result.current.add(1, 40));
        expect(result.current.items[0].quantity).toBe(20);

        act(() => result.current.setQuantity(1, 0));
        expect(result.current.items).toEqual([]);
        expect(result.current.count).toBe(0);
    });

    it("discards malformed persisted lines and trims persisted notes", () => {
        localStorage.setItem(
            STORAGE_KEY,
            JSON.stringify([
                { id: 0, quantity: 1 },
                { id: 1, quantity: 2, notes: ` ${"a".repeat(190)} ` },
            ]),
        );

        const { result } = renderHook(() => useCart([{ id: 1, price: 10 }]));

        expect(result.current.items).toHaveLength(1);
        expect(result.current.items[0].notes).toHaveLength(180);
    });
});
