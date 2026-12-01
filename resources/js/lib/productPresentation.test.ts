import { describe, expect, it } from "vitest";
import { formatProductPresentation } from "./productPresentation";

describe("formatProductPresentation", () => {
    it("simplifies Ronda Marina card text and extracts structured list for details", () => {
        const result = formatProductPresentation({
            name: "Ronda Marina",
            included_items:
                "Arroz con Mariscos + Ceviche + Chicharrón de Pescado + Arroz chaufa de mariscos + Leche de Tigre",
            description:
                "Plato Colosal que incluye Arroz con Mariscos + Ceviche + Chicharrón de Pescado + Arroz chaufa de mariscos + Leche de Tigre",
        });

        expect(result.includedList).toEqual([
            "Arroz con Mariscos",
            "Ceviche",
            "Chicharrón de Pescado",
            "Arroz chaufa de mariscos",
            "Leche de Tigre",
        ]);
        expect(result.cardDescription).toBe(
            "Plato Colosal · 5 especialidades incluidas.",
        );
        expect(result.cardDescription).not.toContain("+");
        expect(result.detailDescription).not.toContain("+");
    });

    it("keeps regular single-dish editorial descriptions intact", () => {
        const result = formatProductPresentation({
            name: "Jalea Mixta",
            description:
                "Colosal bandeja de mariscos y pescado crocante con chifles, yucas doradas y sarza criolla.",
        });

        expect(result.includedList).toEqual([]);
        expect(result.includedNote).toBeNull();
        expect(result.cardDescription).toContain("Colosal bandeja de mariscos");
    });
});
