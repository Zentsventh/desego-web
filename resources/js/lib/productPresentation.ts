export interface ProductPresentationInput {
    name?: string | null;
    description?: string | null;
    included_items?: string[] | string | null;
}

export interface ProductPresentation {
    includedList: string[];
    includedNote: string | null;
    cardDescription: string;
    detailDescription: string;
}

function capitalizeFirst(value: string): string {
    const trimmed = value.trim().replace(/\.+$/, "").trim();
    if (!trimmed) {
        return "";
    }
    return trimmed.charAt(0).toUpperCase() + trimmed.slice(1);
}

function splitComboText(raw: string): string[] {
    return raw
        .split(/\s*\+\s*|\s*[;•\n]\s*/)
        .map(capitalizeFirst)
        .filter((item) => item.length > 0);
}

function normalizeComparable(value: string): string {
    return value
        .toLowerCase()
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .replace(/[^a-z0-9]+/g, " ")
        .trim();
}

export function formatProductPresentation(
    product: ProductPresentationInput,
): ProductPresentation {
    const rawDesc = (product.description ?? "").trim();
    const rawIncluded = Array.isArray(product.included_items)
        ? product.included_items.join(" + ").trim()
        : String(product.included_items ?? "").trim();

    let includedList: string[] = [];
    let includedNote: string | null = null;

    if (rawIncluded) {
        const parts = splitComboText(rawIncluded);
        if (parts.length >= 2) {
            includedList = parts;
        } else if (parts.length === 1) {
            includedNote = parts[0];
        }
    }

    // Detect descriptions like "Plato Colosal que incluye A + B + C..." or "A + B + C"
    let editorialPrefix = "";
    const queIncluyeMatch = rawDesc.match(
        /^(.*?)\b(?:que\s+)?incluye\s*:?\s*(.+)$/i,
    );

    if (queIncluyeMatch) {
        editorialPrefix = queIncluyeMatch[1]
            .trim()
            .replace(/[,:;-]+$/, "")
            .trim();
        const tail = queIncluyeMatch[2].trim();
        if (includedList.length === 0 && tail.includes("+")) {
            const tailParts = splitComboText(tail);
            if (tailParts.length >= 2) {
                includedList = tailParts;
            }
        }
    } else if (includedList.length === 0 && rawDesc.includes("+")) {
        const descParts = splitComboText(rawDesc);
        if (descParts.length >= 2) {
            includedList = descParts;
        }
    }

    let cardDescription: string;
    let detailDescription: string;

    if (includedList.length >= 2) {
        const countLabel = `${includedList.length} especialidades incluidas`;
        if (editorialPrefix) {
            const cleanPrefix = capitalizeFirst(editorialPrefix);
            cardDescription = `${cleanPrefix} · ${countLabel}.`;
            detailDescription = `${cleanPrefix}, preparado al momento para disfrutar en mesa o en casa.`;
        } else {
            cardDescription = `Combinación marina con ${countLabel}. Ver detalle.`;
            detailDescription =
                "Combinación preparada al momento con ingredientes frescos de nuestra barra marina.";
        }
    } else if (includedNote) {
        const noteRedundant =
            !rawDesc ||
            normalizeComparable(rawDesc).includes(
                normalizeComparable(includedNote),
            );
        cardDescription =
            !noteRedundant && rawDesc
                ? rawDesc
                : "Combinación marina preparada al momento. Ver detalle.";
        detailDescription =
            !noteRedundant && rawDesc
                ? rawDesc
                : "Preparado al momento con ingredientes frescos seleccionados en nuestra cocina marina.";
    } else {
        cardDescription =
            rawDesc ||
            "Preparado al momento con el sabor tradicional de DeSego.";
        detailDescription =
            rawDesc ||
            "Preparado al momento con ingredientes frescos seleccionados en nuestra cocina marina.";
    }

    return {
        includedList,
        includedNote,
        cardDescription,
        detailDescription,
    };
}
