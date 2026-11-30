import React, {
    lazy,
    Suspense,
    useEffect,
    useMemo,
    useRef,
    useState,
} from "react";
import { Link, router, useForm, usePage } from "@inertiajs/react";
import {
    ArrowUpRight,
    ArrowRight,
    ArrowLeft,
    ShoppingBag,
    Plus,
    Minus,
    X,
    Heart,
    Fish,
    Waves,
    Leaf,
    Truck,
    Check,
    Pause,
    Play,
    MapPin,
    BrandWhatsapp,
    UtensilsCrossed,
    TicketPercent,
    ShieldCheck,
    Trash2,
} from "./Icons";
import {
    navigateToStoreSection,
    STORE_SECTION_PATHS,
} from "../../lib/storeNavigation";
import { money } from "../../lib/money";
import officialDeliveryZones from "../../data/deliveryZones.json";
import { ErrorList } from "./ErrorList";
import type { CartState, CartProduct } from "../../hooks/useCart";

export type StoreProduct = CartProduct & {
    name: string;
    category?: string;
    description?: string | null;
    image?: string | null;
    image_url?: string | null;
    can_order?: boolean;
    allergens?: string[] | string | null;
    included_items?: string[];
    code?: string;
    is_featured?: boolean;
    is_popular?: boolean;
    is_new?: boolean;
    review?: { count?: number; average?: number | string | null };
    option_groups?: Array<{
        id?: number;
        name: string;
        is_required?: boolean;
        max_selections?: number;
        options?: Array<{
            id: number | string;
            name: string;
            price_delta: number | string;
        }>;
    }>;
    gallery?: Array<string | { image_url?: string }>;
};

type DeliveryZone = {
    id?: string | number;
    name?: string;
    color?: string;
    delivery_fee?: number | string;
    minimum_order?: number | string;
    min_order_amount?: number | string;
    fee_confirmed?: boolean;
    type?: string;
    shape?: {
        center?: { lat: string | number; lng: string | number };
        radius?: string | number;
        path?: Array<
            | { lat?: string | number; lng?: string | number }
            | [string | number, string | number]
        >;
    } | null;
};

type CustomerAddress = {
    id: number | string;
    is_default?: boolean;
    address_line?: string;
    district?: string;
    phone?: string;
    reference?: string;
    latitude?: number | string | null;
    longitude?: number | string | null;
    label?: string;
};

type CustomerProfile = {
    name?: string;
    email?: string;
    phone?: string;
    preferred_payment?: string;
    saved_payment_methods?: Array<{
        id: number;
        code: string;
        is_default?: boolean;
        change_amount?: number | string;
    }>;
};

type CheckoutQuote = {
    total: number;
    discount: number;
    promotion?: { name?: string };
    [key: string]: unknown;
};
type CheckoutPageProps = {
    flash?: {
        result?: {
            type?: string;
            quote?: CheckoutQuote;
            order_number?: string;
        };
    };
};
type CheckoutFormData = {
    customer_name: string;
    email: string;
    document_type: string;
    phone: string;
    saved_address_id: string | number;
    address_line: string;
    district: string;
    province: string;
    department: string;
    reference: string;
    latitude: string | number;
    longitude: string | number;
    notes: string;
    table_label: string;
    delivery_zone_id: string | number;
    consent: boolean;
    payment_preference: string;
    change_amount: string;
    coupon_code: string;
    checkout_key: string;
    order_type: string;
    items: Array<{
        product_id: number;
        quantity: number;
        notes: string;
        selected_options: number[];
    }>;
};

type CheckoutProps = {
    open: boolean;
    close: () => void;
    cart: CartState;
    mode: string;
    setMode: (mode: string) => void;
    fee: number;
    accountUser?: { name?: string; email?: string } | null;
    lastOrder?: { order_number?: string; status?: string } | null;
    deliveryZones?: DeliveryZone[];
    social?: {
        whatsapp_phone?: string;
        address?: string;
        name?: string;
        latitude?: number;
        longitude?: number;
        schedule?: string;
    };
    branch?: {
        name?: string;
        address?: string;
        district?: string;
        phone?: string;
    } | null;
    customerProfile?: CustomerProfile | null;
    customerAddresses?: CustomerAddress[];
    paymentMethods?: string[];
    services?: {
        delivery_enabled?: boolean;
        pickup_enabled?: boolean;
        dine_in_enabled?: boolean;
    };
};

export { money };

const InteractiveMap = lazy(() => import("./InteractiveMap"));

const DISH_FALLBACKS = [
    {
        test: /conchas|ceviche\s+mixto|ceviche\s+desego/i,
        src: "/assets/images/dish_ceviche_mixto.jpg",
    },
    { test: /ceviche/i, src: "/assets/images/dish_ceviche_clasico.jpg" },
    { test: /leche/i, src: "/assets/images/dish_leche_tigre.jpg" },
    { test: /causa/i, src: "/assets/images/dish_causa_marina.jpg" },
    {
        test: /parihuela|sudado|chilcano/i,
        src: "/assets/images/dish_chupe_langostinos.jpg",
    },
    {
        test: /jalea|chicharr[oó]n|ronda/i,
        src: "/assets/images/dish_jalea_mixta.jpg",
    },
    {
        test: /chaufa|tallar[ií]n|spaghetti/i,
        src: "/assets/images/food_arroz.jpg",
    },
    { test: /arroz/i, src: "/assets/images/dish_arroz_mariscos.jpg" },
    { test: /tr[ií]o|d[uú]o/i, src: "/assets/images/dish_ceviche_mixto.jpg" },
    { test: /pescado/i, src: "/assets/images/food_pescado.jpg" },
    { test: /chicha|bebida/i, src: "/assets/images/drink_chicha_morada.jpg" },
];

export function foodImage(product?: Partial<StoreProduct> | null): string {
    if (!product) {
        return "/assets/images/dish_ceviche_clasico.jpg";
    }
    if (product.image_url) {
        return product.image_url;
    }
    if (product.image) {
        return product.image;
    }
    const haystack = `${product.name || ""} ${product.category || ""}`;
    const matched = DISH_FALLBACKS.find((rule) => rule.test.test(haystack));
    return matched ? matched.src : "/assets/images/dish_ceviche_clasico.jpg";
}

export function Brand({ light = false }) {
    return (
        <Link
            href="/"
            className={`dg-brand ${light ? "dg-brand-light" : ""}`}
            aria-label="DESEGO, inicio"
        >
            <Fish strokeWidth={1.2} size={39} />
            <span>
                DESEGO
                <small>CEVICHERÍA & COCINA MARINA</small>
            </span>
        </Link>
    );
}

export { ErrorList } from "./ErrorList";

export function useAtmosphere() {
    useEffect(() => {
        const reduced = window.matchMedia("(prefers-reduced-motion: reduce)");
        let frame = 0;
        const move = () => {
            if (frame || reduced.matches) {
                return;
            }
            frame = requestAnimationFrame(() => {
                document
                    .querySelectorAll<HTMLElement>("[data-parallax]")
                    .forEach((element) => {
                        const parent = element.parentElement;
                        if (!parent) {
                            return;
                        }
                        const rect = parent.getBoundingClientRect();
                        if (rect.bottom > 0 && rect.top < window.innerHeight) {
                            element.style.setProperty(
                                "--drift",
                                `${Math.max(-130, Math.min(130, -rect.top * Number(element.dataset.parallax)))}px`,
                            );
                        }
                    });
                frame = 0;
            });
        };
        const observer = new IntersectionObserver(
            (entries) =>
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add("dg-visible");
                        observer.unobserve(entry.target);
                    }
                }),
            { threshold: 0.08 },
        );
        document
            .querySelectorAll<HTMLElement>("[data-reveal]")
            .forEach((el) => observer.observe(el));
        window.addEventListener("scroll", move, { passive: true });
        move();
        return () => {
            observer.disconnect();
            window.removeEventListener("scroll", move);
            cancelAnimationFrame(frame);
        };
    }, []);
}

