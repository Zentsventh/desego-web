import { describe, expect, it } from "vitest";
import {
    normalizeProductSearch,
    productSearchScore,
    searchProducts,
} from "./productSearch";

describe("product search", () => {
    it("normalizes accents, case, and punctuation", () => {
        expect(normalizeProductSearch("  CHÍCHARÓN, DE PESCADO! ")).toBe(
            "chicharon de pescado",
        );
    });

    it("matches misspelled terms and rejects unmatched terms", () => {
        const product = {
            name: "Ceviche de pescado",
            category: "Platos marinos",
        };

        expect(productSearchScore(product, "cevcihe")).toBeGreaterThan(0);
        expect(productSearchScore(product, "hamburguesa")).toBeNull();
    });

    it("ranks matching products while preserving order for ties", () => {
        const products = [
            { id: 1, name: "Ceviche clásico", category: "Ceviches" },
            { id: 2, name: "Ceviche mixto", category: "Ceviches" },
            { id: 3, name: "Arroz con mariscos", category: "Arroces" },
        ];

        expect(searchProducts(products, "ceviche").map(({ id }) => id)).toEqual(
            [1, 2],
        );
    });

    it("returns all products for an empty or stop-word-only query", () => {
        const products = [
            { id: 1, name: "Ceviche" },
            { id: 2, name: "Arroz" },
        ];

        expect(searchProducts(products, "   ")).toBe(products);
        expect(searchProducts(products, "de la y")).toBe(products);
    });
});
