import React, { useEffect, useMemo, useRef, useState } from "react";
import { Head } from "@inertiajs/react";
import { ChevronLeft, ChevronRight, X as LucideX } from "lucide-react";
import { diningApi } from "../../lib/dining";
import { searchProducts } from "../../lib/productSearch";
import { formatProductPresentation } from "../../lib/productPresentation";
import { money } from "../../Components/Restaurant/ShopParts";
import DishModel from "../../Components/Restaurant/DishModel";
import GlassyNavigationBar, {
    HomeVectorIcon,
    SearchVectorIcon,
    CreateVectorIcon,
    InboxVectorIcon,
    SavedVectorIcon,
} from "../../Components/NavigationBar/GlassyNavigationBar";
import {
    Plus,
    Minus,
    ArrowUpRight,
    Fish,
    Check,
    Search,
    UtensilsCrossed,
    Receipt,
    CreditCard,
    Bell,
    Clock3,
    ChefHat,
    UsersRound,
    X,
    Sparkles,
    AlertTriangle,
} from "../../Components/Restaurant/Icons";
import "../../../css/dining.css";

const visitLabels = {
    open: "Mesa Activa",
    checkout: "Cuenta Solicitada",
    paid: "Cuenta Pagada",
    cleaning: "Mesa en Limpieza",
    closed: "Visita Finalizada",
};

interface DiningProduct {
    id: number | string;
    name: string;
    category: string;
    price: number;
    image: string;
    description?: string;
    included_items?: string[] | string | null;
    model_url?: string | null;
    allergens?: string | null;
    can_order?: boolean;
}

interface DiningOrderLine {
    id: number | string;
    quantity: number;
    product_name: string;
    notes?: string | null;
    line_total: number;
}

interface DiningOrder {
    id: number | string;
    status: string;
    order_number: string;
    is_mine: boolean;
    total: number;
    items: DiningOrderLine[];
}

interface DiningMember {
    id: number | string;
    name: string;
    created_at?: string;
}

interface DiningSession {
    visit: {
        status: string;
        join_code?: string | null;
        started_at?: string;
        id?: string;
    };
    table?: { id?: number | string; number?: string; label?: string };
    members?: DiningMember[];
    orders: DiningOrder[];
    requests: { status: string; notes?: string }[];
    balance: number;
    subtotal_balance?: number;
    advance_credit?: number;
    my_balance: number;
    unapplied_credit: number;
    niubiz_sandbox: boolean;
    direct_payment?: {
        enabled?: boolean;
        yape_number?: string;
        holder?: string;
    } | null;
    inventory_warning?: string;
    member_token?: string;
    [key: string]: unknown;
}

interface TablePageProps {
    tablePreview: {
        table: { label: string; number?: string };
        maintenance?: boolean;
        occupied?: boolean;
        can_join: boolean;
    };
    qrToken: string;
    catalog?: { products?: DiningProduct[] };
}

type TableTab = "menu" | "orders" | "cart" | "bill" | "waiter";

function getOrderStatusInfo(status: string): {
    label: string;
    description: string;
    tone: string;
    icon: React.ComponentType<{ size?: number }>;
    step: number;
} {
    const s = (status || "").toLowerCase();
    if (s.includes("listo") || s === "ready") {
        return {
            label: "Listo en pase",
            description:
                "Tu plato está terminado y el mesero lo está llevando a la mesa.",
            tone: "ready",
            icon: Sparkles,
            step: 3,
        };
    }
    if (s.includes("prepar") || s.includes("cocina") || s === "preparing") {
        return {
            label: "En preparación",
            description: "Cocina está elaborando tus platos en este momento.",
            tone: "cooking",
            icon: ChefHat,
            step: 2,
        };
    }
    if (s.includes("entreg") || s.includes("servid") || s === "delivered") {
        return {
            label: "Servido en mesa",
            description: "Entregado en tu mesa. ¡Buen provecho!",
            tone: "delivered",
            icon: Check,
            step: 4,
        };
    }
    if (s.includes("cancel")) {
        return {
            label: "Cancelado",
            description: "Este pedido fue cancelado.",
            tone: "cancelled",
            icon: AlertTriangle,
            step: 0,
        };
    }
    return {
        label: "Recibido en cola",
        description: "Orden confirmada en el sistema, en espera de cocina.",
        tone: "pending",
        icon: Clock3,
        step: 1,
    };
}