export function Hero({ products }: { products: StoreProduct[] }) {
    const [active, setActive] = useState(0),
        [paused, setPaused] = useState(
            () => window.matchMedia("(prefers-reduced-motion: reduce)").matches,
        ),
        [hovered, setHovered] = useState(false);
    const touchStartX = useRef<number | null>(null);
    const slides = [
        {
            image: "ceviche",
            label: "El sabor que nos encuentra",
            title: (
                <>
                    El mar, servido
                    <br />
                    con <em>alma.</em>
                </>
            ),
            description:
                "Fresco, intenso, nuestro. Descubre una cocina que celebra el sabor de la costa peruana.",
            dish: products.find((p) => /ceviche/i.test(p.name)),
        },
        {
            image: "arroz",
            label: "Un encuentro con nuestra costa",
            title: (
                <>
                    La buena mesa
                    <br />
                    se <em>comparte.</em>
                </>
            ),
            description:
                "Texturas, aromas y ese toque de casa. Hay sabores que merecen disfrutarse sin prisa.",
            dish: products.find((p) => /arroz/i.test(p.name)),
        },
        {
            image: "pescado",
            label: "Del primer bocado al último",
            title: (
                <>
                    Simplemente
                    <br />
                    <em>irresistible.</em>
                </>
            ),
            description:
                "El mar inspira. Nuestra cocina lo transforma en ese plato al que siempre quieres volver.",
            dish: products.find((p) => /frito/i.test(p.name)),
        },
    ];
    useEffect(() => {
        if (paused || hovered) {
            return undefined;
        }

        const timer = window.setInterval(() => {
            setActive((current) => (current + 1) % slides.length);
        }, 7000);

        return () => window.clearInterval(timer);
    }, [hovered, paused, slides.length]);

    function showPreviousSlide() {
        setActive((current) => (current + slides.length - 1) % slides.length);
    }

    function showNextSlide() {
        setActive((current) => (current + 1) % slides.length);
    }
    return (
        <section
            className="dg-hero"
            aria-roledescription="carrusel"
            aria-label="Sabores de DESEGO"
        >
            <div
                className="carousel slide carousel-fade dg-hero-carousel"
                onMouseEnter={() => setHovered(true)}
                onMouseLeave={() => setHovered(false)}
                onTouchStart={(event) => {
                    touchStartX.current = event.touches[0]?.clientX ?? null;
                }}
                onTouchEnd={(event) => {
                    const startX = touchStartX.current;
                    const endX = event.changedTouches[0]?.clientX;
                    if (
                        startX !== null &&
                        endX !== undefined &&
                        Math.abs(endX - startX) > 48
                    ) {
                        if (endX < startX) {
                            showNextSlide();
                        } else {
                            showPreviousSlide();
                        }
                    }
                    touchStartX.current = null;
                }}
            >
                <div className="carousel-inner">
                    {slides.map((slide, index) => (
                        <div
                            key={slide.image}
                            className={`carousel-item ${index === active ? "active" : ""}`}
                            aria-hidden={active !== index}
                        >
                            <img
                                className="dg-hero-image"
                                data-parallax="0.16"
                                src={`/images/menu/food_${slide.image}.jpg`}
                                alt={
                                    slide.dish?.name || "Cocina marina peruana"
                                }
                                loading={index === 0 ? "eager" : "lazy"}
                                fetchPriority={index === 0 ? "high" : "auto"}
                            />
                            <div className="dg-hero-shade" />
                            <div className="dg-container dg-hero-copy">
                                <span className="dg-eyebrow dg-eyebrow-light">
                                    <span /> {slide.label}
                                </span>
                                <h1>{slide.title}</h1>
                                <p>{slide.description}</p>
                                <a
                                    href={STORE_SECTION_PATHS.carta}
                                    onClick={(event) =>
                                        navigateToStoreSection("carta", event)
                                    }
                                    className="dg-button dg-button-ochre"
                                >
                                    Explorar la carta <ArrowUpRight size={19} />
                                </a>
                            </div>
                        </div>
                    ))}
                </div>
            </div>
            <div className="dg-hero-stamp">
                <Waves size={33} strokeWidth={1} />
                <span>ESENCIA PERUANA</span>
                <small>Hecho al momento</small>
            </div>
            <div className="dg-container dg-hero-bottom">
                <span className="dg-hero-caption">
                    <span className="dg-hairline" />{" "}
                    {slides[active].dish?.name || "Nuestra cocina marina"}
                </span>
                <div className="dg-slider-controls">
                    <button aria-label="Anterior" onClick={showPreviousSlide}>
                        <ArrowLeft size={18} />
                    </button>
                    <span>
                        0{active + 1} <i>/ 03</i>
                    </span>
                    <button aria-label="Siguiente" onClick={showNextSlide}>
                        <ArrowRight size={18} />
                    </button>
                    <button
                        aria-label={
                            paused ? "Reproducir carrusel" : "Pausar carrusel"
                        }
                        onClick={() => {
                            setPaused(!paused);
                        }}
                    >
                        {paused ? <Play size={14} /> : <Pause size={14} />}
                    </button>
                </div>
                <a
                    href={STORE_SECTION_PATHS.carta}
                    onClick={(event) => navigateToStoreSection("carta", event)}
                    className="dg-scroll-hint"
                >
                    DESLIZA PARA DESCUBRIR <ArrowRight size={15} />
                </a>
            </div>
        </section>
    );
}

export function Product({
    product,
    favorite,
    onFavorite,
    onAdd,
    onOpen,
}: {
    product: StoreProduct;
    favorite: boolean;
    onFavorite: (id: number) => void;
    onAdd: (id: number) => void;
    onOpen: (product: StoreProduct) => void;
}) {
    return (
        <article className="dg-product" data-reveal>
            <button
                className="dg-product-photo"
                onClick={() => onOpen(product)}
                aria-label={`Ver ${product.name}`}
            >
                <img
                    src={foodImage(product)}
                    alt={product.name}
                    loading="lazy"
                />
                <span className="dg-product-category">{product.category}</span>
            </button>
            <button
                className={`dg-heart ${favorite ? "is-favorite" : ""}`}
                onClick={() => onFavorite(product.id)}
                aria-label={
                    favorite
                        ? `Quitar ${product.name} de favoritos`
                        : `Guardar ${product.name}`
                }
                aria-pressed={favorite}
            >
                <Heart size={18} fill={favorite ? "currentColor" : "none"} />
            </button>
            <div className="dg-product-description">
                <div className="dg-product-title">
                    <h3>
                        <button onClick={() => onOpen(product)}>
                            {product.name}
                        </button>
                    </h3>
                    <span>{money(product.price)}</span>
                </div>
                <p>
                    {product.description ||
                        "Preparado al momento con el sabor de nuestra cocina."}
                </p>
                <div className="dg-product-bottom">
                    <span>
                        {product.allergens ? (
                            <>
                                <Leaf size={13} /> Ver ingredientes
                            </>
                        ) : (
                            "Sabor de nuestra costa"
                        )}
                    </span>
                    <button
                        onClick={() => onAdd(product.id)}
                        disabled={!product.can_order}
                        aria-label={`Agregar ${product.name}`}
                        className="dg-add"
                    >
                        {product.can_order ? (
                            <Plus size={20} />
                        ) : (
                            <span>No disponible</span>
                        )}
                    </button>
                </div>
            </div>
        </article>
    );
}

