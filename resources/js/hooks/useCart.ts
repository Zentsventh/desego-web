import { useCallback, useEffect, useMemo, useState } from "react";

const STORAGE_KEY = "desego.cart.v1";
const MAX_PER_PRODUCT = 20;

export type SelectedOptionInput = number | string | { id: number | string };

export type CartProductOption = {
    id: number | string;
    name: string;
    price_delta: number | string;
};

export type CartProduct = {
    id: number;
    price: number | string;
    name?: string;
    option_groups?: Array<{
        id?: number;
        name: string;
        is_required?: boolean;
        max_selections?: number;
        options?: CartProductOption[];
    }>;
};

export type ResolvedCartOption = {
    id: number;
    group_name: string;
    name: string;
    price_delta: number;
};

type CartLine = {
    key: string;
    id: number;
    quantity: number;
    notes: string;
    selected_options: SelectedOptionInput[];
};

export type CartItem = {
    key: string;
    product: CartProduct;
    quantity: number;
    notes: string;
    selected_options: ResolvedCartOption[];
    unitPrice: number;
    lineTotal: number;
};

export type CartState = {
    items: CartItem[];
    count: number;
    subtotal: number;
    add: (
        id: number,
        amount?: number,
        selectedOptions?: SelectedOptionInput[],
        notes?: string,
    ) => void;
    setQuantity: (keyOrId: string | number, quantity: number) => void;
    updateNotes: (keyOrId: string | number, notes: string) => void;
    clear: () => void;
    maxPerProduct: number;
};

function isRecord(value: unknown): value is Record<string, unknown> {
    return typeof value === "object" && value !== null && !Array.isArray(value);
}

function toOptionId(option: unknown): number | null {
    const rawId = isRecord(option) ? option.id : option;
    const id = Number(rawId);

    return Number.isInteger(id) && id > 0 ? id : null;
}

function normalizeSelectedOptions(value: unknown): SelectedOptionInput[] {
    if (!Array.isArray(value)) {
        return [];
    }

    return value.flatMap((option): SelectedOptionInput[] => {
        const id = toOptionId(option);
        if (id === null) {
            return [];
        }

        return [id];
    });
}

function buildLineKey(
    productId: number,
    selectedOptions: SelectedOptionInput[] = [],
): string {
    const optionIds = selectedOptions
        .map((option) => toOptionId(option))
        .filter((id): id is number => id !== null)
        .sort((left, right) => left - right);

    return `${productId}:${optionIds.join(",")}`;
}

function readStoredCartLines(): CartLine[] {
    try {
        const stored: unknown = JSON.parse(
            localStorage.getItem(STORAGE_KEY) ?? "[]",
        );
        if (!Array.isArray(stored)) {
            return [];
        }

        return stored.flatMap((line): CartLine[] => {
            if (
                !isRecord(line) ||
                !Number.isInteger(line.id) ||
                !Number.isInteger(line.quantity) ||
                Number(line.id) < 1 ||
                Number(line.quantity) < 1
            ) {
                return [];
            }

            const id = Number(line.id);
            const quantity = Math.min(Number(line.quantity), MAX_PER_PRODUCT);
            const selectedOptions = normalizeSelectedOptions(
                line.selected_options,
            );
            const key =
                typeof line.key === "string" && line.key !== ""
                    ? line.key
                    : buildLineKey(id, selectedOptions);

            return [
                {
                    key,
                    id,
                    quantity,
                    notes:
                        typeof line.notes === "string"
                            ? line.notes.slice(0, 180)
                            : "",
                    selected_options: selectedOptions,
                },
            ];
        });
    } catch {
        return [];
    }
}

/**
 * Keeps catalog prices authoritative while restoring cart quantities and selected option IDs.
 */