export default function Table({
    tablePreview: initialTablePreview,
    qrToken,
    catalog,
}: TablePageProps) {
    const storageKey = `desego.dining.${qrToken}`;
    const [tablePreview, setTablePreview] = useState(initialTablePreview);
    const [token, setToken] = useState(() => {
        try {
            const params = new URLSearchParams(window.location.search);
            const staffToken = params.get("staff_token");
            if (staffToken && staffToken.length === 64) {
                localStorage.setItem(storageKey, staffToken);
                return staffToken;
            }
            return localStorage.getItem(storageKey) || "";
        } catch {
            return "";
        }
    });

    const [state, setState] = useState<DiningSession | null>(null);
    const joined = state !== null;
    useEffect(() => {
        if (joined) return;
        let active = true;
        let pending = false;

        async function refreshPreview() {
            if (pending || document.hidden) return;
            pending = true;
            try {
                const preview = await diningApi<TablePageProps["tablePreview"]>(
                    `tables/${qrToken}`,
                );
                if (active) setTablePreview(preview);
            } catch {
                // Keep the last status and retry on the next interval.
            } finally {
                pending = false;
            }
        }

        void refreshPreview();
        const timer = window.setInterval(refreshPreview, 4000);
        return () => {
            active = false;
            window.clearInterval(timer);
        };
    }, [joined, qrToken]);

    const [name, setName] = useState("");
    const [confirmed, setConfirmed] = useState(false);
    const [error, setError] = useState("");
    const [busy, setBusy] = useState(false);
    const [cart, setCart] = useState<Record<string, number>>({});
    const [notes, setNotes] = useState("");
    const [showNotesInput, setShowNotesInput] = useState(false);
    const [detail, setDetail] = useState<DiningProduct | null>(null);
    const [rotation, setRotation] = useState({ x: 0, y: 0 });
    const [notice, setNotice] = useState("");
    const [productQuery, setProductQuery] = useState("");
    const [productCategory, setProductCategory] = useState("all");
    const [activeTab, setActiveTab] = useState<TableTab>("menu");
    const [dismissedCartBar, setDismissedCartBar] = useState(false);

    // Share & Friends states
    const [showShareModal, setShowShareModal] = useState(false);
    const [copiedCode, setCopiedCode] = useState(false);
    const [copiedLink, setCopiedLink] = useState(false);
    const [dismissedInviteBanner, setDismissedInviteBanner] = useState(false);

    const categoriesScrollRef = useRef<HTMLDivElement | null>(null);
    const [canScrollLeft, setCanScrollLeft] = useState(false);
    const [canScrollRight, setCanScrollRight] = useState(true);

    const checkoutKey = useRef(crypto.randomUUID());
    const products = catalog?.products || [];

    const categories = useMemo(
        () => [
            ...new Set(
                products
                    .map((product) => product.category)
                    .filter((category): category is string =>
                        Boolean(category),
                    ),
            ),
        ],
        [products],
    );

    const categoryCounts = useMemo(() => {
        const counts: Record<string, number> = { all: products.length };
        products.forEach((p) => {
            if (p.category) {
                counts[p.category] = (counts[p.category] || 0) + 1;
            }
        });
        return counts;
    }, [products]);

    const checkScrollPositions = () => {
        const el = categoriesScrollRef.current;
        if (!el) return;
        setCanScrollLeft(el.scrollLeft > 6);
        setCanScrollRight(el.scrollLeft + el.clientWidth < el.scrollWidth - 6);
    };

    const scrollCategories = (offset: number) => {
        if (categoriesScrollRef.current) {
            categoriesScrollRef.current.scrollBy({
                left: offset,
                behavior: "smooth",
            });
        }
    };

    useEffect(() => {
        checkScrollPositions();
        const el = categoriesScrollRef.current;
        if (el) {
            el.addEventListener("scroll", checkScrollPositions, {
                passive: true,
            });
        }
        window.addEventListener("resize", checkScrollPositions);
        return () => {
            if (el) el.removeEventListener("scroll", checkScrollPositions);
            window.removeEventListener("resize", checkScrollPositions);
        };
    }, [categories]);

    const visibleProducts = useMemo(() => {
        const categoryProducts =
            productCategory === "all"
                ? products
                : products.filter(
                      (product) => product.category === productCategory,
                  );
        return searchProducts(categoryProducts, productQuery);
    }, [products, productCategory, productQuery]);

    const total = products.reduce(
        (sum, product) => sum + product.price * (cart[product.id] || 0),
        0,
    );
    const count = Object.values(cart).reduce(
        (sum, quantity) => sum + quantity,
        0,
    );

    const activeOrdersCount = useMemo(() => {
        if (!state?.orders) return 0;
        return state.orders.filter(
            (o) =>
                !["Entregado", "Cancelado", "delivered", "cancelled"].includes(
                    o.status,
                ),
        ).length;
    }, [state?.orders]);

    const pendingRequest = useMemo(() => {
        if (!state?.requests) return null;
        return state.requests.find((r) =>
            ["pending", "acknowledged"].includes(r.status),
        );
    }, [state?.requests]);

    useEffect(() => {
        if (!token) return;
        let active = true;
        async function refresh() {
            try {
                const result = await diningApi<DiningSession>("session", {
                    token,
                });
                if (active) {
                    setState(result);
                    setError("");
                }
            } catch (e) {
                const msg = e instanceof Error ? e.message : String(e);
                const isInvalidSession =
                    msg.includes("sesión") ||
                    msg.includes("401") ||
                    msg.includes("404") ||
                    msg.includes("no es válida") ||
                    msg.includes("No encontramos");
                if (isInvalidSession) {
                    try {
                        localStorage.removeItem(storageKey);
                    } catch {}
                    if (active) {
                        setToken("");
                        setState(null);
                    }
                } else if (active) {
                    setError(msg || "No se pudo actualizar la visita.");
                }
            }
        }
        refresh();
        const timer = setInterval(() => {
            if (!document.hidden) refresh();
        }, 4000);
        return () => {
            active = false;
            clearInterval(timer);
        };
    }, [token]);

    async function run(task: () => Promise<void>): Promise<void> {
        setBusy(true);
        setError("");
        try {
            await task();
        } catch (e) {
            setError(
                e instanceof Error
                    ? e.message
                    : "No se pudo completar la acción.",
            );
        } finally {
            setBusy(false);
        }
    }

    async function join(
        event: React.FormEvent<HTMLFormElement>,
    ): Promise<void> {
        event.preventDefault();
        if (!tablePreview.can_join) return;
        await run(async () => {
            const next = await diningApi<DiningSession>(
                `tables/${qrToken}/join`,
                {
                    method: "POST",
                    body: {
                        name,
                        confirm: confirmed,
                        member_token: token || undefined,
                    },
                },
            );
            const nextMemberToken = next.member_token ?? token;
            setToken(nextMemberToken);
            try {
                localStorage.setItem(storageKey, nextMemberToken);
            } catch {}
            setState(next);
        });
    }

    function quantity(id: DiningProduct["id"], value: number): void {
        if (busy) return;
        setCart((current) => {
            const next = { ...current };
            if (value <= 0) {
                delete next[id];
            } else {
                next[id] = Math.min(value, 20);
                setDismissedCartBar(false);
            }
            return next;
        });
    }

    async function order(): Promise<void> {
        await run(async () => {
            const result = await diningApi<DiningSession>("orders", {
                token,
                method: "POST",
                body: {
                    checkout_key: checkoutKey.current,
                    items: Object.entries(cart).map(([id, qty]) => ({
                        product_id: Number(id),
                        quantity: qty,
                    })),
                    notes,
                },
            });
            setState(result);
            setCart({});
            setNotes("");
            setShowNotesInput(false);
            checkoutKey.current = crypto.randomUUID();
            setNotice(
                result.inventory_warning ||
                    "¡Pedido recibido en cocina! Puedes ver su progreso en Mis Pedidos.",
            );
            setActiveTab("orders"); // Auto switch to orders tab to see status
        });
    }

    async function attention(kind: string, noteText = ""): Promise<void> {
        await run(async () => {
            const body = noteText ? { kind, notes: noteText } : { kind };
            setState(
                await diningApi<DiningSession>("requests", {
                    token,
                    method: "POST",
                    body,
                }),
            );
            setNotice(
                noteText
                    ? `Avisamos al personal: ${noteText}.`
                    : kind === "bill"
                      ? "Cuenta solicitada. El personal se acerca a tu mesa."
                      : "Llamada al mesero enviada.",
            );
        });
    }

    function forget() {
        try {
            localStorage.removeItem(storageKey);
        } catch {}
        setToken("");
        setState(null);
    }

    const directPayment = state?.direct_payment;

    return (
        <main className={`dining-client ${state ? "has-bottom-nav" : ""}`}>
            <Head title={`${tablePreview.table.label} · DeSego Cevichería`} />

            {/* Top Brand Bar */}
            <header className="dining-client-header">
                <a
                    href="/"
                    className="dining-client-brand"
                    aria-label="DESEGO Inicio"
                >
                    <img
                        src="/assets/desego-logo.png"
                        alt="DeSego Cevichería"
                        className="dining-client-logo-img"
                    />
                </a>
                <div className="dining-header-table-badge">
                    <span className="table-name">
                        {tablePreview.table.label}
                    </span>
                    {state?.visit?.status && (
                        <span
                            className={`status-pill status-${state.visit.status}`}
                        >
                            <span className="status-live-beacon" />
                            {visitLabels[
                                state.visit.status as keyof typeof visitLabels
                            ] || state.visit.status}
                        </span>
                    )}
                    {state?.visit?.join_code &&
                        state.visit.status === "open" && (
                            <button
                                type="button"
                                className="dining-header-join-code-btn"
                                onClick={() => setShowShareModal(true)}
                                title="Compartir código de mesa con amigos"
                            >
                                <UsersRound size={13} />
                                <span>
                                    Mesa:{" "}
                                    <strong>#{state.visit.join_code}</strong>
                                </span>
                                <span className="join-pill-action">Unir +</span>
                            </button>
                        )}
                </div>
            </header>

            {/* Notifications and Alerts */}
            {error && (
                <div className="dining-error-toast" role="alert">
                    <AlertTriangle size={18} />
                    <span>{error}</span>
                    <button
                        type="button"
                        onClick={() => setError("")}
                        aria-label="Cerrar error"
                    >
                        <X size={15} />
                    </button>
                </div>
            )}

            {notice && (
                <div className="dining-notice-toast" role="status">
                    <Check size={18} />
                    <span>{notice}</span>
                    <button
                        type="button"
                        onClick={() => setNotice("")}
                        aria-label="Cerrar aviso"
                    >
                        <X size={15} />
                    </button>
                </div>
            )}

            {/* 1. WELCOME / JOIN VIEW (if not joined yet) */}
            {!state ? (
                <section className="dining-welcome-container">
                    <div className="dining-welcome-hero">
                        <span className="dining-eyebrow">
                            EXPERIENCIA EN MESA
                        </span>
                        <h1>Tu mesa. Tu momento.</h1>
                        <p>
                            Pide directo a cocina marina, sigue tus pedidos en
                            tiempo real y solicita atención sin esperar.
                        </p>
                    </div>

                    <form onSubmit={join} className="dining-welcome-card">
                        {!tablePreview.can_join ? (
                            <div
                                className="dining-welcome-occupied-banner"
                                role="status"
                            >
                                <div className="occupied-banner-icon">
                                    <Clock3 size={20} />
                                </div>
                                <div className="occupied-banner-text">
                                    <strong>
                                        {tablePreview.maintenance
                                            ? "Mesa fuera de servicio"
                                            : tablePreview.occupied
                                              ? "Ingreso no disponible"
                                              : "Mesa temporalmente no disponible"}
                                    </strong>
                                    <p>
                                        Escanea el QR de una mesa disponible o
                                        consulta al personal.
                                    </p>
                                </div>
                            </div>
                        ) : (
                            <div className="dining-welcome-occupied-banner">
                                <div className="occupied-banner-icon">
                                    <UsersRound size={20} />
                                </div>
                                <div className="occupied-banner-text">
                                    <strong>
                                        {tablePreview.occupied
                                            ? "Mesa en servicio"
                                            : "Mesa disponible"}
                                    </strong>
                                    <p>
                                        Ingresa tu nombre y confirma que estás
                                        en esta mesa para unirte.
                                    </p>
                                </div>
                            </div>
                        )}

                        <label className="dining-input-group">
                            <span>¿Cómo te llamas?</span>
                            <input
                                autoComplete="given-name"
                                required
                                minLength={2}
                                maxLength={100}
                                value={name}
                                onChange={(e) => setName(e.target.value)}
                                placeholder="Tu nombre o apodo"
                            />
                        </label>

                        <label className="dining-checkbox-label">
                            <input
                                type="checkbox"
                                required
                                checked={confirmed}
                                onChange={(e) => setConfirmed(e.target.checked)}
                            />
                            <span>
                                Estoy ubicado en esta mesa y deseo ingresar.
                            </span>
                        </label>

                        <button
                            type="submit"
                            className="dining-btn-primary"
                            disabled={busy || !tablePreview.can_join}
                        >
                            {busy
                                ? "Ingresando a tu mesa…"
                                : tablePreview.can_join
                                  ? "Listo, estoy en la mesa"
                                  : "Mesa no disponible"}
                            <ArrowUpRight size={18} />
                        </button>
                    </form>
                </section>
            ) : (
                <>
                    {/* VISITATION FINISHED */}
                    {["closed", "cleaning"].includes(state.visit.status) ? (
                        <section className="dining-card dining-empty-card">
                            <Fish size={48} />
                            <h2>Gracias por visitarnos</h2>
                            <p>
                                Tu experiencia en {tablePreview.table.label} ha
                                concluido. ¡Esperamos verte pronto!
                            </p>
                            <button
                                type="button"
                                className="dining-btn-secondary"
                                onClick={forget}
                            >
                                Finalizar en este teléfono
                            </button>
                        </section>
                    ) : (
                        <>
                            {/* TOP SHORTCUT BANNER FOR ACTIVE ORDERS (when in menu tab) */}
                            {activeTab === "menu" &&
                                (activeOrdersCount > 0 || pendingRequest) && (
                                    <div className="dining-active-status-bar">
                                        {activeOrdersCount > 0 && (
                                            <button
                                                type="button"
                                                className="dining-status-pill-btn"
                                                onClick={() =>
                                                    setActiveTab("orders")
                                                }
                                            >
                                                <span className="pulse-dot" />
                                                <span>
                                                    <strong>
                                                        {activeOrdersCount}
                                                    </strong>{" "}
                                                    {activeOrdersCount === 1
                                                        ? "pedido en curso"
                                                        : "pedidos en curso"}
                                                </span>
                                                <span className="link-text">
                                                    Ver progreso ↗
                                                </span>
                                            </button>
                                        )}
                                        {pendingRequest && (
                                            <div className="dining-pending-mozo-tag">
                                                <Bell size={14} />
                                                <span>
                                                    {pendingRequest.status ===
                                                    "acknowledged"
                                                        ? "Mesero va en camino a tu mesa"
                                                        : "Mesero solicitado"}
                                                </span>
                                            </div>
                                        )}
                                    </div>
                                )}

                            {/* TAB 1: CARTA / MENU */}
                            {activeTab === "menu" && (
                                <section className="dining-tab-content dining-tab-menu">
                                    {/* FRIENDS INVITE STRIP */}
                                    {state?.visit?.join_code &&
                                        state.visit.status === "open" &&
                                        !dismissedInviteBanner && (
                                            <div className="dining-friends-invite-strip">
                                                <div className="invite-strip-left">
                                                    <div className="invite-strip-icon">
                                                        <UsersRound size={20} />
                                                    </div>
                                                    <div className="invite-strip-text">
                                                        <div className="invite-strip-badge">
                                                            <span className="badge-sparkle">
                                                                ✨
                                                            </span>
                                                            <span>
                                                                Mesa Compartida
                                                            </span>
                                                        </div>
                                                        <span className="invite-strip-title">
                                                            ¿Comiendo con amigos
                                                            o familia?
                                                        </span>
                                                        <span className="invite-strip-desc">
                                                            Comparte el código{" "}
                                                            <button
                                                                type="button"
                                                                className="invite-code-pill"
                                                                aria-label="Compartir código de invitación"
                                                                onClick={() =>
                                                                    setShowShareModal(
                                                                        true,
                                                                    )
                                                                }
                                                                title="Toca para compartir"
                                                            >
                                                                #
                                                                {
                                                                    state.visit
                                                                        .join_code
                                                                }
                                                            </button>{" "}
                                                            para que se unan y
                                                            pidan desde sus
                                                            teléfonos.
                                                        </span>
                                                    </div>
                                                </div>
                                                <div className="invite-strip-actions">
                                                    <button
                                                        type="button"
                                                        className="invite-strip-btn-primary"
                                                        onClick={() =>
                                                            setShowShareModal(
                                                                true,
                                                            )
                                                        }
                                                    >
                                                        <UsersRound size={14} />
                                                        <span>Unir amigos</span>
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className="invite-strip-close"
                                                        onClick={() =>
                                                            setDismissedInviteBanner(
                                                                true,
                                                            )
                                                        }
                                                        title="Ocultar aviso"
                                                        aria-label="Cerrar aviso"
                                                    >
                                                        <X size={15} />
                                                    </button>
                                                </div>
                                            </div>
                                        )}

                                    {/* STICKY SEARCH & CATEGORIES BAR */}
                                    <div className="dining-sticky-bar">
                                        <div className="dining-search-row">
                                            <div className="dining-search-box">
                                                <Search size={16} />
                                                <input
                                                    type="search"
                                                    value={productQuery}
                                                    onChange={(e) =>
                                                        setProductQuery(
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder="Buscar ceviche, causas, bebidas..."
                                                    aria-label="Buscar en la carta"
                                                />
                                                {productQuery && (
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setProductQuery("")
                                                        }
                                                        className="clear-search-btn"
                                                    >
                                                        <X size={14} />
                                                    </button>
                                                )}
                                            </div>
                                        </div>

                                        {categories.length > 0 && (
                                            <div className="dining-categories-carousel-wrap">
                                                {canScrollLeft && (
                                                    <button
                                                        type="button"
                                                        className="categories-carousel-arrow left"
                                                        onClick={() =>
                                                            scrollCategories(
                                                                -240,
                                                            )
                                                        }
                                                        aria-label="Ver categorías anteriores"
                                                    >
                                                        <ChevronLeft
                                                            size={16}
                                                        />
                                                    </button>
                                                )}

                                                <nav
                                                    ref={categoriesScrollRef}
                                                    className="dining-categories-sticky-scroll"
                                                    aria-label="Categorías"
                                                >
                                                    <button
                                                        type="button"
                                                        className={`dining-category-pill ${productCategory === "all" ? "is-active" : ""}`}
                                                        onClick={(e) => {
                                                            setProductCategory(
                                                                "all",
                                                            );
                                                            e.currentTarget.scrollIntoView(
                                                                {
                                                                    behavior:
                                                                        "smooth",
                                                                    inline: "center",
                                                                    block: "nearest",
                                                                },
                                                            );
                                                        }}
                                                    >
                                                        <span>
                                                            Toda la carta
                                                        </span>
                                                        <span className="pill-count">
                                                            {categoryCounts.all ||
                                                                products.length}
                                                        </span>
                                                    </button>
                                                    {categories.map((cat) => (
                                                        <button
                                                            key={cat}
                                                            type="button"
                                                            className={`dining-category-pill ${productCategory === cat ? "is-active" : ""}`}
                                                            onClick={(e) => {
                                                                setProductCategory(
                                                                    cat,
                                                                );
                                                                e.currentTarget.scrollIntoView(
                                                                    {
                                                                        behavior:
                                                                            "smooth",
                                                                        inline: "center",
                                                                        block: "nearest",
                                                                    },
                                                                );
                                                            }}
                                                        >
                                                            <span>{cat}</span>
                                                            <span className="pill-count">
                                                                {categoryCounts[
                                                                    cat
                                                                ] || 0}
                                                            </span>
                                                        </button>
                                                    ))}
                                                </nav>

                                                {canScrollRight && (
                                                    <button
                                                        type="button"
                                                        className="categories-carousel-arrow right"
                                                        onClick={() =>
                                                            scrollCategories(
                                                                240,
                                                            )
                                                        }
                                                        aria-label="Ver más categorías"
                                                    >
                                                        <ChevronRight
                                                            size={16}
                                                        />
                                                    </button>
                                                )}
                                            </div>
                                        )}
                                    </div>

                                    {/* DISHES LIST HEADER COUNTER */}
                                    <div className="dining-products-header-bar">
                                        <div className="dining-products-counter">
                                            <span className="counter-dot" />
                                            <span>
                                                <strong>
                                                    {visibleProducts.length}
                                                </strong>{" "}
                                                {visibleProducts.length === 1
                                                    ? "plato disponible"
                                                    : "platos disponibles"}
                                            </span>
                                            {productCategory !== "all" && (
                                                <span className="active-cat-badge">
                                                    <span>
                                                        en{" "}
                                                        <strong>
                                                            {productCategory}
                                                        </strong>
                                                    </span>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setProductCategory(
                                                                "all",
                                                            )
                                                        }
                                                        className="clear-cat-btn"
                                                        title="Ver toda la carta"
                                                        aria-label="Quitar filtro de categoría"
                                                    >
                                                        <LucideX
                                                            size={11}
                                                            strokeWidth={2.8}
                                                        />
                                                    </button>
                                                </span>
                                            )}
                                        </div>
                                    </div>

                                    {/* DISHES LIST */}
                                    <div className="dining-products-grid">
                                        {visibleProducts.map((product) => {
                                            const qty = cart[product.id] || 0;
                                            return (
                                                <article
                                                    key={product.id}
                                                    className="dining-product-card"
                                                >
                                                    <button
                                                        type="button"
                                                        className="dining-product-img-box"
                                                        aria-label={`Ver detalles de ${product.name}`}
                                                        onClick={() => {
                                                            setDetail(product);
                                                            setRotation({
                                                                x: 0,
                                                                y: 0,
                                                            });
                                                        }}
                                                    >
                                                        <img
                                                            src={product.image}
                                                            alt={product.name}
                                                            loading="lazy"
                                                        />
                                                        {product.model_url && (
                                                            <span className="badge-3d">
                                                                3D
                                                            </span>
                                                        )}
                                                    </button>

                                                    <div className="dining-product-info">
                                                        <div className="dining-product-meta">
                                                            <span className="dining-product-cat">
                                                                {
                                                                    product.category
                                                                }
                                                            </span>
                                                            {product.can_order ===
                                                                false && (
                                                                <span className="dining-tag-exhausted">
                                                                    Agotado
                                                                </span>
                                                            )}
                                                        </div>
                                                        <h3 className="dining-product-name">
                                                            <button
                                                                type="button"
                                                                className="dining-product-name-button"
                                                                onClick={() =>
                                                                    setDetail(
                                                                        product,
                                                                    )
                                                                }
                                                            >
                                                                {product.name}
                                                            </button>
                                                        </h3>
                                                        <p className="dining-product-desc">
                                                            {
                                                                formatProductPresentation(
                                                                    product,
                                                                )
                                                                    .cardDescription
                                                            }
                                                        </p>

                                                        <div className="dining-product-actions">
                                                            <span className="dining-product-price">
                                                                {money(
                                                                    product.price,
                                                                )}
                                                            </span>

                                                            <div className="dining-quantity-selector">
                                                                {qty > 0 && (
                                                                    <>
                                                                        <button
                                                                            type="button"
                                                                            className="qty-btn"
                                                                            disabled={
                                                                                busy
                                                                            }
                                                                            onClick={() =>
                                                                                quantity(
                                                                                    product.id,
                                                                                    qty -
                                                                                        1,
                                                                                )
                                                                            }
                                                                            aria-label="Disminuir"
                                                                        >
                                                                            <Minus
                                                                                size={
                                                                                    15
                                                                                }
                                                                            />
                                                                        </button>
                                                                        <span className="qty-val">
                                                                            {
                                                                                qty
                                                                            }
                                                                        </span>
                                                                    </>
                                                                )}
                                                                <button
                                                                    type="button"
                                                                    className={`qty-btn qty-btn-add ${qty > 0 ? "qty-has-items" : ""}`}
                                                                    disabled={
                                                                        busy ||
                                                                        product.can_order ===
                                                                            false ||
                                                                        state
                                                                            .visit
                                                                            .status !==
                                                                            "open" ||
                                                                        qty >=
                                                                            20
                                                                    }
                                                                    onClick={() =>
                                                                        quantity(
                                                                            product.id,
                                                                            qty +
                                                                                1,
                                                                        )
                                                                    }
                                                                    aria-label="Agregar"
                                                                >
                                                                    <Plus
                                                                        size={
                                                                            15
                                                                        }
                                                                    />
                                                                    {qty ===
                                                                        0 && (
                                                                        <span className="add-text">
                                                                            Pedir
                                                                        </span>
                                                                    )}
                                                                </button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </article>
                                            );
                                        })}

                                        {visibleProducts.length === 0 && (
                                            <div className="dining-no-results">
                                                <Search size={32} />
                                                <p>
                                                    No se encontraron platos que
                                                    coincidan.
                                                </p>
                                                <button
                                                    type="button"
                                                    className="dining-btn-secondary"
                                                    onClick={() => {
                                                        setProductQuery("");
                                                        setProductCategory(
                                                            "all",
                                                        );
                                                    }}
                                                >
                                                    Ver toda la carta
                                                </button>
                                            </div>
                                        )}
                                    </div>
                                </section>
                            )}

                            {/* TAB 2: MIS PEDIDOS / LIVING ORDERS */}
                            {activeTab === "orders" && (
                                <section className="dining-tab-content dining-tab-orders">
                                    <div className="dining-view-header">
                                        <div>
                                            <span className="dining-eyebrow">
                                                SEGUIMIENTO EN VIVO
                                            </span>
                                            <h2>Mis Pedidos en Mesa</h2>
                                        </div>
                                        {state.visit.join_code && (
                                            <button
                                                type="button"
                                                className="dining-code-pill dining-code-pill-interactive"
                                                onClick={() =>
                                                    setShowShareModal(true)
                                                }
                                                title="Unir amigos a la mesa"
                                            >
                                                <UsersRound size={13} />
                                                <span>
                                                    Código:{" "}
                                                    <strong>
                                                        #{state.visit.join_code}
                                                    </strong>
                                                </span>
                                                <span className="code-pill-cta">
                                                    Unir +
                                                </span>
                                            </button>
                                        )}
                                    </div>

                                    {/* Order list */}
                                    {state.orders.length === 0 ? (
                                        <div className="dining-card dining-empty-card">
                                            <div className="empty-card-visual">
                                                <div className="empty-card-icon-glow">
                                                    <UtensilsCrossed
                                                        size={38}
                                                    />
                                                </div>
                                            </div>
                                            <span className="empty-card-eyebrow">
                                                SEGUIMIENTO EN SALÓN
                                            </span>
                                            <h3>
                                                Tu mesa está lista para ordenar
                                            </h3>
                                            <p>
                                                Aún no has enviado pedidos a
                                                cocina. Explora nuestra carta
                                                marina y tus platos se
                                                prepararán al instante con la
                                                pesca más fresca del día.
                                            </p>
                                            <button
                                                type="button"
                                                className="dining-btn-primary empty-card-cta"
                                                onClick={() =>
                                                    setActiveTab("menu")
                                                }
                                            >
                                                <Fish size={16} />
                                                <span>
                                                    Explorar Carta Marina
                                                </span>
                                                <ArrowUpRight size={15} />
                                            </button>
                                            <div className="empty-card-perks">
                                                <div className="perk-item">
                                                    <Clock3 size={14} />
                                                    <span>
                                                        Preparación al instante
                                                    </span>
                                                </div>
                                                <div className="perk-item">
                                                    <ChefHat size={14} />
                                                    <span>
                                                        Directo a cocina
                                                    </span>
                                                </div>
                                                <div className="perk-item">
                                                    <Sparkles size={14} />
                                                    <span>100% fresco</span>
                                                </div>
                                            </div>
                                        </div>
                                    ) : (
                                        <div className="dining-orders-list">
                                            {state.orders.map((ord) => {
                                                const statusInfo =
                                                    getOrderStatusInfo(
                                                        ord.status,
                                                    );
                                                const StatusIcon =
                                                    statusInfo.icon;
                                                return (
                                                    <article
                                                        key={ord.id}
                                                        className={`dining-order-card tone-${statusInfo.tone}`}
                                                    >
                                                        <div className="dining-order-head">
                                                            <div>
                                                                <span className="order-num">
                                                                    {
                                                                        ord.order_number
                                                                    }
                                                                </span>
                                                                {ord.is_mine && (
                                                                    <span className="order-mine-badge">
                                                                        Tu
                                                                        pedido
                                                                    </span>
                                                                )}
                                                            </div>
                                                            <div
                                                                className={`order-status-badge badge-${statusInfo.tone}`}
                                                            >
                                                                <StatusIcon
                                                                    size={14}
                                                                />
                                                                <span>
                                                                    {
                                                                        statusInfo.label
                                                                    }
                                                                </span>
                                                            </div>
                                                        </div>

                                                        {/* Visual Progress Stepper */}
                                                        {statusInfo.step >
                                                            0 && (
                                                            <div className="dining-order-stepper">
                                                                <div
                                                                    className={`step-item ${statusInfo.step >= 1 ? "is-complete" : ""}`}
                                                                >
                                                                    <div className="step-dot" />
                                                                    <span>
                                                                        Recibido
                                                                    </span>
                                                                </div>
                                                                <div
                                                                    className={`step-line ${statusInfo.step >= 2 ? "is-complete" : ""}`}
                                                                />
                                                                <div
                                                                    className={`step-item ${statusInfo.step >= 2 ? "is-complete" : ""}`}
                                                                >
                                                                    <div className="step-dot" />
                                                                    <span>
                                                                        Cocina
                                                                    </span>
                                                                </div>
                                                                <div
                                                                    className={`step-line ${statusInfo.step >= 3 ? "is-complete" : ""}`}
                                                                />
                                                                <div
                                                                    className={`step-item ${statusInfo.step >= 3 ? "is-complete" : ""}`}
                                                                >
                                                                    <div className="step-dot" />
                                                                    <span>
                                                                        En pase
                                                                    </span>
                                                                </div>
                                                                <div
                                                                    className={`step-line ${statusInfo.step >= 4 ? "is-complete" : ""}`}
                                                                />
                                                                <div
                                                                    className={`step-item ${statusInfo.step >= 4 ? "is-complete" : ""}`}
                                                                >
                                                                    <div className="step-dot" />
                                                                    <span>
                                                                        Servido
                                                                    </span>
                                                                </div>
                                                            </div>
                                                        )}

                                                        <p className="dining-order-desc-hint">
                                                            {
                                                                statusInfo.description
                                                            }
                                                        </p>

                                                        {/* Item lines */}
                                                        <ul className="dining-order-items">
                                                            {ord.items.map(
                                                                (line) => (
                                                                    <li
                                                                        key={
                                                                            line.id
                                                                        }
                                                                    >
                                                                        <div className="item-name-qty">
                                                                            <span className="qty-tag">
                                                                                {
                                                                                    line.quantity
                                                                                }

                                                                                ×
                                                                            </span>
                                                                            <span className="name">
                                                                                {
                                                                                    line.product_name
                                                                                }
                                                                            </span>
                                                                            {line.notes && (
                                                                                <span className="line-note">
                                                                                    (
                                                                                    {
                                                                                        line.notes
                                                                                    }

                                                                                    )
                                                                                </span>
                                                                            )}
                                                                        </div>
                                                                        <span className="item-total">
                                                                            {money(
                                                                                line.line_total,
                                                                            )}
                                                                        </span>
                                                                    </li>
                                                                ),
                                                            )}
                                                        </ul>

                                                        <div className="dining-order-foot">
                                                            <span className="order-subtotal-label">
                                                                Subtotal:
                                                            </span>
                                                            <strong className="order-subtotal-val">
                                                                {money(
                                                                    ord.total,
                                                                )}
                                                            </strong>
                                                        </div>
                                                    </article>
                                                );
                                            })}

                                            <div className="dining-orders-quick-nav">
                                                <button
                                                    type="button"
                                                    className="dining-btn-outline"
                                                    onClick={() =>
                                                        setActiveTab("menu")
                                                    }
                                                >
                                                    <Plus size={16} />
                                                    Agregar más platos de la
                                                    carta
                                                </button>
                                                <button
                                                    type="button"
                                                    className="dining-btn-primary"
                                                    onClick={() =>
                                                        setActiveTab("bill")
                                                    }
                                                >
                                                    <CreditCard size={16} />
                                                    Ver Cuenta y Pagar (
                                                    {money(state.balance)})
                                                </button>
                                            </div>
                                        </div>
                                    )}
                                </section>
                            )}

                            {/* TAB 3: TU PEDIDO ACTUAL (CARRITO / PEDIR) */}
                            {activeTab === "cart" && (
                                <section className="dining-tab-content dining-tab-cart">
                                    <div className="dining-view-header">
                                        <div>
                                            <span className="dining-eyebrow">
                                                TU PEDIDO EN MARCHA
                                            </span>
                                            <h2>Comanda para Cocina</h2>
                                        </div>
                                        {count > 0 && (
                                            <div className="dining-code-pill">
                                                <span>Subtotal:</span>
                                                <strong>{money(total)}</strong>
                                            </div>
                                        )}
                                    </div>

                                    {count === 0 ? (
                                        <div className="dining-card dining-empty-card">
                                            <div className="empty-card-visual">
                                                <div className="empty-card-icon-glow">
                                                    <ChefHat size={38} />
                                                </div>
                                            </div>
                                            <span className="empty-card-eyebrow">
                                                COMANDA DE MESA
                                            </span>
                                            <h3>Tu comanda está esperando</h3>
                                            <p>
                                                Aún no has agregado platos a tu
                                                orden. Selecciona tus favoritos
                                                de la carta para enviarlos en
                                                conjunto a los chefs de nuestra
                                                cocina marina.
                                            </p>
                                            <button
                                                type="button"
                                                className="dining-btn-primary empty-card-cta"
                                                onClick={() =>
                                                    setActiveTab("menu")
                                                }
                                            >
                                                <Fish size={16} />
                                                <span>
                                                    Armar Pedido desde la Carta
                                                </span>
                                                <ArrowUpRight size={15} />
                                            </button>
                                            <div className="empty-card-steps">
                                                <div className="empty-step">
                                                    <span className="step-num">
                                                        1
                                                    </span>
                                                    <span>
                                                        Elige platos de la carta
                                                    </span>
                                                </div>
                                                <div className="empty-step">
                                                    <span className="step-num">
                                                        2
                                                    </span>
                                                    <span>
                                                        Agrega notas para cocina
                                                    </span>
                                                </div>
                                                <div className="empty-step">
                                                    <span className="step-num">
                                                        3
                                                    </span>
                                                    <span>
                                                        Envía la comanda con 1
                                                        toque
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    ) : (
                                        <div className="dining-cart-view-container">
                                            <div className="dining-cart-items-list">
                                                {products
                                                    .filter(
                                                        (p) =>
                                                            (cart[p.id] || 0) >
                                                            0,
                                                    )
                                                    .map((product) => {
                                                        const qty =
                                                            cart[product.id];
                                                        return (
                                                            <div
                                                                key={product.id}
                                                                className="dining-cart-item-row"
                                                            >
                                                                <div className="dining-cart-item-img">
                                                                    <img
                                                                        src={
                                                                            product.image
                                                                        }
                                                                        alt={
                                                                            product.name
                                                                        }
                                                                    />
                                                                </div>
                                                                <div className="dining-cart-item-details">
                                                                    <h4>
                                                                        {
                                                                            product.name
                                                                        }
                                                                    </h4>
                                                                    <span className="dining-cart-item-price">
                                                                        {money(
                                                                            product.price *
                                                                                qty,
                                                                        )}
                                                                    </span>
                                                                </div>
                                                                <div className="dining-quantity-selector">
                                                                    <button
                                                                        type="button"
                                                                        className="qty-btn"
                                                                        disabled={
                                                                            busy
                                                                        }
                                                                        onClick={() =>
                                                                            quantity(
                                                                                product.id,
                                                                                qty -
                                                                                    1,
                                                                            )
                                                                        }
                                                                        aria-label="Disminuir"
                                                                    >
                                                                        <Minus
                                                                            size={
                                                                                14
                                                                            }
                                                                        />
                                                                    </button>
                                                                    <span className="qty-val">
                                                                        {qty}
                                                                    </span>
                                                                    <button
                                                                        type="button"
                                                                        className="qty-btn qty-btn-add qty-has-items"
                                                                        disabled={
                                                                            busy ||
                                                                            qty >=
                                                                                20
                                                                        }
                                                                        onClick={() =>
                                                                            quantity(
                                                                                product.id,
                                                                                qty +
                                                                                    1,
                                                                            )
                                                                        }
                                                                        aria-label="Aumentar"
                                                                    >
                                                                        <Plus
                                                                            size={
                                                                                14
                                                                            }
                                                                        />
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        );
                                                    })}
                                            </div>

                                            {/* Observaciones para Cocina */}
                                            <div className="dining-cart-notes-block">
                                                <label
                                                    htmlFor="cart-kitchen-notes"
                                                    className="dining-cart-notes-label"
                                                >
                                                    Observaciones para barra o
                                                    cocina:
                                                </label>
                                                <input
                                                    id="cart-kitchen-notes"
                                                    maxLength={500}
                                                    value={notes}
                                                    disabled={busy}
                                                    onChange={(e) =>
                                                        setNotes(e.target.value)
                                                    }
                                                    placeholder="Ej: poco picante, sin culantro, alérgica a mariscos..."
                                                    className="dining-cart-notes-field"
                                                />
                                            </div>

                                            {/* Resumen y Envío */}
                                            <div className="dining-cart-checkout-box">
                                                <div className="dining-cart-total-line">
                                                    <span>Total estimado:</span>
                                                    <strong>
                                                        {money(total)}
                                                    </strong>
                                                </div>
                                                <button
                                                    type="button"
                                                    className="dining-btn-primary dining-cart-send-btn"
                                                    disabled={
                                                        busy ||
                                                        state.visit.status !==
                                                            "open"
                                                    }
                                                    onClick={() => {
                                                        order();
                                                    }}
                                                >
                                                    {busy
                                                        ? "Enviando comanda…"
                                                        : `Enviar ${count} plato${count > 1 ? "s" : ""} a Cocina ↗`}
                                                </button>
                                                <button
                                                    type="button"
                                                    className="dining-btn-secondary"
                                                    onClick={() =>
                                                        setActiveTab("menu")
                                                    }
                                                >
                                                    + Seguir agregando platos
                                                </button>
                                            </div>
                                        </div>
                                    )}
                                </section>
                            )}

                            {/* TAB 4: CUENTA Y PAGOS */}
                            {activeTab === "bill" && (
                                <section className="dining-tab-content dining-tab-bill">
                                    <div className="dining-view-header">
                                        <div>
                                            <span className="dining-eyebrow">
                                                ESTADO DE CUENTA
                                            </span>
                                            <h2>Cuenta de la Mesa</h2>
                                        </div>
                                        <span className="table-badge-large">
                                            {tablePreview.table.label}
                                        </span>
                                    </div>

                                    {/* Totals Summary Card */}
                                    <div className="dining-bill-summary-card">
                                        <div className="bill-main-total">
                                            <span>
                                                Total pendiente de la mesa
                                            </span>
                                            <h2>{money(state.balance)}</h2>
                                        </div>

                                        <div className="bill-details-rows">
                                            <div className="bill-row">
                                                <span>
                                                    Tu consumo individual
                                                </span>
                                                <strong>
                                                    {money(state.my_balance)}
                                                </strong>
                                            </div>
                                            {state.unapplied_credit > 0 && (
                                                <div className="bill-row bill-credit-row">
                                                    <span>
                                                        Crédito de reserva
                                                        aplicado
                                                    </span>
                                                    <strong>
                                                        -{" "}
                                                        {money(
                                                            state.unapplied_credit,
                                                        )}
                                                    </strong>
                                                </div>
                                            )}
                                            <div className="bill-row">
                                                <span>Estado del servicio</span>
                                                <span className="status-tag">
                                                    {
                                                        visitLabels[
                                                            state.visit
                                                                .status as keyof typeof visitLabels
                                                        ]
                                                    }
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    {/* Direct Payment Hub */}
                                    {state.balance > 0 && (
                                        <div className="dining-payment-methods-card">
                                            <div className="methods-header">
                                                <span className="dining-eyebrow">
                                                    MÉTODOS DE PAGO DISPONIBLES
                                                </span>
                                                <h3>
                                                    Paga en Mesa o por Internet
                                                </h3>
                                            </div>

                                            {/* Yape / Plin */}
                                            {directPayment?.enabled && (
                                                <div className="dining-pay-card yape-card">
                                                    <div className="pay-card-top">
                                                        <div className="pay-card-icon yape-icon">
                                                            Y
                                                        </div>
                                                        <div>
                                                            <h4>
                                                                Yape o Plin al
                                                                instante
                                                            </h4>
                                                            <p className="pay-number">
                                                                <strong>
                                                                    {
                                                                        directPayment.yape_number
                                                                    }
                                                                </strong>
                                                                <span>
                                                                    (
                                                                    {
                                                                        directPayment.holder
                                                                    }
                                                                    )
                                                                </span>
                                                            </p>
                                                        </div>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        className="dining-btn-yape"
                                                        disabled={busy}
                                                        onClick={() =>
                                                            attention(
                                                                "bill",
                                                                "Pago con Yape/Plin en mesa",
                                                            )
                                                        }
                                                    >
                                                        Ya yapeé / Confirmar con
                                                        Mesero
                                                    </button>
                                                </div>
                                            )}

                                            {/* POS Físico */}
                                            <div className="dining-pay-card">
                                                <div className="pay-card-top">
                                                    <div className="pay-card-icon pos-icon">
                                                        <CreditCard size={20} />
                                                    </div>
                                                    <div>
                                                        <h4>
                                                            Tarjeta en Mesa (POS
                                                            inalámbrico)
                                                        </h4>
                                                        <p>
                                                            El mesero llevará el
                                                            terminal a tu mesa
                                                            (Visa, Mastercard,
                                                            Amex).
                                                        </p>
                                                    </div>
                                                </div>
                                                <button
                                                    type="button"
                                                    className="dining-btn-secondary"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        attention(
                                                            "bill",
                                                            "Solicito POS físico para tarjeta en mesa",
                                                        )
                                                    }
                                                >
                                                    Pedir que traigan el POS
                                                </button>
                                            </div>

                                            {/* Efectivo */}
                                            <div className="dining-pay-card">
                                                <div className="pay-card-top">
                                                    <div className="pay-card-icon cash-icon">
                                                        💵
                                                    </div>
                                                    <div>
                                                        <h4>
                                                            Pago en Efectivo
                                                        </h4>
                                                        <p>
                                                            Paga directo al
                                                            mesero o corredor en
                                                            efectivo.
                                                        </p>
                                                    </div>
                                                </div>
                                                <button
                                                    type="button"
                                                    className="dining-btn-secondary"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        attention(
                                                            "bill",
                                                            "Pago en Efectivo en mesa",
                                                        )
                                                    }
                                                >
                                                    Pagar en Efectivo
                                                </button>
                                            </div>

                                            {/* Niubiz Web Checkout */}
                                            <div className="dining-pay-card niubiz-card">
                                                <div className="pay-card-top">
                                                    <div className="pay-card-icon online-icon">
                                                        🔒
                                                    </div>
                                                    <div>
                                                        <h4>
                                                            Pago en Línea con
                                                            Niubiz
                                                        </h4>
                                                        <p>
                                                            Paga directamente
                                                            con tarjeta desde tu
                                                            teléfono celular.
                                                        </p>
                                                    </div>
                                                </div>
                                                {state.niubiz_available ? (
                                                    <a
                                                        href={`/mesa-pago#${token}`}
                                                        className="dining-btn-niubiz"
                                                    >
                                                        Pagar con Niubiz{" "}
                                                        {state.niubiz_sandbox
                                                            ? "(Demo)"
                                                            : ""}
                                                        <ArrowUpRight
                                                            size={17}
                                                        />
                                                    </a>
                                                ) : (
                                                    <span className="dining-niubiz-unavailable">
                                                        Pago en línea no
                                                        disponible en este
                                                        momento. Solicita la
                                                        cuenta al mozo.
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    )}

                                    {state.balance <= 0 &&
                                        state.orders.length > 0 && (
                                            <div className="dining-paid-card">
                                                <div className="paid-icon-glow">
                                                    <Check size={36} />
                                                </div>
                                                <h3>¡Cuenta 100% al día!</h3>
                                                <p>
                                                    No tienes consumos
                                                    pendientes. ¡Muchas gracias
                                                    por tu visita!
                                                </p>
                                            </div>
                                        )}

                                    {state.balance <= 0 &&
                                        state.orders.length === 0 && (
                                            <div className="dining-card dining-empty-bill-card">
                                                <div className="empty-bill-icon-wrap">
                                                    <Receipt size={34} />
                                                </div>
                                                <span className="empty-card-eyebrow">
                                                    CONTROL DE CUENTA EN VIVO
                                                </span>
                                                <h3>
                                                    Sin consumos registrados aún
                                                </h3>
                                                <p>
                                                    Cada plato o bebida que
                                                    envíes a cocina se reflejará
                                                    aquí al instante con total
                                                    transparencia de tus
                                                    consumos.
                                                </p>
                                                <div className="empty-bill-perks">
                                                    <div className="bill-perk-row">
                                                        <CreditCard size={18} />
                                                        <div>
                                                            <strong>
                                                                Múltiples
                                                                métodos de pago
                                                            </strong>
                                                            <span>
                                                                Aceptamos Yape,
                                                                Plin, Tarjetas
                                                                (POS o en línea)
                                                                y Efectivo.
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <div className="bill-perk-row">
                                                        <UsersRound size={18} />
                                                        <div>
                                                            <strong>
                                                                Cuenta
                                                                compartida o
                                                                individual
                                                            </strong>
                                                            <span>
                                                                Paga el total de
                                                                la mesa o tu
                                                                consumo personal
                                                                en cualquier
                                                                momento.
                                                            </span>
                                                        </div>
                                                    </div>
                                                </div>
                                                <button
                                                    type="button"
                                                    className="dining-btn-primary empty-card-cta"
                                                    onClick={() =>
                                                        setActiveTab("menu")
                                                    }
                                                >
                                                    <Fish size={16} />
                                                    <span>
                                                        Ver Carta Marina y Pedir
                                                    </span>
                                                    <ArrowUpRight size={15} />
                                                </button>
                                            </div>
                                        )}
                                </section>
                            )}

                            {/* TAB 4: LLAMAR AL MESERO / AYUDA */}
                            {activeTab === "waiter" && (
                                <section className="dining-tab-content dining-tab-waiter">
                                    <div className="dining-view-header">
                                        <div>
                                            <span className="dining-eyebrow">
                                                ASISTENCIA EN SALÓN
                                            </span>
                                            <h2>Llamar al Personal</h2>
                                        </div>
                                    </div>

                                    {pendingRequest ? (
                                        <div className="dining-active-request-banner">
                                            <div className="status-icon-ring">
                                                <Bell size={24} />
                                            </div>
                                            <h3>
                                                {pendingRequest.status ===
                                                "acknowledged"
                                                    ? "¡El mesero va en camino!"
                                                    : "Solicitud enviada"}
                                            </h3>
                                            <p>
                                                {pendingRequest.notes ||
                                                    "El equipo de salón ya recibió tu notificación en su pantalla."}
                                            </p>
                                            <button
                                                type="button"
                                                className="dining-btn-secondary"
                                                onClick={() =>
                                                    setActiveTab("menu")
                                                }
                                            >
                                                Regresar a la carta
                                            </button>
                                        </div>
                                    ) : (
                                        <div className="dining-waiter-options">
                                            <button
                                                type="button"
                                                className="dining-waiter-action-card card-mozo"
                                                disabled={busy}
                                                onClick={() =>
                                                    attention(
                                                        "waiter",
                                                        "Atención general de mesero",
                                                    )
                                                }
                                            >
                                                <div className="icon-col icon-col-blue">
                                                    <Bell size={24} />
                                                </div>
                                                <div className="text-col">
                                                    <div className="card-tag">
                                                        Atención en Sala
                                                    </div>
                                                    <strong>
                                                        Llamar al mesero
                                                    </strong>
                                                    <span>
                                                        Para consultas,
                                                        recomendaciones de carta
                                                        o pedidos especiales en
                                                        mesa.
                                                    </span>
                                                </div>
                                                <div className="action-arrow">
                                                    <ArrowUpRight size={18} />
                                                </div>
                                            </button>

                                            <button
                                                type="button"
                                                className="dining-waiter-action-card card-cuenta"
                                                disabled={busy}
                                                onClick={() =>
                                                    attention(
                                                        "bill",
                                                        "Solicitud de Pre-cuenta en mesa",
                                                    )
                                                }
                                            >
                                                <div className="icon-col icon-col-green">
                                                    <Receipt size={24} />
                                                </div>
                                                <div className="text-col">
                                                    <div className="card-tag">
                                                        Cierre de Consumo
                                                    </div>
                                                    <strong>
                                                        Pedir la Pre-cuenta
                                                    </strong>
                                                    <span>
                                                        Te acercamos el ticket
                                                        impreso detallado para
                                                        revisar o pagar en mesa.
                                                    </span>
                                                </div>
                                                <div className="action-arrow">
                                                    <ArrowUpRight size={18} />
                                                </div>
                                            </button>

                                            <button
                                                type="button"
                                                className="dining-waiter-action-card card-cubiertos"
                                                disabled={busy}
                                                onClick={() =>
                                                    attention(
                                                        "help",
                                                        "Solicito servilletas, cubiertos o vajilla",
                                                    )
                                                }
                                            >
                                                <div className="icon-col icon-col-amber">
                                                    <UtensilsCrossed
                                                        size={24}
                                                    />
                                                </div>
                                                <div className="text-col">
                                                    <div className="card-tag">
                                                        Servicio en Mesa
                                                    </div>
                                                    <strong>
                                                        Cubiertos o Servilletas
                                                    </strong>
                                                    <span>
                                                        Vajilla adicional,
                                                        servilletas o cubiertos
                                                        limpios al instante.
                                                    </span>
                                                </div>
                                                <div className="action-arrow">
                                                    <ArrowUpRight size={18} />
                                                </div>
                                            </button>
                                        </div>
                                    )}
                                </section>
                            )}

                            {/* FLOATING CART BAR (WHEN ITEMS ARE SELECTED) - LIGHT MODE GLASSMORPHISM & CLOSE BUTTON */}
                            {count > 0 &&
                                state.visit.status === "open" &&
                                activeTab !== "cart" &&
                                !dismissedCartBar && (
                                    <div
                                        className="dining-floating-cart-bar"
                                        role="region"
                                        aria-label="Resumen de orden flotante"
                                    >
                                        <div className="cart-content-row">
                                            <button
                                                type="button"
                                                className="cart-stats"
                                                onClick={() =>
                                                    setActiveTab("cart")
                                                }
                                                title="Ver detalle del pedido"
                                            >
                                                <span className="cart-badge">
                                                    {count}
                                                </span>
                                                <div>
                                                    <strong className="cart-price">
                                                        {money(total)}
                                                    </strong>
                                                    <span className="cart-label">
                                                        {count === 1
                                                            ? "1 plato en orden"
                                                            : `${count} platos en orden`}
                                                    </span>
                                                </div>
                                            </button>

                                            <div className="cart-actions-row">
                                                <button
                                                    type="button"
                                                    className={`cart-note-toggle-btn ${notes ? "is-active" : ""}`}
                                                    onClick={() =>
                                                        setShowNotesInput(
                                                            !showNotesInput,
                                                        )
                                                    }
                                                    title="Añadir observaciones"
                                                >
                                                    {notes
                                                        ? "📝 Con notas"
                                                        : "+ Notas"}
                                                </button>

                                                <button
                                                    type="button"
                                                    className="cart-submit-btn"
                                                    disabled={busy}
                                                    onClick={order}
                                                >
                                                    {busy
                                                        ? "Enviando…"
                                                        : "Enviar a Cocina ↗"}
                                                </button>

                                                <button
                                                    type="button"
                                                    className="cart-close-btn"
                                                    onClick={() =>
                                                        setDismissedCartBar(
                                                            true,
                                                        )
                                                    }
                                                    title="Cerrar / Ocultar barra flotante"
                                                    aria-label="Cerrar barra de pedido"
                                                >
                                                    <LucideX
                                                        size={15}
                                                        strokeWidth={2.4}
                                                    />
                                                </button>
                                            </div>
                                        </div>

                                        {showNotesInput && (
                                            <div className="cart-notes-input-box">
                                                <input
                                                    maxLength={500}
                                                    value={notes}
                                                    disabled={busy}
                                                    onChange={(e) =>
                                                        setNotes(e.target.value)
                                                    }
                                                    placeholder="Ej: poco picante, sin culantro, alérgica a mariscos..."
                                                />
                                            </div>
                                        )}
                                    </div>
                                )}

                            {/* GLASSY NAVIGATION TABS V5 — EXACT VISUAL REPLICA */}
                            <GlassyNavigationBar
                                activeTab={activeTab}
                                onChangeTab={(tabId) => {
                                    setActiveTab(tabId as TableTab);
                                    window.scrollTo({
                                        top: 0,
                                        behavior: "smooth",
                                    });
                                }}
                                tabs={[
                                    {
                                        id: "menu",
                                        label: "Carta",
                                        icon: HomeVectorIcon,
                                    },
                                    {
                                        id: "orders",
                                        label: "Pedidos",
                                        icon: SearchVectorIcon,
                                        badge: activeOrdersCount,
                                    },
                                    {
                                        id: "cart",
                                        label:
                                            count > 0
                                                ? `Pedir (${count})`
                                                : "Pedir",
                                        icon: CreateVectorIcon,
                                        badge: count > 0 ? count : undefined,
                                    },
                                    {
                                        id: "bill",
                                        label: "Cuenta",
                                        icon: InboxVectorIcon,
                                        hasDot: (state?.balance ?? 0) > 0,
                                    },
                                    {
                                        id: "waiter",
                                        label: "Mesero",
                                        icon: SavedVectorIcon,
                                        hasDot: !!pendingRequest,
                                    },
                                ]}
                            />
                        </>
                    )}
                </>
            )}

            {/* 3D / PHOTO DISH MODAL */}
            {detail && (
                <dialog
                    open
                    className="dining-detail-backdrop"
                    aria-modal="true"
                    aria-label={detail.name}
                    onCancel={() => setDetail(null)}
                >
                    <section className="dining-dish-dialog">
                        <button
                            type="button"
                            className="dining-detail-close"
                            onClick={() => setDetail(null)}
                            aria-label="Cerrar modal"
                        >
                            <X size={18} />
                        </button>

                        <div
                            className="dining-dish-perspective"
                            onPointerMove={(event) => {
                                if (event.pointerType !== "mouse") return;
                                const rect =
                                    event.currentTarget.getBoundingClientRect();
                                setRotation({
                                    x:
                                        (event.clientY -
                                            rect.top -
                                            rect.height / 2) /
                                        20,
                                    y:
                                        (event.clientX -
                                            rect.left -
                                            rect.width / 2) /
                                        20,
                                });
                            }}
                        >
                            {detail.model_url ? (
                                <DishModel
                                    src={detail.model_url}
                                    poster={detail.image}
                                    name={detail.name}
                                />
                            ) : (
                                <img
                                    src={detail.image}
                                    alt={detail.name}
                                    style={{
                                        transform: `rotateX(${-rotation.x}deg) rotateY(${rotation.y}deg)`,
                                    }}
                                />
                            )}
                        </div>

                        <span className="dining-eyebrow">
                            {detail.model_url
                                ? "MODELO 3D INTERACTIVO"
                                : "FOTOGRAFÍA DEL PLATO"}{" "}
                            · {detail.category}
                        </span>
                        <h2>{detail.name}</h2>
                        {(() => {
                            const detailPres =
                                formatProductPresentation(detail);
                            return (
                                <>
                                    <p>{detailPres.detailDescription}</p>
                                    {(detailPres.includedList.length > 0 ||
                                        detailPres.includedNote) && (
                                        <div className="dining-modal-combo-box">
                                            <strong>
                                                Incluye en este plato
                                            </strong>
                                            {detailPres.includedList.length >
                                            0 ? (
                                                <ul className="dining-modal-combo-list">
                                                    {detailPres.includedList.map(
                                                        (item, idx) => (
                                                            <li key={idx}>
                                                                ✓ {item}
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            ) : (
                                                <span>
                                                    {detailPres.includedNote}
                                                </span>
                                            )}
                                        </div>
                                    )}
                                </>
                            );
                        })()}
                        {detail.allergens && (
                            <div className="dining-modal-allergens">
                                <strong>Alérgenos:</strong> {detail.allergens}
                            </div>
                        )}

                        <div className="dining-modal-footer">
                            <span className="modal-price">
                                {money(detail.price)}
                            </span>
                            <div className="dining-quantity-selector">
                                {cart[detail.id] > 0 && (
                                    <>
                                        <button
                                            type="button"
                                            className="qty-btn"
                                            onClick={() =>
                                                quantity(
                                                    detail.id,
                                                    (cart[detail.id] || 0) - 1,
                                                )
                                            }
                                        >
                                            <Minus size={16} />
                                        </button>
                                        <span className="qty-val">
                                            {cart[detail.id]}
                                        </span>
                                    </>
                                )}
                                <button
                                    type="button"
                                    className="qty-btn qty-btn-add is-active"
                                    disabled={
                                        busy ||
                                        detail.can_order === false ||
                                        state?.visit?.status !== "open" ||
                                        cart[detail.id] >= 20
                                    }
                                    onClick={() =>
                                        quantity(
                                            detail.id,
                                            (cart[detail.id] || 0) + 1,
                                        )
                                    }
                                >
                                    <Plus size={16} />
                                    <span>Agregar al pedido</span>
                                </button>
                            </div>
                        </div>
                    </section>
                </dialog>
            )}
            {/* SHARE MODAL / UNIR AMIGOS */}
            {showShareModal && state?.visit?.join_code && (
                <dialog
                    open
                    className="dining-share-backdrop"
                    aria-modal="true"
                    aria-labelledby="dining-share-title"
                    onCancel={() => setShowShareModal(false)}
                >
                    <div className="dining-share-dialog">
                        <div className="dining-share-dialog-header">
                            <div className="share-header-left">
                                <div className="share-header-icon-box">
                                    <UsersRound size={20} />
                                </div>
                                <div>
                                    <h3 id="dining-share-title">
                                        Unir amigos a la{" "}
                                        {tablePreview.table.label}
                                    </h3>
                                    <p>
                                        Pidan juntos en tiempo real y dividan la
                                        comanda
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                className="dining-share-dialog-close"
                                onClick={() => setShowShareModal(false)}
                                aria-label="Cerrar ventana de amigos"
                            >
                                <X size={16} />
                            </button>
                        </div>

                        <div className="dining-share-dialog-body">
                            {/* CODE DISPLAY BOX */}
                            <div className="dining-share-code-box">
                                <span className="code-box-label">
                                    CÓDIGO DE ESTA MESA
                                </span>
                                <div className="code-box-display">
                                    <span className="code-number">
                                        #{state.visit.join_code}
                                    </span>
                                    <button
                                        type="button"
                                        className="copy-code-action-btn"
                                        onClick={() => {
                                            if (state.visit.join_code) {
                                                navigator.clipboard.writeText(
                                                    state.visit.join_code,
                                                );
                                                setCopiedCode(true);
                                                setTimeout(
                                                    () => setCopiedCode(false),
                                                    2200,
                                                );
                                            }
                                        }}
                                    >
                                        {copiedCode ? (
                                            <Check size={15} />
                                        ) : (
                                            <Receipt size={15} />
                                        )}
                                        <span>
                                            {copiedCode
                                                ? "¡Copiado!"
                                                : "Copiar Código"}
                                        </span>
                                    </button>
                                </div>
                                <span className="code-box-hint">
                                    Tus acompañantes pueden ingresar este código
                                    al abrir la experiencia de mesa.
                                </span>
                            </div>

                            {/* SHARE ACTION BUTTONS */}
                            <div className="dining-share-actions-grid">
                                <button
                                    type="button"
                                    className="share-whatsapp-btn"
                                    onClick={() => {
                                        const inviteUrl = `${window.location.origin}${window.location.pathname}?codigo=${state.visit.join_code}`;
                                        const msg = `¡Hola! Únete a nuestra ${tablePreview.table.label} en DeSego Cevichería para pedir platos y bebidas juntos. Abre este enlace directo: ${inviteUrl} (Código de mesa: #${state.visit.join_code})`;
                                        window.open(
                                            `https://wa.me/?text=${encodeURIComponent(msg)}`,
                                            "_blank",
                                        );
                                    }}
                                >
                                    <span className="wa-icon-symbol">📲</span>
                                    <span>Compartir por WhatsApp</span>
                                </button>

                                <button
                                    type="button"
                                    className="share-link-btn"
                                    onClick={() => {
                                        const inviteUrl = `${window.location.origin}${window.location.pathname}?codigo=${state.visit.join_code}`;
                                        navigator.clipboard.writeText(
                                            inviteUrl,
                                        );
                                        setCopiedLink(true);
                                        setTimeout(
                                            () => setCopiedLink(false),
                                            2200,
                                        );
                                    }}
                                >
                                    {copiedLink ? (
                                        <Check size={16} />
                                    ) : (
                                        <ArrowUpRight size={16} />
                                    )}
                                    <span>
                                        {copiedLink
                                            ? "¡Enlace copiado!"
                                            : "Copiar enlace directo"}
                                    </span>
                                </button>
                            </div>

                            {/* ACTIVE MEMBERS LIST */}
                            {state.members && state.members.length > 0 && (
                                <div className="dining-share-members-section">
                                    <div className="share-members-heading">
                                        <h4>Personas en esta mesa</h4>
                                        <span className="members-count-pill">
                                            {state.members.length}
                                        </span>
                                    </div>
                                    <div className="share-members-list">
                                        {state.members.map((m, idx) => (
                                            <div
                                                key={m.id || idx}
                                                className="share-member-chip"
                                            >
                                                <div className="member-chip-avatar">
                                                    {m.name
                                                        .charAt(0)
                                                        .toUpperCase()}
                                                </div>
                                                <div className="member-chip-meta">
                                                    <span className="member-chip-name">
                                                        {m.name}
                                                    </span>
                                                    <span className="member-chip-role">
                                                        {idx === 0
                                                            ? "Abrió la mesa"
                                                            : "Acompañante"}
                                                    </span>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                </dialog>
            )}
        </main>
    );
}