export function Checkout({
    open,
    close,
    cart,
    mode,
    setMode,
    fee,
    accountUser,
    lastOrder,
    deliveryZones = [],
    social,
    customerProfile = null,
    customerAddresses = [],
    paymentMethods = ["Efectivo", "Yape/Plin", "Tarjeta al recibir"],
    services = {},
}: CheckoutProps) {
    const dialog = useRef<HTMLDialogElement>(null);
    const { flash } = usePage<CheckoutPageProps>().props;
    const [stage, setStage] = useState<"cart" | "checkout" | "success">("cart");
    const [quote, setQuote] = useState<CheckoutQuote | null>(null);

    const effectiveDeliveryZones = useMemo<DeliveryZone[]>(() => {
        const hasOfficialInProps =
            Array.isArray(deliveryZones) &&
            deliveryZones.some(
                (z) => z.color || (z.name && z.name.startsWith("Zone")),
            );
        const baseList: DeliveryZone[] = hasOfficialInProps
            ? deliveryZones
            : (officialDeliveryZones as DeliveryZone[]);

        return baseList.map((z) => {
            const official = officialDeliveryZones.find(
                (oz) => oz.id === z.id || oz.name === z.name,
            );
            return {
                ...z,
                id: z.id ?? official?.id,
                name: z.name || official?.name,
                color: z.color || official?.color || "#004797",
                delivery_fee: Number(
                    z.delivery_fee ?? official?.delivery_fee ?? 0,
                ),
                minimum_order: Number(
                    z.minimum_order ??
                        z.min_order_amount ??
                        official?.minimum_order ??
                        0,
                ),
                min_order_amount: Number(
                    z.minimum_order ??
                        z.min_order_amount ??
                        official?.minimum_order ??
                        0,
                ),
                fee_confirmed: true,
            };
        });
    }, [deliveryZones]);

    const [selectedZoneId, setSelectedZoneId] = useState(
        String(effectiveDeliveryZones[0]?.id || "1238219"),
    );
    const selectedZone =
        effectiveDeliveryZones.find(
            (z) => Number(z.id) === Number(selectedZoneId),
        ) ||
        effectiveDeliveryZones[0] ||
        null;
    const delivery =
        mode === "Delivery"
            ? selectedZone
                ? Number(selectedZone.delivery_fee)
                : fee
            : 0;
    const deliveryFeeConfirmed = selectedZone
        ? Boolean(selectedZone.fee_confirmed)
        : false;
    const total =
        quote?.total ??
        Math.max(0, cart.subtotal + delivery - (quote?.discount || 0));

    const defaultAddr =
        customerAddresses.find((a) => a.is_default) ||
        customerAddresses[0] ||
        null;
    const savedMethods = customerProfile?.saved_payment_methods || [];
    const defaultSavedMethod =
        savedMethods.find((m) => m.is_default) || savedMethods[0] || null;

    const niubizEnabled = paymentMethods.includes("Niubiz");
    const organizedPaymentCatalog = [
        {
            code: "Pago en efectivo",
            title: mode === "Delivery" ? "Efectivo exacto" : "Efectivo en caja",
            scope: mode === "Delivery" ? "Al recibir" : "Al recoger",
            desc:
                mode === "Delivery"
                    ? "Paga con el monto exacto en soles al recibir en tu puerta."
                    : "Paga con el monto exacto en efectivo al retirar tu pedido.",
            modes: ["Para llevar", "Delivery", "Consumo en local"],
        },
        {
            code: "Efectivo con vuelto",
            title: "Efectivo con vuelto",
            scope: "Llevamos tu cambio",
            desc: "Indica el billete con el que pagarás para enviarte el vuelto listo.",
            modes: ["Delivery"],
            needsChange: true,
        },
        {
            code:
                mode === "Delivery"
                    ? "Tarjeta al repartidor"
                    : "Tarjeta al recoger",
            title: mode === "Delivery" ? "Tarjeta con POS" : "Tarjeta en caja",
            scope:
                mode === "Delivery" ? "Repartidor lleva POS" : "POS en local",
            desc:
                mode === "Delivery"
                    ? "Paga con tarjeta de débito o crédito directamente al repartidor."
                    : "Paga con tarjeta en la caja del restaurante.",
            modes: ["Para llevar", "Delivery", "Consumo en local"],
        },
        {
            code: "Yape/Plin",
            title: "Yape / Plin",
            scope: "Billetera digital",
            desc:
                mode === "Delivery"
                    ? "Transfiere por QR o celular. Confirmación por caja al recibir."
                    : "Escanea el QR oficial de Yape / Plin en caja.",
            modes: ["Para llevar", "Delivery", "Consumo en local"],
        },
        ...(niubizEnabled
            ? [
                  {
                      code: "Niubiz",
                      title: "Tarjeta online (Niubiz)",
                      scope: "Pago seguro 3DS",
                      desc: "Paga de forma inmediata con tarjeta Visa o Mastercard en la pasarela web.",
                      modes: ["Para llevar", "Delivery", "Consumo en local"],
                  },
              ]
            : []),
    ];

    const availablePaymentOptions = organizedPaymentCatalog.filter((opt) =>
        opt.modes.includes(mode || "Delivery"),
    );

    const resolveInitialPaymentPreference = () => {
        const rawPref =
            defaultSavedMethod?.code ||
            customerProfile?.preferred_payment ||
            "Pago en efectivo";
        if (rawPref === "Efectivo") {
            return "Pago en efectivo";
        }
        if (rawPref === "Tarjeta al recibir") {
            return mode === "Para llevar"
                ? "Tarjeta al recoger"
                : "Tarjeta al repartidor";
        }
        const validForMode = availablePaymentOptions.some(
            (o) => o.code === rawPref,
        );
        return validForMode
            ? rawPref
            : availablePaymentOptions[0]?.code || "Pago en efectivo";
    };

    const form = useForm<CheckoutFormData>({
        customer_name: customerProfile?.name || accountUser?.name || "",
        email: customerProfile?.email || accountUser?.email || "",
        document_type: "boleta",
        phone: customerProfile?.phone || defaultAddr?.phone || "",
        saved_address_id: defaultAddr?.id || "",
        address_line: defaultAddr?.address_line || "",
        district: defaultAddr?.district || "Ate",
        province: "Lima",
        department: "Lima",
        reference: defaultAddr?.reference || "",
        latitude: defaultAddr?.latitude ?? "",
        longitude: defaultAddr?.longitude ?? "",
        notes: "",
        table_label: "",
        delivery_zone_id: deliveryZones[0]?.id || 1,
        consent: false,
        payment_preference: resolveInitialPaymentPreference(),
        change_amount: defaultSavedMethod?.change_amount
            ? String(defaultSavedMethod.change_amount)
            : "100",
        coupon_code: "",
        checkout_key: crypto.randomUUID(),
        order_type: mode,
        items: [],
    });

    useEffect(() => {
        const current = form.data.payment_preference;
        const stillValid = availablePaymentOptions.some(
            (o) => o.code === current,
        );
        if (!stillValid) {
            if (current === "Tarjeta al recoger" && mode === "Delivery") {
                form.setData("payment_preference", "Tarjeta al repartidor");
            } else if (
                current === "Tarjeta al repartidor" &&
                mode !== "Delivery"
            ) {
                form.setData("payment_preference", "Tarjeta al recoger");
            } else {
                form.setData(
                    "payment_preference",
                    availablePaymentOptions[0]?.code || "Pago en efectivo",
                );
            }
        }
    }, [mode]);

    useEffect(() => {
        try {
            const pendingCoupon = localStorage.getItem("desego.pending_coupon");
            if (pendingCoupon) {
                form.setData("coupon_code", pendingCoupon.toUpperCase());
                localStorage.removeItem("desego.pending_coupon");
            }
        } catch {}
    }, []);

    const signature = JSON.stringify(
        cart.items.map((item) => ({
            product_id: item.product.id,
            quantity: item.quantity,
            notes: item.notes || "",
            selected_options: (item.selected_options || []).map((o) => o.id),
        })),
    );

    useEffect(() => {
        form.setData((data) => ({
            ...data,
            items: JSON.parse(signature),
            order_type: mode,
            delivery_zone_id: selectedZoneId,
        }));
        setQuote(null);
    }, [signature, mode, selectedZoneId, form.data.coupon_code]);

    useEffect(() => {
        const currentDialog = dialog.current;
        if (!currentDialog) {
            return;
        }
        if (open && !currentDialog.open) {
            currentDialog.showModal();
        } else if (!open && currentDialog.open) {
            currentDialog.close();
        }
    }, [open]);

    useEffect(() => {
        if (flash?.result?.type === "order") {
            setStage("success");
            cart.clear();
            form.setData("checkout_key", crypto.randomUUID());
        }
        if (flash?.result?.type === "quote") {
            if (flash.result.quote) {
                setQuote(flash.result.quote);
            }
        }
    }, [flash?.result]);

    const deliveryDisplay = () => {
        if (mode !== "Delivery") {
            return "Sin recargo";
        }
        if (delivery > 0) {
            return money(delivery);
        }
        return deliveryFeeConfirmed ? "Gratis" : "Por coordinar";
    };

    function buildWhatsAppLink(
        orderNum: string | undefined = undefined,
    ): string {
        const orderCode =
            orderNum ||
            lastOrder?.order_number ||
            flash?.result?.order_number ||
            "";
        const orderTypeText =
            mode === "Delivery"
                ? "🛵 Delivery a domicilio"
                : mode === "Consumo en local"
                  ? "🍽️ Consumo en local / Mesa"
                  : "🛍️ Recojo en restaurante";
        const waNumber =
            (social?.whatsapp_phone || "+51988262351").replace(/\D+/g, "") ||
            "51988262351";
        const msgParts = [
            "🌊 *NUEVO PEDIDO - DESEGO CEVICHERÍA*",
            "━━━━━━━━━━━━━━━━━━━━",
            `📌 *Modalidad:* ${orderTypeText}`,
            `👤 *Cliente:* ${form.data.customer_name || "Cliente"}`,
            form.data.phone ? `📱 *Teléfono:* ${form.data.phone}` : null,
            mode === "Delivery"
                ? `📍 *Entrega:* ${form.data.address_line || "Por coordinar"}${form.data.district ? `, ${form.data.district}` : ""}${form.data.reference ? ` (${form.data.reference})` : ""}`
                : null,
            mode === "Delivery" && form.data.latitude && form.data.longitude
                ? `🗺️ *Ubicación GPS:* https://maps.google.com/?q=${form.data.latitude},${form.data.longitude}`
                : null,
            mode === "Delivery" && selectedZone
                ? `🏘️ *Sector:* ${selectedZone.name}`
                : null,
            mode === "Consumo en local" && form.data.table_label
                ? `🪑 *Mesa:* ${form.data.table_label}`
                : null,
            mode === "Para llevar"
                ? `🏪 *Punto de recojo:* ${social?.address || "UCV 19, Lote 13, Zona A, Huaycán, Ate"}`
                : null,
            `💳 *Forma de pago:* ${
                form.data.payment_preference === "Efectivo con vuelto" &&
                form.data.change_amount
                    ? `Efectivo (Necesito vuelto de S/ ${form.data.change_amount})`
                    : organizedPaymentCatalog.find(
                          (o) => o.code === form.data.payment_preference,
                      )?.title || form.data.payment_preference
            }`,
            orderCode ? `🔖 *Código de orden:* ${orderCode}` : null,
            "",
            "🛒 *Platos seleccionados:*",
            ...cart.items.map((item) => {
                const opts = item.selected_options?.length
                    ? ` [${item.selected_options.map((o) => o.name).join(", ")}]`
                    : "";
                const note = item.notes ? ` (Nota: ${item.notes})` : "";
                return `• ${item.quantity}x ${item.product.name}${opts}${note} (${money(item.lineTotal ?? Number(item.product.price) * item.quantity)})`;
            }),
            "",
            "━━━━━━━━━━━━━━━━━━━━",
            `💵 *Subtotal:* ${money(cart.subtotal)}`,
            mode === "Delivery" ? `🛵 *Envío:* ${deliveryDisplay()}` : null,
            (quote?.discount ?? 0) > 0
                ? `🎟️ *Descuento:* -${money(quote?.discount ?? 0)}`
                : null,
            `💰 *TOTAL GENERAL:* ${money(total)}`,
            form.data.notes ? `📝 *Indicaciones:* ${form.data.notes}` : null,
            "",
            `_DeSego Cevichería · ${social?.address || "UCV 19, Lote 13, Zona A, Huaycán, Ate"}_`,
        ].filter(Boolean);
        return `https://wa.me/${waNumber}?text=${encodeURIComponent(msgParts.join("\n"))}`;
    }

    return (
        <dialog
            ref={dialog}
            className="dg-cart"
            onCancel={close}
            onClose={close}
        >
            <div className="dg-cart-inside">
                <header className="dg-cart-header">
                    <div>
                        <div className="dg-eyebrow-pill">
                            <span className="dg-eyebrow-dot" />
                            <span className="dg-eyebrow">
                                DESEGO CEVICHERÍA
                            </span>
                            {cart.count > 0 && stage !== "success" && (
                                <span className="dg-eyebrow-badge">
                                    {cart.count}{" "}
                                    {cart.count === 1 ? "plato" : "platos"}
                                </span>
                            )}
                        </div>
                        <h2>
                            {stage === "success"
                                ? "¡Buen provecho!"
                                : stage === "checkout"
                                  ? "Completa tu pedido"
                                  : "Tu selección marina"}
                        </h2>
                    </div>
                    <button
                        type="button"
                        className="dg-cart-close"
                        onClick={close}
                        aria-label="Cerrar carrito"
                    >
                        <X size={18} />
                    </button>
                </header>

                {stage === "success" ? (
                    <div className="dg-order-success">
                        <div className="dg-success-icon-wrap">
                            <Check size={38} />
                        </div>
                        <h3>¡Pedido recibido en cocina!</h3>
                        <p className="dg-success-lead">
                            Hemos registrado tu orden y nuestro equipo comenzará
                            a prepararla al momento.
                        </p>
                        <div className="dg-order-code-badge">
                            <span>Código de seguimiento</span>
                            <strong>
                                {lastOrder?.order_number ||
                                    flash?.result?.order_number ||
                                    "REGISTRADO"}
                            </strong>
                        </div>
                        <div className="dg-success-status-pill">
                            <span className="dg-status-dot" />
                            <span>
                                Estado actual:{" "}
                                {lastOrder?.status || "Pendiente"}
                            </span>
                        </div>

                        <div className="dg-success-actions">
                            {accountUser ? (
                                <Link href="/cuenta" className="dg-cta-button">
                                    <span>Seguir estado en Mi Cuenta</span>
                                    <span className="dg-cta-arrow">
                                        <ArrowRight size={16} />
                                    </span>
                                </Link>
                            ) : (
                                <button
                                    type="button"
                                    className="dg-cta-button"
                                    onClick={() =>
                                        router.visit(window.location.href, {
                                            only: ["lastOrder"],
                                            preserveScroll: true,
                                        })
                                    }
                                >
                                    <span>Actualizar estado</span>
                                    <span className="dg-cta-arrow">
                                        <ArrowRight size={16} />
                                    </span>
                                </button>
                            )}
                            <a
                                href={buildWhatsAppLink(
                                    lastOrder?.order_number ||
                                        flash?.result?.order_number,
                                )}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="dg-wa-button"
                            >
                                <BrandWhatsapp size={18} />
                                <span>Enviar constancia por WhatsApp</span>
                            </a>
                            <button
                                type="button"
                                className="dg-text-button"
                                onClick={() => {
                                    setStage("cart");
                                    close();
                                }}
                            >
                                Seguir explorando la carta
                            </button>
                        </div>
                    </div>
                ) : (
                    <>
                        {stage === "cart" ? (
                            <>
                                <div className="dg-cart-lines">
                                    {cart.items.length ? (
                                        cart.items.map((item) => {
                                            const {
                                                key,
                                                product,
                                                quantity,
                                                notes,
                                                selected_options,
                                                unitPrice,
                                                lineTotal,
                                            } = item;
                                            const itemKey = key || product.id;
                                            return (
                                                <div
                                                    className="dg-cart-line"
                                                    key={itemKey}
                                                >
                                                    <div className="dg-cart-img-wrap">
                                                        <img
                                                            src={foodImage(
                                                                product,
                                                            )}
                                                            alt={product.name}
                                                            loading="lazy"
                                                        />
                                                        <span className="dg-item-qty-tag">
                                                            ×{quantity}
                                                        </span>
                                                    </div>
                                                    <div className="dg-cart-info">
                                                        <div className="dg-cart-title-row">
                                                            <div>
                                                                <h3>
                                                                    {
                                                                        product.name
                                                                    }
                                                                </h3>
                                                                <span className="dg-unit-price">
                                                                    {money(
                                                                        unitPrice ??
                                                                            product.price,
                                                                    )}{" "}
                                                                    c/u
                                                                </span>
                                                            </div>
                                                            <button
                                                                type="button"
                                                                className="dg-remove-item"
                                                                aria-label={`Eliminar ${product.name}`}
                                                                onClick={() =>
                                                                    cart.setQuantity(
                                                                        itemKey,
                                                                        0,
                                                                    )
                                                                }
                                                            >
                                                                <Trash2
                                                                    size={15}
                                                                />
                                                            </button>
                                                        </div>

                                                        {selected_options?.length >
                                                            0 && (
                                                            <div className="dg-cart-opts-summary">
                                                                +{" "}
                                                                {selected_options
                                                                    .map(
                                                                        (o) =>
                                                                            `${o.name}${o.price_delta > 0 ? ` (${money(o.price_delta)})` : ""}`,
                                                                    )
                                                                    .join(
                                                                        " · ",
                                                                    )}
                                                            </div>
                                                        )}

                                                        <div className="dg-cart-actions-row">
                                                            <div className="dg-quantity">
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        cart.setQuantity(
                                                                            itemKey,
                                                                            quantity -
                                                                                1,
                                                                        )
                                                                    }
                                                                    aria-label={`Quitar una unidad de ${product.name}`}
                                                                >
                                                                    <Minus
                                                                        size={
                                                                            13
                                                                        }
                                                                    />
                                                                </button>
                                                                <span>
                                                                    {quantity}
                                                                </span>
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        cart.setQuantity(
                                                                            itemKey,
                                                                            quantity +
                                                                                1,
                                                                        )
                                                                    }
                                                                    aria-label={`Sumar una unidad de ${product.name}`}
                                                                    disabled={
                                                                        quantity >=
                                                                        20
                                                                    }
                                                                >
                                                                    <Plus
                                                                        size={
                                                                            13
                                                                        }
                                                                    />
                                                                </button>
                                                            </div>
                                                            <strong className="dg-line-total">
                                                                {money(
                                                                    lineTotal ??
                                                                        Number(
                                                                            product.price,
                                                                        ) *
                                                                            quantity,
                                                                )}
                                                            </strong>
                                                        </div>

                                                        {cart.updateNotes && (
                                                            <input
                                                                type="text"
                                                                maxLength={160}
                                                                className="dg-cart-note-input focus:outline-none focus:ring-0"
                                                                placeholder="Nota p/ cocina (ej. poco ají, sin cebolla)"
                                                                value={
                                                                    notes || ""
                                                                }
                                                                onChange={(e) =>
                                                                    cart.updateNotes(
                                                                        itemKey,
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                            />
                                                        )}
                                                    </div>
                                                </div>
                                            );
                                        })
                                    ) : (
                                        <div className="dg-empty">
                                            <div className="dg-empty-icon">
                                                <ShoppingBag
                                                    size={34}
                                                    strokeWidth={1.6}
                                                />
                                            </div>
                                            <h3>Tu pedido aún está vacío</h3>
                                            <p>
                                                Explora nuestra carta marina y
                                                agrega ceviches, arroces, jaleas
                                                o rondas preparadas al momento.
                                            </p>
                                            <button
                                                type="button"
                                                className="dg-cta-button"
                                                style={{
                                                    maxWidth: "250px",
                                                    marginTop: "6px",
                                                }}
                                                onClick={close}
                                            >
                                                <span>Descubrir la carta</span>
                                                <span className="dg-cta-arrow">
                                                    <ArrowUpRight size={16} />
                                                </span>
                                            </button>
                                        </div>
                                    )}
                                </div>

                                {cart.count > 0 && (
                                    <>
                                        <div
                                            className="dg-mode-segmented"
                                            role="group"
                                            aria-label="Modalidad del pedido"
                                        >
                                            {services.delivery_enabled !==
                                                false && (
                                                <button
                                                    type="button"
                                                    className={`dg-mode-btn ${mode === "Delivery" ? "is-active" : ""}`}
                                                    onClick={() =>
                                                        setMode("Delivery")
                                                    }
                                                >
                                                    <span className="dg-mode-icon-wrap">
                                                        <Truck size={15} />
                                                    </span>
                                                    <span className="dg-mode-text">
                                                        <strong>
                                                            Delivery
                                                        </strong>
                                                        <small>
                                                            A domicilio
                                                        </small>
                                                    </span>
                                                </button>
                                            )}
                                            {services.pickup_enabled !==
                                                false && (
                                                <button
                                                    type="button"
                                                    className={`dg-mode-btn ${mode === "Para llevar" ? "is-active" : ""}`}
                                                    onClick={() =>
                                                        setMode("Para llevar")
                                                    }
                                                >
                                                    <span className="dg-mode-icon-wrap">
                                                        <ShoppingBag
                                                            size={15}
                                                        />
                                                    </span>
                                                    <span className="dg-mode-text">
                                                        <strong>Recoger</strong>
                                                        <small>En local</small>
                                                    </span>
                                                </button>
                                            )}
                                            {services.dine_in_enabled !==
                                                false && (
                                                <button
                                                    type="button"
                                                    className={`dg-mode-btn ${mode === "Consumo en local" ? "is-active" : ""}`}
                                                    onClick={() =>
                                                        setMode(
                                                            "Consumo en local",
                                                        )
                                                    }
                                                >
                                                    <span className="dg-mode-icon-wrap">
                                                        <UtensilsCrossed
                                                            size={15}
                                                        />
                                                    </span>
                                                    <span className="dg-mode-text">
                                                        <strong>
                                                            En salón
                                                        </strong>
                                                        <small>Para mesa</small>
                                                    </span>
                                                </button>
                                            )}
                                        </div>

                                        <div className="dg-coupon-section">
                                            <div className="dg-coupon-box">
                                                <div className="dg-coupon-input-wrap">
                                                    <TicketPercent
                                                        size={16}
                                                        className="dg-coupon-icon"
                                                    />
                                                    <input
                                                        aria-label="Código de cupón"
                                                        placeholder="Cupón o código Club DeSego"
                                                        value={
                                                            form.data
                                                                .coupon_code
                                                        }
                                                        onChange={(e) =>
                                                            form.setData(
                                                                "coupon_code",
                                                                e.target.value.toUpperCase(),
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <button
                                                    type="button"
                                                    className="dg-coupon-submit"
                                                    disabled={
                                                        form.processing ||
                                                        !form.data.coupon_code.trim()
                                                    }
                                                    onClick={() =>
                                                        form.post(
                                                            "/carrito/cotizar",
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    Aplicar
                                                </button>
                                            </div>
                                            {quote?.promotion?.name && (
                                                <div className="dg-coupon-applied">
                                                    <span className="dg-coupon-applied-pill">
                                                        <Check size={13} />
                                                        {
                                                            quote.promotion.name
                                                        }{" "}
                                                        (-
                                                        {money(
                                                            quote?.discount ??
                                                                0,
                                                        )}
                                                        )
                                                    </span>
                                                    <button
                                                        type="button"
                                                        className="dg-coupon-remove"
                                                        onClick={() => {
                                                            form.setData(
                                                                "coupon_code",
                                                                "",
                                                            );
                                                            setQuote(null);
                                                        }}
                                                        aria-label="Quitar cupón"
                                                    >
                                                        <X size={13} />
                                                    </button>
                                                </div>
                                            )}
                                            <ErrorList errors={form.errors} />
                                        </div>
                                    </>
                                )}
                            </>
                        ) : (
                            <form
                                id="dg-checkout-form"
                                className="dg-form"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    const minRequired = Number(
                                        selectedZone?.minimum_order ||
                                            selectedZone?.min_order_amount ||
                                            0,
                                    );
                                    if (
                                        mode === "Delivery" &&
                                        minRequired > 0 &&
                                        cart.subtotal < minRequired
                                    ) {
                                        alert(
                                            `La zona ${selectedZone?.name || "seleccionada"} requiere un pedido mínimo de ${money(minRequired)}. Tu subtotal actual es ${money(cart.subtotal)}.`,
                                        );
                                        return;
                                    }
                                    form.post("/pedido", {
                                        preserveScroll: true,
                                    });
                                }}
                            >
                                <button
                                    type="button"
                                    className="dg-back-button"
                                    onClick={() => setStage("cart")}
                                >
                                    <ArrowLeft size={15} /> Volver a mi
                                    selección
                                </button>
                                <ErrorList errors={form.errors} />

                                <div className="dg-form-section">
                                    <span className="dg-section-legend">
                                        01 · Datos de contacto
                                    </span>
                                    <div className="dg-field-group">
                                        <label>
                                            <span>Nombre completo *</span>
                                            <input
                                                autoComplete="name"
                                                required
                                                placeholder="Ej. Carlos Mendoza"
                                                value={form.data.customer_name}
                                                onChange={(e) =>
                                                    form.setData(
                                                        "customer_name",
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                    </div>
                                    <div className="dg-form-grid">
                                        <label>
                                            <span>
                                                Celular / WhatsApp{" "}
                                                {mode !== "Consumo en local"
                                                    ? "*"
                                                    : ""}
                                            </span>
                                            <input
                                                type="tel"
                                                autoComplete="tel"
                                                required={
                                                    mode !== "Consumo en local"
                                                }
                                                placeholder="999 000 000"
                                                value={form.data.phone}
                                                onChange={(e) =>
                                                    form.setData(
                                                        "phone",
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                        <label>
                                            <span>Correo electrónico</span>
                                            <input
                                                type="email"
                                                autoComplete="email"
                                                placeholder="hola@ejemplo.com"
                                                value={form.data.email}
                                                onChange={(e) =>
                                                    form.setData(
                                                        "email",
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                    </div>
                                    <div className="dg-field-group">
                                        <label>
                                            <span>Comprobante solicitado</span>
                                            <select
                                                value={form.data.document_type}
                                                onChange={(e) =>
                                                    form.setData(
                                                        "document_type",
                                                        e.target.value,
                                                    )
                                                }
                                            >
                                                <option value="boleta">
                                                    Boleta
                                                </option>
                                                <option value="factura">
                                                    Factura
                                                </option>
                                            </select>
                                        </label>
                                    </div>
                                </div>

                                <div className="dg-form-section">
                                    <span className="dg-section-legend">
                                        02 ·{" "}
                                        {mode === "Delivery"
                                            ? "Dirección y cobertura de entrega"
                                            : mode === "Consumo en local"
                                              ? "Atención en salón"
                                              : "Recojo en el restaurante"}
                                    </span>

                                    {mode === "Delivery" && (
                                        <>
                                            {customerAddresses.length > 0 && (
                                                <div className="dg-field-group">
                                                    <label>
                                                        <span>
                                                            Mis direcciones
                                                            guardadas
                                                        </span>
                                                        <select
                                                            value={
                                                                form.data
                                                                    .saved_address_id ||
                                                                ""
                                                            }
                                                            onChange={(e) => {
                                                                const val =
                                                                    e.target
                                                                        .value;
                                                                if (!val) {
                                                                    form.setData(
                                                                        (
                                                                            d,
                                                                        ) => ({
                                                                            ...d,
                                                                            saved_address_id:
                                                                                "",
                                                                            address_line:
                                                                                "",
                                                                            reference:
                                                                                "",
                                                                        }),
                                                                    );
                                                                    return;
                                                                }
                                                                const found =
                                                                    customerAddresses.find(
                                                                        (a) =>
                                                                            String(
                                                                                a.id,
                                                                            ) ===
                                                                            String(
                                                                                val,
                                                                            ),
                                                                    );
                                                                if (found) {
                                                                    form.setData(
                                                                        (
                                                                            d,
                                                                        ) => ({
                                                                            ...d,
                                                                            saved_address_id:
                                                                                found.id,
                                                                            address_line:
                                                                                found.address_line ||
                                                                                "",
                                                                            district:
                                                                                found.district ||
                                                                                "Ate",
                                                                            reference:
                                                                                found.reference ||
                                                                                "",
                                                                            phone:
                                                                                found.phone ||
                                                                                d.phone,
                                                                            latitude:
                                                                                found.latitude ??
                                                                                d.latitude,
                                                                            longitude:
                                                                                found.longitude ??
                                                                                d.longitude,
                                                                        }),
                                                                    );
                                                                }
                                                            }}
                                                        >
                                                            <option value="">
                                                                + Ingresar una
                                                                nueva dirección
                                                            </option>
                                                            {customerAddresses.map(
                                                                (addr) => (
                                                                    <option
                                                                        key={
                                                                            addr.id
                                                                        }
                                                                        value={
                                                                            addr.id
                                                                        }
                                                                    >
                                                                        {
                                                                            addr.label
                                                                        }
                                                                        :{" "}
                                                                        {
                                                                            addr.address_line
                                                                        }{" "}
                                                                        (
                                                                        {
                                                                            addr.district
                                                                        }
                                                                        )
                                                                    </option>
                                                                ),
                                                            )}
                                                        </select>
                                                    </label>
                                                </div>
                                            )}

                                            {effectiveDeliveryZones.length >
                                                0 && (
                                                <div className="dg-field-group">
                                                    <label>
                                                        <span>
                                                            Zona de reparto
                                                            (calculada
                                                            automáticamente)
                                                        </span>
                                                        <select
                                                            value={
                                                                selectedZoneId
                                                            }
                                                            onChange={(e) => {
                                                                setSelectedZoneId(
                                                                    e.target
                                                                        .value,
                                                                );
                                                                form.setData(
                                                                    "delivery_zone_id",
                                                                    e.target
                                                                        .value,
                                                                );
                                                            }}
                                                        >
                                                            <option value="">
                                                                Selecciona o
                                                                ubica en el mapa
                                                            </option>
                                                            {effectiveDeliveryZones.map(
                                                                (z) => {
                                                                    const minText =
                                                                        Number(
                                                                            z.minimum_order ||
                                                                                z.min_order_amount ||
                                                                                0,
                                                                        ) > 0
                                                                            ? ` · Pedido mín: ${money(z.minimum_order || z.min_order_amount)}`
                                                                            : " · Sin mínimo";
                                                                    return (
                                                                        <option
                                                                            key={
                                                                                z.id
                                                                            }
                                                                            value={
                                                                                z.id
                                                                            }
                                                                        >
                                                                            {
                                                                                z.name
                                                                            }{" "}
                                                                            —
                                                                            Envío:{" "}
                                                                            {money(
                                                                                z.delivery_fee,
                                                                            )}
                                                                            {
                                                                                minText
                                                                            }
                                                                        </option>
                                                                    );
                                                                },
                                                            )}
                                                        </select>
                                                    </label>
                                                </div>
                                            )}

                                            <div className="dg-field-group">
                                                <label>
                                                    <span>
                                                        Dirección exacta *
                                                    </span>
                                                    <input
                                                        autoComplete="street-address"
                                                        required
                                                        minLength={5}
                                                        placeholder="UCV, lote, zona, avenida o calle"
                                                        value={
                                                            form.data
                                                                .address_line
                                                        }
                                                        onChange={(e) =>
                                                            form.setData(
                                                                (d) => ({
                                                                    ...d,
                                                                    saved_address_id:
                                                                        "",
                                                                    address_line:
                                                                        e.target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                    />
                                                </label>
                                            </div>

                                            <div className="dg-form-grid">
                                                <label>
                                                    <span>
                                                        Distrito / Zona *
                                                    </span>
                                                    <input
                                                        required
                                                        placeholder="Ate / Huaycán"
                                                        value={
                                                            form.data.district
                                                        }
                                                        onChange={(e) =>
                                                            form.setData(
                                                                (d) => ({
                                                                    ...d,
                                                                    saved_address_id:
                                                                        "",
                                                                    district:
                                                                        e.target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                    />
                                                </label>
                                            </div>

                                            <div style={{ marginTop: "4px" }}>
                                                <Suspense
                                                    fallback={
                                                        <div role="status">
                                                            Cargando mapa...
                                                        </div>
                                                    }
                                                >
                                                    <InteractiveMap
                                                        mode="delivery"
                                                        height={185}
                                                        restaurantLat={
                                                            social?.latitude ??
                                                            -12.009536180504373
                                                        }
                                                        restaurantLng={
                                                            social?.longitude ??
                                                            -76.82422937768825
                                                        }
                                                        restaurantName={
                                                            social?.name ||
                                                            "DeSego Cevichería"
                                                        }
                                                        restaurantAddress={
                                                            social?.address ||
                                                            "UCV 19, Lote 13, Zona A, Huaycán, Ate"
                                                        }
                                                        latitude={
                                                            form.data.latitude
                                                                ? Number(
                                                                      form.data
                                                                          .latitude,
                                                                  )
                                                                : null
                                                        }
                                                        longitude={
                                                            form.data.longitude
                                                                ? Number(
                                                                      form.data
                                                                          .longitude,
                                                                  )
                                                                : null
                                                        }
                                                        deliveryZones={
                                                            effectiveDeliveryZones
                                                        }
                                                        onLocationChange={(
                                                            lat,
                                                            lng,
                                                        ) => {
                                                            form.setData(
                                                                (d) => ({
                                                                    ...d,
                                                                    latitude:
                                                                        lat,
                                                                    longitude:
                                                                        lng,
                                                                }),
                                                            );
                                                        }}
                                                        onZoneDetected={(
                                                            zone,
                                                        ) => {
                                                            if (zone?.id) {
                                                                setSelectedZoneId(
                                                                    String(
                                                                        zone.id,
                                                                    ),
                                                                );
                                                                form.setData(
                                                                    "delivery_zone_id",
                                                                    zone.id,
                                                                );
                                                            } else {
                                                                setSelectedZoneId(
                                                                    "",
                                                                );
                                                                form.setData(
                                                                    "delivery_zone_id",
                                                                    "",
                                                                );
                                                            }
                                                        }}
                                                    />
                                                </Suspense>
                                            </div>

                                            <div className="dg-field-group">
                                                <label>
                                                    <span>
                                                        Referencia para
                                                        encontrar tu domicilio
                                                    </span>
                                                    <textarea
                                                        rows={3}
                                                        maxLength={255}
                                                        placeholder="Portón, color de fachada, parque cercano, piso o indicación para llegar"
                                                        value={
                                                            form.data.reference
                                                        }
                                                        onChange={(e) =>
                                                            form.setData(
                                                                (d) => ({
                                                                    ...d,
                                                                    saved_address_id:
                                                                        "",
                                                                    reference:
                                                                        e.target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                    />
                                                    <small>
                                                        Ayuda al repartidor a
                                                        ubicar la puerta exacta.
                                                        Máximo 255 caracteres.
                                                    </small>
                                                </label>
                                            </div>
                                        </>
                                    )}

                                    {mode === "Para llevar" && (
                                        <div className="dg-pickup-box">
                                            <div className="dg-pickup-head">
                                                <MapPin size={16} />
                                                <span>
                                                    {social?.name ||
                                                        "DeSego Cevichería"}
                                                </span>
                                            </div>
                                            <p>
                                                {social?.address ||
                                                    "UCV 19, Lote 13, Zona A, Huaycán, Ate"}
                                            </p>
                                            <small>
                                                Horario:{" "}
                                                {social?.schedule ||
                                                    "Lunes a Domingo: 9:00 a. m. – 5:00 p. m."}{" "}
                                                · Listo en 15–25 min aprox.
                                            </small>
                                        </div>
                                    )}

                                    {mode === "Consumo en local" && (
                                        <div className="dg-field-group">
                                            <label>
                                                <span>
                                                    Mesa o ubicación en salón
                                                    (opcional)
                                                </span>
                                                <input
                                                    placeholder="Ej. Mesa 4 · Salón principal"
                                                    value={
                                                        form.data.table_label ||
                                                        ""
                                                    }
                                                    onChange={(e) =>
                                                        form.setData(
                                                            "table_label",
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </label>
                                            <small className="dg-small">
                                                Prepararemos tus platos al
                                                instante para servirlos
                                                directamente en tu mesa.
                                            </small>
                                        </div>
                                    )}
                                </div>

                                <div className="dg-form-section">
                                    <span className="dg-section-legend">
                                        03 · Método de pago y notas
                                    </span>
                                    <div className="dg-pay-cards-grid">
                                        {availablePaymentOptions.map((opt) => {
                                            const active =
                                                form.data.payment_preference ===
                                                opt.code;
                                            return (
                                                <div
                                                    key={opt.code}
                                                    style={{
                                                        display: "flex",
                                                        flexDirection: "column",
                                                        gap: "8px",
                                                    }}
                                                >
                                                    <button
                                                        type="button"
                                                        aria-label={`Elegir ${opt.title}`}
                                                        aria-pressed={active}
                                                        className={`dg-pay-card ${active ? "is-selected" : ""}`}
                                                        onClick={() =>
                                                            form.setData(
                                                                "payment_preference",
                                                                opt.code,
                                                            )
                                                        }
                                                    >
                                                        <span className="dg-pay-card-radio">
                                                            <span className="dg-pay-card-dot" />
                                                        </span>
                                                        <span
                                                            className="dg-pay-card-info"
                                                            style={{ flex: 1 }}
                                                        >
                                                            <span
                                                                style={{
                                                                    display:
                                                                        "flex",
                                                                    alignItems:
                                                                        "center",
                                                                    justifyContent:
                                                                        "space-between",
                                                                    gap: "8px",
                                                                    flexWrap:
                                                                        "wrap",
                                                                }}
                                                            >
                                                                <strong>
                                                                    {opt.title}
                                                                </strong>
                                                                <span
                                                                    style={{
                                                                        fontSize:
                                                                            "10px",
                                                                        fontWeight: 700,
                                                                        color: active
                                                                            ? "#004797"
                                                                            : "#475569",
                                                                        background:
                                                                            active
                                                                                ? "#dbeafe"
                                                                                : "#f1f5f9",
                                                                        padding:
                                                                            "2px 8px",
                                                                        borderRadius:
                                                                            "999px",
                                                                    }}
                                                                >
                                                                    {opt.scope}
                                                                </span>
                                                            </span>
                                                            <small>
                                                                {opt.desc}
                                                            </small>
                                                        </span>
                                                    </button>

                                                    {active &&
                                                        opt.needsChange &&
                                                        (() => {
                                                            const billVal =
                                                                Number(
                                                                    form.data
                                                                        .change_amount ||
                                                                        0,
                                                                );
                                                            const currentTotal =
                                                                Number(
                                                                    total || 0,
                                                                );
                                                            const diff =
                                                                billVal -
                                                                currentTotal;
                                                            return (
                                                                <div
                                                                    style={{
                                                                        background:
                                                                            "#f8fafc",
                                                                        border: "1px solid #bfdbfe",
                                                                        borderRadius:
                                                                            "12px",
                                                                        padding:
                                                                            "10px 12px",
                                                                        display:
                                                                            "grid",
                                                                        gap: "8px",
                                                                    }}
                                                                >
                                                                    <div
                                                                        style={{
                                                                            display:
                                                                                "flex",
                                                                            alignItems:
                                                                                "center",
                                                                            justifyContent:
                                                                                "space-between",
                                                                            gap: "8px",
                                                                            flexWrap:
                                                                                "wrap",
                                                                        }}
                                                                    >
                                                                        <span
                                                                            style={{
                                                                                fontSize:
                                                                                    "12px",
                                                                                fontWeight: 700,
                                                                                color: "#0f172a",
                                                                            }}
                                                                        >
                                                                            ¿Con
                                                                            qué
                                                                            billete
                                                                            pagarás?
                                                                            (S/)
                                                                        </span>
                                                                        <div
                                                                            style={{
                                                                                display:
                                                                                    "flex",
                                                                                gap: "6px",
                                                                                flexWrap:
                                                                                    "wrap",
                                                                            }}
                                                                        >
                                                                            {[
                                                                                "20",
                                                                                "50",
                                                                                "100",
                                                                                "200",
                                                                            ].map(
                                                                                (
                                                                                    bill,
                                                                                ) => (
                                                                                    <button
                                                                                        key={
                                                                                            bill
                                                                                        }
                                                                                        type="button"
                                                                                        onClick={() =>
                                                                                            form.setData(
                                                                                                "change_amount",
                                                                                                bill,
                                                                                            )
                                                                                        }
                                                                                        style={{
                                                                                            padding:
                                                                                                "4px 10px",
                                                                                            borderRadius:
                                                                                                "999px",
                                                                                            fontSize:
                                                                                                "11px",
                                                                                            fontWeight: 700,
                                                                                            cursor: "pointer",
                                                                                            border:
                                                                                                form
                                                                                                    .data
                                                                                                    .change_amount ===
                                                                                                bill
                                                                                                    ? "1px solid #004797"
                                                                                                    : "1px solid #cbd5e1",
                                                                                            background:
                                                                                                form
                                                                                                    .data
                                                                                                    .change_amount ===
                                                                                                bill
                                                                                                    ? "#004797"
                                                                                                    : "#ffffff",
                                                                                            color:
                                                                                                form
                                                                                                    .data
                                                                                                    .change_amount ===
                                                                                                bill
                                                                                                    ? "#ffffff"
                                                                                                    : "#334155",
                                                                                        }}
                                                                                    >
                                                                                        S/{" "}
                                                                                        {
                                                                                            bill
                                                                                        }
                                                                                    </button>
                                                                                ),
                                                                            )}
                                                                        </div>
                                                                    </div>
                                                                    <input
                                                                        type="number"
                                                                        min="10"
                                                                        max="500"
                                                                        step="1"
                                                                        required
                                                                        placeholder="Ingresa el monto del billete (ej. 100)"
                                                                        value={
                                                                            form
                                                                                .data
                                                                                .change_amount
                                                                        }
                                                                        onChange={(
                                                                            e,
                                                                        ) =>
                                                                            form.setData(
                                                                                "change_amount",
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
                                                                        style={{
                                                                            margin: 0,
                                                                        }}
                                                                    />
                                                                    {billVal >=
                                                                        currentTotal &&
                                                                    billVal >
                                                                        0 ? (
                                                                        <div
                                                                            style={{
                                                                                fontSize:
                                                                                    "11px",
                                                                                color: "#166534",
                                                                                background:
                                                                                    "#dcfce7",
                                                                                padding:
                                                                                    "4px 8px",
                                                                                borderRadius:
                                                                                    "6px",
                                                                                fontWeight: 700,
                                                                            }}
                                                                        >
                                                                            ✓
                                                                            Vuelto
                                                                            estimado
                                                                            a
                                                                            recibir:
                                                                            S/{" "}
                                                                            {diff.toFixed(
                                                                                2,
                                                                            )}
                                                                        </div>
                                                                    ) : billVal >
                                                                      0 ? (
                                                                        <div
                                                                            style={{
                                                                                fontSize:
                                                                                    "11px",
                                                                                color: "#9a3412",
                                                                                background:
                                                                                    "#ffedd5",
                                                                                padding:
                                                                                    "4px 8px",
                                                                                borderRadius:
                                                                                    "6px",
                                                                                fontWeight: 600,
                                                                            }}
                                                                        >
                                                                            El
                                                                            billete
                                                                            (S/{" "}
                                                                            {billVal.toFixed(
                                                                                2,
                                                                            )}
                                                                            )
                                                                            debe
                                                                            cubrir
                                                                            el
                                                                            total
                                                                            de
                                                                            S/{" "}
                                                                            {currentTotal.toFixed(
                                                                                2,
                                                                            )}
                                                                        </div>
                                                                    ) : null}
                                                                </div>
                                                            );
                                                        })()}
                                                </div>
                                            );
                                        })}
                                    </div>

                                    <div
                                        className="dg-field-group"
                                        style={{ marginTop: "4px" }}
                                    >
                                        <label>
                                            <span>
                                                Observaciones generales
                                                (opcional)
                                            </span>
                                            <textarea
                                                maxLength={300}
                                                rows={2}
                                                placeholder="Ej. Incluir cubiertos, ají aparte, vuelto de S/ 50..."
                                                value={form.data.notes}
                                                onChange={(e) =>
                                                    form.setData(
                                                        "notes",
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                    </div>

                                    <label
                                        className="dg-check"
                                        style={{
                                            display: "inline-flex",
                                            flexDirection: "row",
                                            alignItems: "flex-start",
                                            gap: "8px",
                                            cursor: "pointer",
                                        }}
                                    >
                                        <input
                                            type="checkbox"
                                            required
                                            checked={form.data.consent}
                                            onChange={(e) =>
                                                form.setData(
                                                    "consent",
                                                    e.target.checked,
                                                )
                                            }
                                            className="dg-checkbox"
                                            style={{
                                                width: "18px",
                                                height: "18px",
                                                minHeight: "18px",
                                                maxHeight: "18px",
                                                padding: 0,
                                                margin: "2px 0 0",
                                                accentColor: "#004797",
                                                cursor: "pointer",
                                                flexShrink: 0,
                                                borderRadius: "4px",
                                                boxShadow: "none",
                                            }}
                                        />
                                        <span>
                                            Autorizo el uso de mis datos para
                                            coordinar y atender este pedido.
                                        </span>
                                    </label>
                                </div>
                            </form>
                        )}

                        {cart.count > 0 && (
                            <footer className="dg-cart-total">
                                <div
                                    className="dg-summary-card"
                                    style={{
                                        display: "flex",
                                        flexDirection: "column",
                                        gap: "8px",
                                        width: "100%",
                                    }}
                                >
                                    <div
                                        className="dg-summary-row"
                                        style={{
                                            display: "flex",
                                            justifyContent: "space-between",
                                            alignItems: "center",
                                            width: "100%",
                                        }}
                                    >
                                        <span>
                                            Subtotal ({cart.count}{" "}
                                            {cart.count === 1
                                                ? "plato"
                                                : "platos"}
                                            )
                                        </span>
                                        <strong>{money(cart.subtotal)}</strong>
                                    </div>
                                    <div
                                        className="dg-summary-row"
                                        style={{
                                            display: "flex",
                                            justifyContent: "space-between",
                                            alignItems: "center",
                                            width: "100%",
                                        }}
                                    >
                                        <span>
                                            {mode === "Delivery"
                                                ? "Entrega a domicilio"
                                                : mode === "Consumo en local"
                                                  ? "Atención en salón"
                                                  : "Recojo en local"}
                                        </span>
                                        {deliveryDisplay() === "Gratis" ||
                                        deliveryDisplay() === "Sin recargo" ? (
                                            <i className="dg-free-badge">
                                                {deliveryDisplay()}
                                            </i>
                                        ) : (
                                            <strong>{deliveryDisplay()}</strong>
                                        )}
                                    </div>
                                    {(quote?.discount ?? 0) > 0 && (
                                        <div
                                            className="dg-summary-row dg-discount-row"
                                            style={{
                                                display: "flex",
                                                justifyContent: "space-between",
                                                alignItems: "center",
                                                width: "100%",
                                            }}
                                        >
                                            <span>Descuento aplicado</span>
                                            <strong>
                                                - {money(quote?.discount ?? 0)}
                                            </strong>
                                        </div>
                                    )}
                                    {mode === "Delivery" && selectedZone && (
                                        <div
                                            style={{
                                                display: "flex",
                                                alignItems: "center",
                                                justifyContent: "space-between",
                                                padding: "6px 10px",
                                                background: "#f8fafc",
                                                borderRadius: "6px",
                                                border: "1px solid #e2e8f0",
                                                fontSize: "11px",
                                            }}
                                        >
                                            <span
                                                style={{
                                                    display: "inline-flex",
                                                    alignItems: "center",
                                                    gap: "6px",
                                                    fontWeight: 600,
                                                }}
                                            >
                                                <span
                                                    style={{
                                                        width: 8,
                                                        height: 8,
                                                        borderRadius: "50%",
                                                        background:
                                                            selectedZone.color ||
                                                            "#004797",
                                                        display: "inline-block",
                                                    }}
                                                />
                                                Zona: {selectedZone.name}
                                            </span>
                                            <span
                                                style={{
                                                    color: "#004797",
                                                    fontWeight: 600,
                                                }}
                                            >
                                                Envío:{" "}
                                                {money(
                                                    selectedZone.delivery_fee,
                                                )}
                                            </span>
                                        </div>
                                    )}
                                    {mode === "Delivery" &&
                                        selectedZone &&
                                        Number(
                                            selectedZone.minimum_order ||
                                                selectedZone.min_order_amount ||
                                                0,
                                        ) > cart.subtotal && (
                                            <div
                                                role="alert"
                                                style={{
                                                    padding: "7px 10px",
                                                    borderRadius: "6px",
                                                    background: "#fff1f0",
                                                    border: "1px solid #fecdd3",
                                                    color: "#be123c",
                                                    fontSize: "11.5px",
                                                    fontWeight: 600,
                                                    lineHeight: 1.3,
                                                }}
                                            >
                                                ⚠️ Pedido mínimo en{" "}
                                                {selectedZone.name}:{" "}
                                                {money(
                                                    selectedZone.minimum_order ||
                                                        selectedZone.min_order_amount,
                                                )}
                                                . Faltan{" "}
                                                {money(
                                                    Number(
                                                        selectedZone.minimum_order ||
                                                            selectedZone.min_order_amount,
                                                    ) - cart.subtotal,
                                                )}{" "}
                                                en productos.
                                            </div>
                                        )}
                                    <div
                                        className="dg-grand-total"
                                        style={{
                                            display: "flex",
                                            justifyContent: "space-between",
                                            alignItems: "center",
                                            width: "100%",
                                        }}
                                    >
                                        <div className="dg-grand-title">
                                            <span>Total estimado</span>
                                            <small>Soles peruanos (PEN)</small>
                                        </div>
                                        <strong className="dg-grand-price">
                                            {money(total)}
                                        </strong>
                                    </div>
                                </div>

                                {stage === "cart" ? (
                                    <button
                                        type="button"
                                        className="dg-cta-button"
                                        onClick={() => setStage("checkout")}
                                    >
                                        <span>Continuar con mi pedido</span>
                                        <span className="dg-cta-arrow">
                                            <ArrowRight size={16} />
                                        </span>
                                    </button>
                                ) : (
                                    <button
                                        type="submit"
                                        form="dg-checkout-form"
                                        className="dg-cta-button"
                                        disabled={form.processing}
                                    >
                                        <span>
                                            {form.processing
                                                ? "Registrando pedido…"
                                                : "Confirmar pedido ahora"}
                                        </span>
                                        <span className="dg-cta-arrow">
                                            <ArrowRight size={16} />
                                        </span>
                                    </button>
                                )}

                                <a
                                    href={buildWhatsAppLink()}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="dg-wa-button"
                                >
                                    <BrandWhatsapp size={16} />
                                    <span>Coordinar o enviar por WhatsApp</span>
                                </a>

                                <div className="dg-trust-footer">
                                    <ShieldCheck size={14} />
                                    <span>
                                        Atención directa de DeSego Cevichería ·
                                        Sin cobros automáticos
                                    </span>
                                </div>
                            </footer>
                        )}
                    </>
                )}
            </div>
        </dialog>
    );
}