export function useCart(products: CartProduct[]): CartState {
    const [lines, setLines] = useState<CartLine[]>(readStoredCartLines);

    useEffect(() => {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(lines));
        } catch {
            // Private or full browser storage must not prevent checkout.
        }
    }, [lines]);

    const items = useMemo(() => {
        const productsById = new Map(
            products.map((product) => [product.id, product]),
        );

        return lines.flatMap((line): CartItem[] => {
            const product = productsById.get(line.id);
            if (!product) {
                return [];
            }

            const validOptionsById = new Map<number, ResolvedCartOption>();
            for (const group of product.option_groups ?? []) {
                for (const option of group.options ?? []) {
                    const id = Number(option.id);
                    if (Number.isInteger(id) && id > 0) {
                        validOptionsById.set(id, {
                            id,
                            group_name: group.name,
                            name: option.name,
                            price_delta: Number(option.price_delta) || 0,
                        });
                    }
                }
            }

            const resolvedOptions = line.selected_options.flatMap((option) => {
                const id = toOptionId(option);
                const resolved =
                    id === null ? undefined : validOptionsById.get(id);

                return resolved ? [resolved] : [];
            });

            const optionsDelta = resolvedOptions.reduce(
                (total, option) => total + option.price_delta,
                0,
            );
            const unitPrice = Number(product.price) + optionsDelta;

            return [
                {
                    key: line.key || buildLineKey(product.id, resolvedOptions),
                    product,
                    quantity: line.quantity,
                    notes: line.notes,
                    selected_options: resolvedOptions,
                    unitPrice,
                    lineTotal: unitPrice * line.quantity,
                },
            ];
        });
    }, [lines, products]);

    const add = useCallback(
        (
            id: number,
            amount = 1,
            selectedOptions: SelectedOptionInput[] = [],
            notes = "",
        ) => {
            const cleanNotes = notes.trim().slice(0, 180);
            const lineKey = buildLineKey(id, selectedOptions);
            const normalizedAmount = Number(amount) || 1;

            setLines((current) => {
                const existing = current.find(
                    (line) =>
                        (line.key ||
                            buildLineKey(line.id, line.selected_options)) ===
                        lineKey,
                );

                if (!existing) {
                    return [
                        ...current,
                        {
                            key: lineKey,
                            id,
                            quantity: Math.min(
                                Math.max(1, normalizedAmount),
                                MAX_PER_PRODUCT,
                            ),
                            notes: cleanNotes,
                            selected_options:
                                normalizeSelectedOptions(selectedOptions),
                        },
                    ];
                }

                return current.map((line) =>
                    (line.key ||
                        buildLineKey(line.id, line.selected_options)) ===
                    lineKey
                        ? {
                              ...line,
                              quantity: Math.min(
                                  line.quantity + normalizedAmount,
                                  MAX_PER_PRODUCT,
                              ),
                              notes: cleanNotes || line.notes,
                          }
                        : line,
                );
            });
        },
        [],
    );

    const setQuantity = useCallback(
        (keyOrId: string | number, quantity: number) => {
            setLines((current) =>
                quantity <= 0
                    ? current.filter(
                          (line) => line.key !== keyOrId && line.id !== keyOrId,
                      )
                    : current.map((line) =>
                          line.key === keyOrId || line.id === keyOrId
                              ? {
                                    ...line,
                                    quantity: Math.min(
                                        quantity,
                                        MAX_PER_PRODUCT,
                                    ),
                                }
                              : line,
                      ),
            );
        },
        [],
    );

    const updateNotes = useCallback(
        (keyOrId: string | number, notes: string) => {
            const cleanNotes = notes.slice(0, 180);
            setLines((current) =>
                current.map((line) =>
                    line.key === keyOrId || line.id === keyOrId
                        ? { ...line, notes: cleanNotes }
                        : line,
                ),
            );
        },
        [],
    );

    const clear = useCallback(() => setLines([]), []);
    const count = items.reduce((total, item) => total + item.quantity, 0);
    const subtotal = items.reduce((total, item) => total + item.lineTotal, 0);

    return {
        items,
        count,
        subtotal,
        add,
        setQuantity,
        updateNotes,
        clear,
        maxPerProduct: MAX_PER_PRODUCT,
    };
}
