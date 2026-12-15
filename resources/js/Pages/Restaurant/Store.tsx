import React, {
    lazy,
    Suspense,
    useEffect,
    useMemo,
    useRef,
    useState,
} from "react";
import type { ReactNode } from "react";
import { Head, Link, router, usePage } from "@inertiajs/react";
import {
    ArrowUpRight,
    ArrowRight,
    ShoppingBag,
    Plus,
    Minus,
    X,
    Search,
    Fish,
    Waves,
    MapPin,
    Check,
    UserRound,
    Heart,
    BrandWhatsapp,
    Menu,
    Clock3,
    Sparkles,
    ShieldCheck,
} from "../../Components/Restaurant/Icons";
import { useCart } from "../../hooks/useCart";
import {
    Checkout,
    foodImage,
    money,
} from "../../Components/Restaurant/ShopParts";
import type { StoreProduct } from "../../Components/Restaurant/ShopParts";
import { searchProducts } from "../../lib/productSearch";
import { formatProductPresentation } from "../../lib/productPresentation";
import {
    navigateToStoreSection,
    STORE_SECTION_PATHS,
    syncStoreSectionLocation,
} from "../../lib/storeNavigation";
import ChatBot from "../../Components/Restaurant/ChatBot";
import OceanScene from "../../Components/Restaurant/OceanScene";
import "../../../css/restaurant.css";
import "../../../css/restaurant-mobile.css";
import "../../../css/restaurant-immersive.css";

type StoreCategory = { id?: number; name: string; description?: string };
type BusinessHour = {
    day_of_week?: number;
    day_name?: string;
    open_time?: string;
    close_time?: string;
    is_closed?: boolean;
};

type StoreCatalog = {
    products?: StoreProduct[];
    categories?: StoreCategory[];
    branch?: {
        name?: string;
        address?: string;
        district?: string;
        phone?: string;
    } | null;
    delivery_fee?: number;
    social?: {
        name?: string;
        specialty?: string;
        whatsapp_phone?: string;
        whatsapp_url?: string;
        address?: string;
        district?: string;
        postal_code?: string;
        latitude?: number;
        longitude?: number;
        facebook?: string;
        instagram?: string;
        tiktok?: string;
        schedule?: string;
    };
    business_hours?: BusinessHour[];
    promotions?: Array<{
        name?: string;
        description?: string;
        min_subtotal?: number | string;
    }>;
    is_open_now?: boolean;
    favorite_ids?: number[];
    customer_profile?: {
        id?: number;
        name?: string;
        email?: string;
        phone?: string;
        preferred_payment?: string;
        saved_payment_methods?: Array<{
            id: number | string;
            code: string;
            is_default?: boolean;
            change_amount?: number | string;
        }>;
    } | null;
    customer_addresses?: Array<{
        id: number | string;
        is_default?: boolean;
        address_line?: string;
        district?: string;
        phone?: string;
        reference?: string;
        latitude?: number | string | null;
        longitude?: number | string | null;
        label?: string;
    }>;
    delivery_zones?: Array<{
        id?: number | string;
        name?: string;
        color?: string;
        delivery_fee?: number | string;
        minimum_order?: number | string;
        min_order_amount?: number | string;
        type?: string;
        shape?: {
            center?: { lat: number | string; lng: number | string };
            radius?: number | string;
        };
    }>;
    payment_methods?: string[];
    services?: {
        delivery_enabled?: boolean;
        pickup_enabled?: boolean;
        dine_in_enabled?: boolean;
        reservations_enabled?: boolean;
    };
};
type StorePageProps = {
    catalog: StoreCatalog;
    lastOrder?: { order_number?: string; status?: string } | null;
    canonicalUrl: string;
    auth?: {
        user?: {
            cliente_id?: number | null;
            empleado_id?: number | null;
            permissions?: string[];
            name?: string;
            email?: string;
        } | null;
    };
};

const ReservationForm = lazy(
    () => import("../../Components/Restaurant/ReservationForm"),
);
const InteractiveMap = lazy(
    () => import("../../Components/Restaurant/InteractiveMap"),
);

function DeferredMount({
    children,
    fallback,
}: {
    children: ReactNode;
    fallback: ReactNode;
}) {
    const targetRef = useRef<HTMLDivElement>(null);
    const [isNearViewport, setIsNearViewport] = useState(false);

    useEffect(() => {
        if (!("IntersectionObserver" in window)) {
            setIsNearViewport(true);
            return undefined;
        }

        const observer = new IntersectionObserver(
            ([entry]) => {
                if (entry.isIntersecting) {
                    setIsNearViewport(true);
                    observer.disconnect();
                }
            },
            { rootMargin: "500px 0px" },
        );

        if (targetRef.current) {
            observer.observe(targetRef.current);
        }

        return () => observer.disconnect();
    }, []);

    return <div ref={targetRef}>{isNearViewport ? children : fallback}</div>;
}

const BUSINESS_DAY_NAMES = [
    "Lunes",
    "Martes",
    "Miércoles",
    "Jueves",
    "Viernes",
    "Sábado",
    "Domingo",
];

const DAY_SCHEMA: Record<number, string> = {
    1: "Monday",
    2: "Tuesday",
    3: "Wednesday",
    4: "Thursday",
    5: "Friday",
    6: "Saturday",
    7: "Sunday",
};

function currentLimaIsoDay(): number {
    try {
        const short = new Intl.DateTimeFormat("en-US", {
            timeZone: "America/Lima",
            weekday: "short",
        }).format(new Date());
        const map: Record<string, number> = {
            Mon: 1,
            Tue: 2,
            Wed: 3,
            Thu: 4,
            Fri: 5,
            Sat: 6,
            Sun: 7,
        };
        return map[short] || 1;
    } catch {
        const d = new Date().getDay();
        return d === 0 ? 7 : d;
    }
}

/** Reflejos de agua sobre el paisaje; la fotografía permanece como fondo sin WebGL. */
export default function Store({
    catalog,
    lastOrder,
    canonicalUrl,
}: StorePageProps) {
    const { auth } = usePage<StorePageProps>().props;
    const {
        products = [],
        categories: catalogCategories = [],
        branch,
        delivery_fee: fee = 0,
        social = {},
        business_hours: businessHours = [],
        promotions = [],
        is_open_now: isOpenNow = true,
        favorite_ids: serverFavoriteIds,
        customer_profile: customerProfile = null,
        customer_addresses: customerAddresses = [],
        payment_methods: paymentMethods = [
            "Efectivo",
            "Yape/Plin",
            "Tarjeta al recibir",
        ],
        services = {},
    } = catalog || {};
    const isCustomerLoggedIn = Boolean(
        customerProfile?.id || auth?.user?.cliente_id,
    );

    const cart = useCart(products);
    const [cartOpen, setCartOpen] = useState(false);
    const [navigationOpen, setNavigationOpen] = useState(false);
    const [mode, setMode] = useState("Delivery");
    const [category, setCategory] = useState(() => {
        if (typeof window === "undefined") {
            return "all";
        }
        const param = new URLSearchParams(window.location.search)
            .get("categoria")
            ?.trim();
        if (!param) {
            return "all";
        }
        const match = categories.find(
            (c) => c.toLowerCase() === param.toLowerCase(),
        );
        return match ?? "all";
    });
    const [sortBy, setSortBy] = useState("default");
    const [onlyFavorites, setOnlyFavorites] = useState(
        () =>
            typeof window !== "undefined" &&
            new URLSearchParams(window.location.search).get("favoritos") ===
                "1",
    );
    const [query, setQuery] = useState("");
    const [favorites, setFavorites] = useState<number[]>(() => {
        if (Array.isArray(serverFavoriteIds)) {
            return serverFavoriteIds.map(Number).filter((n) => n > 0);
        }
        try {
            const raw = JSON.parse(
                localStorage.getItem("desego.favorites.v1") || "[]",
            );
            return Array.isArray(raw) ? raw.map(Number) : [];
        } catch {
            return [];
        }
    });
    const guestFavoritesMergedRef = useRef(false);
    const lastStoreSyncAtRef = useRef(0);

    useEffect(() => {
        if (!isCustomerLoggedIn || !Array.isArray(serverFavoriteIds)) {
            return;
        }
        const normalizedServer = serverFavoriteIds
            .map(Number)
            .filter((n) => Number.isInteger(n) && n > 0);

        if (!guestFavoritesMergedRef.current) {
            guestFavoritesMergedRef.current = true;
            let localIds: number[] = [];
            try {
                const raw = JSON.parse(
                    localStorage.getItem("desego.favorites.v1") || "[]",
                );
                if (Array.isArray(raw)) {
                    localIds = raw
                        .map(Number)
                        .filter((n) => Number.isInteger(n) && n > 0);
                }
            } catch {}

            const unsyncedLocal = localIds.filter(
                (id) => !normalizedServer.includes(id),
            );
            if (unsyncedLocal.length > 0) {
                const merged = [
                    ...new Set([...normalizedServer, ...unsyncedLocal]),
                ];
                setFavorites(merged);
                try {
                    localStorage.setItem(
                        "desego.favorites.v1",
                        JSON.stringify(merged),
                    );
                } catch {}
                const csrfToken =
                    document.querySelector<HTMLMetaElement>(
                        'meta[name="csrf-token"]',
                    )?.content || "";
                void fetch("/cuenta/favoritos/sincronizar", {
                    method: "POST",
                    headers: {
                        Accept: "application/json",
                        "Content-Type": "application/json",
                        "X-CSRF-TOKEN": csrfToken,
                    },
                    body: JSON.stringify({ favorite_ids: merged }),
                })
                    .then((res) => (res.ok ? res.json() : null))
                    .then((data) => {
                        if (Array.isArray(data?.favorite_ids)) {
                            const synced = data.favorite_ids.map(Number);
                            setFavorites(synced);
                            try {
                                localStorage.setItem(
                                    "desego.favorites.v1",
                                    JSON.stringify(synced),
                                );
                            } catch {}
                        }
                    })
                    .catch(() => {});
                return;
            }
        }

        setFavorites(normalizedServer);
        try {
            localStorage.setItem(
                "desego.favorites.v1",
                JSON.stringify(normalizedServer),
            );
        } catch {}
    }, [isCustomerLoggedIn, serverFavoriteIds]);

    useEffect(() => {
        if (!isCustomerLoggedIn) {
            return;
        }
        const syncFromServer = () => {
            if (document.visibilityState !== "visible") {
                return;
            }
            const now = Date.now();
            if (now - lastStoreSyncAtRef.current < 6000) {
                return;
            }
            lastStoreSyncAtRef.current = now;
            router.reload({ only: ["catalog"] });
        };
        window.addEventListener("focus", syncFromServer);
        document.addEventListener("visibilitychange", syncFromServer);
        return () => {
            window.removeEventListener("focus", syncFromServer);
            document.removeEventListener("visibilitychange", syncFromServer);
        };
    }, [isCustomerLoggedIn]);

    const [selectedProduct, setSelectedProduct] = useState<StoreProduct | null>(
        null,
    );
    const [activeGalleryImg, setActiveGalleryImg] = useState("");
    const [detailQty, setDetailQty] = useState(1);
    const [detailNotes, setDetailNotes] = useState("");
    const [detailOptions, setDetailOptions] = useState<number[]>([]);

    const [scenePaused, setScenePaused] = useState(
        () =>
            typeof window !== "undefined" &&
            window.matchMedia("(prefers-reduced-motion: reduce)").matches,
    );
    const [sceneMotionEnabled, setSceneMotionEnabled] = useState(false);
    const [toast, setToast] = useState("");

    const detailDialog = useRef<HTMLDialogElement>(null);
    const toastTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const stageRef = useRef<HTMLDivElement>(null);
    const rootRef = useRef<HTMLDivElement>(null);
    const navigationRef = useRef<HTMLDivElement>(null);
    const menuButtonRef = useRef<HTMLButtonElement>(null);
    const menuToolsRef = useRef<HTMLDivElement>(null);
    const menuResultsRef = useRef<HTMLDivElement>(null);
    const previousMenuFiltersRef = useRef({ category, onlyFavorites });
    const todayIso = useMemo(() => currentLimaIsoDay(), []);

    useEffect(() => {
        const previousFilters = previousMenuFiltersRef.current;
        previousMenuFiltersRef.current = { category, onlyFavorites };
        if (
            previousFilters.category === category &&
            previousFilters.onlyFavorites === onlyFavorites
        ) {
            return;
        }

        const frame = requestAnimationFrame(() => {
            const tools = menuToolsRef.current;
            const results = menuResultsRef.current;
            if (!tools || !results) {
                return;
            }

            const categories =
                tools.querySelector<HTMLElement>(".im-categories");
            const selected = categories?.querySelector('[aria-pressed="true"]');
            if (categories && selected) {
                const categoryBounds = categories.getBoundingClientRect();
                const selectedBounds = selected.getBoundingClientRect();
                if (
                    selectedBounds.left < categoryBounds.left ||
                    selectedBounds.right > categoryBounds.right
                ) {
                    categories.scrollBy({
                        left:
                            selectedBounds.left -
                            categoryBounds.left -
                            (categoryBounds.width - selectedBounds.width) / 2,
                        behavior: "auto",
                    });
                }
            }

            const header = rootRef.current?.querySelector(".im-header");
            const offset =
                (header?.getBoundingClientRect().bottom || 0) +
                tools.offsetHeight +
                16;
            const resultsTop = results.getBoundingClientRect().top;
            if (resultsTop < offset) {
                window.scrollBy({
                    top: resultsTop - offset,
                    behavior: window.matchMedia(
                        "(prefers-reduced-motion: reduce)",
                    ).matches
                        ? "instant"
                        : "smooth",
                });
            }
        });

        return () => cancelAnimationFrame(frame);
    }, [category, onlyFavorites]);

    useEffect(() => {
        try {
            const reorderId = localStorage.getItem("desego.reorder_product");
            const openCartFlag = localStorage.getItem("desego.open_cart");
            if (reorderId) {
                localStorage.removeItem("desego.reorder_product");
                const found = products.find(
                    (p) => Number(p.id) === Number(reorderId),
                );
                if (found && found.can_order !== false) {
                    cart.add(found.id, 1);
                    setCartOpen(true);
                }
            } else if (openCartFlag) {
                localStorage.removeItem("desego.open_cart");
                setCartOpen(true);
            }
        } catch {}
    }, [products]);

    function scrollToSection(
        sectionId: string,
        event?: React.MouseEvent<HTMLElement>,
    ): void {
        setNavigationOpen(false);
        navigateToStoreSection(sectionId, event);
    }

    useEffect(() => {
        const timer = setTimeout(syncStoreSectionLocation, 80);
        window.addEventListener("popstate", syncStoreSectionLocation);
        return () => {
            clearTimeout(timer);
            window.removeEventListener("popstate", syncStoreSectionLocation);
        };
    }, []);

    const orderedProducts = useMemo(() => {
        const categoryRank = (v: string | undefined) =>
            /fresco/i.test(v || "")
                ? 0
                : /caliente/i.test(v || "")
                  ? 1
                  : /fritura/i.test(v || "")
                    ? 2
                    : /duo|dúo|trio|trío|ronda/i.test(v || "")
                      ? 3
                      : 4;
        const base = [...products].sort(
            (a, b) =>
                categoryRank(a.category) - categoryRank(b.category) ||
                (a.code && b.code
                    ? a.code.localeCompare(b.code, "es")
                    : a.name.localeCompare(b.name, "es")),
        );

        if (sortBy === "price_asc") {
            return [...base].sort((a, b) => Number(a.price) - Number(b.price));
        }
        if (sortBy === "price_desc") {
            return [...base].sort((a, b) => Number(b.price) - Number(a.price));
        }
        if (sortBy === "rating") {
            return [...base].sort(
                (a, b) =>
                    Number(b.review?.average || 0) -
                        Number(a.review?.average || 0) ||
                    Number(b.review?.count || 0) - Number(a.review?.count || 0),
            );
        }
        if (sortBy === "featured") {
            return [...base].sort(
                (a, b) =>
                    Number(Boolean(b.is_featured)) -
                        Number(Boolean(a.is_featured)) ||
                    Number(Boolean(b.is_popular)) -
                        Number(Boolean(a.is_popular)),
            );
        }
        return base;
    }, [products, sortBy]);

    const categories = useMemo(() => {
        const fromProducts = [
            ...new Set(
                orderedProducts
                    .map((p) => p.category)
                    .filter((value): value is string => Boolean(value)),
            ),
        ];
        const fromCatalog = (catalogCategories || [])
            .map((c) => c.name)
            .filter((value): value is string => Boolean(value));
        return [...new Set([...fromProducts, ...fromCatalog])];
    }, [orderedProducts, catalogCategories]);

    const categoryCounts = useMemo(() => {
        const map: Record<string, number> = {};
        products.forEach((p) => {
            if (p.category) {
                map[p.category] = (map[p.category] || 0) + 1;
            }
        });
        return map;
    }, [products]);

    const popularShowcase = useMemo(
        () => products.filter((p) => p.is_featured || p.is_popular).slice(0, 4),
        [products],
    );

    const filteredProducts = useMemo(() => {
        const matchingProducts = orderedProducts.filter((product) => {
            if (category !== "all" && product.category !== category) {
                return false;
            }
            if (onlyFavorites && !favorites.includes(Number(product.id))) {
                return false;
            }
            return true;
        });
        return searchProducts(matchingProducts, query);
    }, [orderedProducts, category, onlyFavorites, favorites, query]);

    useEffect(
        () => () => {
            if (toastTimer.current) {
                clearTimeout(toastTimer.current);
            }
        },
        [],
    );

    useEffect(() => {
        if (!navigationOpen) {
            return;
        }
        function dismissNavigation(event: Event): void {
            const target = event.target;
            if (
                event.type === "keydown" &&
                (event as KeyboardEvent).key === "Escape"
            ) {
                setNavigationOpen(false);
                menuButtonRef.current?.focus();
            }
            if (
                event.type === "pointerdown" &&
                target instanceof Node &&
                !navigationRef.current?.contains(target) &&
                !menuButtonRef.current?.contains(target)
            ) {
                setNavigationOpen(false);
            }
        }
        document.addEventListener("keydown", dismissNavigation);
        document.addEventListener("pointerdown", dismissNavigation);
        return () => {
            document.removeEventListener("keydown", dismissNavigation);
            document.removeEventListener("pointerdown", dismissNavigation);
        };
    }, [navigationOpen]);

    useEffect(() => {
        if (selectedProduct) {
            setActiveGalleryImg(foodImage(selectedProduct));
            setDetailQty(1);
            setDetailNotes("");
            const defaults: number[] = [];
            (selectedProduct.option_groups || []).forEach((grp) => {
                if (grp.is_required && grp.options?.length) {
                    defaults.push(Number(grp.options[0].id));
                }
            });
            setDetailOptions(defaults);

            const dialog = detailDialog.current;
            if (dialog && !dialog.open) {
                dialog.showModal();
            }
        } else if (detailDialog.current?.open) {
            detailDialog.current.close();
        }
    }, [selectedProduct]);

    useEffect(() => {
        const observer = new IntersectionObserver(
            (entries) =>
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add("is-visible");
                        observer.unobserve(entry.target);
                    }
                }),
            { threshold: 0.08 },
        );
        rootRef.current
            ?.querySelectorAll("[data-reveal]")
            .forEach((element) => observer.observe(element));
        return () => observer.disconnect();
    }, []);

    function showToast(msg: string): void {
        setToast(msg);
        if (toastTimer.current) {
            clearTimeout(toastTimer.current);
        }
        toastTimer.current = setTimeout(() => setToast(""), 3200);
    }

    function addProduct(
        product: StoreProduct,
        qty = 1,
        opts: number[] = [],
        notes = "",
    ): void {
        if (product.can_order === false) {
            return;
        }
        const hasRequiredOptions = (product.option_groups || []).some(
            (g) => g.is_required,
        );
        if (hasRequiredOptions && opts.length === 0) {
            setSelectedProduct(product);
            showToast(`Elige las opciones obligatorias para ${product.name}.`);
            return;
        }
        cart.add(product.id, qty, opts, notes);
        showToast(`${product.name} se agregó a tu pedido.`);
    }

    function toggleFavorite(
        product: StoreProduct,
        ev?: React.MouseEvent<HTMLElement>,
    ): void {
        ev?.stopPropagation();
        const pid = Number(product.id);
        if (!Number.isInteger(pid) || pid < 1) {
            showToast("No se pudo guardar este producto en favoritos.");
            return;
        }

        const exists = favorites.includes(pid);
        const next = exists
            ? favorites.filter((id) => id !== pid)
            : [...favorites, pid];
        try {
            localStorage.setItem("desego.favorites.v1", JSON.stringify(next));
        } catch {
            if (!isCustomerLoggedIn) {
                showToast("Tu navegador no permitió guardar este favorito.");
                return;
            }
        }
        setFavorites(next);

        if (isCustomerLoggedIn) {
            showToast(
                `${product.name} ${
                    exists
                        ? "se quitó de tus favoritos."
                        : "se guardó en tus favoritos."
                }`,
            );
            const csrfToken =
                document.querySelector<HTMLMetaElement>(
                    'meta[name="csrf-token"]',
                )?.content || "";
            void fetch(`/cuenta/favoritos/${pid}`, {
                method: "PUT",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                },
                body: JSON.stringify({ favorited: !exists }),
            })
                .then((res) => (res.ok ? res.json() : null))
                .then((data) => {
                    if (Array.isArray(data?.favorite_ids)) {
                        const synced = data.favorite_ids.map(Number);
                        setFavorites(synced);
                        try {
                            localStorage.setItem(
                                "desego.favorites.v1",
                                JSON.stringify(synced),
                            );
                        } catch {}
                    }
                })
                .catch(() => {});
            return;
        }

        showToast(
            `${product.name} ${
                exists
                    ? "se quitó de favoritos."
                    : "se guardó en este dispositivo."
            }`,
        );
    }

    function toggleDetailOption(
        grp: NonNullable<StoreProduct["option_groups"]>[number],
        optId: number | string,
    ): void {
        const idNum = Number(optId);
        const groupOptIds = (grp.options || []).map((o) => Number(o.id));
        if (Number(grp.max_selections || 1) === 1) {
            setDetailOptions((prev) => {
                const withoutGroup = prev.filter(
                    (id) => !groupOptIds.includes(id),
                );
                if (prev.includes(idNum) && !grp.is_required) {
                    return withoutGroup;
                }
                return [...withoutGroup, idNum];
            });
        } else {
            setDetailOptions((prev) => {
                if (prev.includes(idNum)) {
                    return prev.filter((id) => id !== idNum);
                }
                const currentInGroup = prev.filter((id) =>
                    groupOptIds.includes(id),
                );
                if (currentInGroup.length >= Number(grp.max_selections || 5)) {
                    return prev;
                }
                return [...prev, idNum];
            });
        }
    }

    function moveScene(event: React.PointerEvent<HTMLDivElement>): void {
        if (scenePaused || event.pointerType !== "mouse") {
            return;
        }
        const rect = event.currentTarget.getBoundingClientRect();
        const stage = stageRef.current;
        if (!stage) {
            return;
        }
        stage.style.setProperty(
            "--pointer-x",
            `${((event.clientX - rect.left) / rect.width - 0.5) * 18}deg`,
        );
        stage.style.setProperty(
            "--pointer-y",
            `${((event.clientY - rect.top) / rect.height - 0.5) * -15}deg`,
        );
    }

    function closeNavigation() {
        setNavigationOpen(false);
    }

    const detailGallery = useMemo(() => {
        if (!selectedProduct) {
            return [];
        }
        const main = foodImage(selectedProduct);
        const extras = (selectedProduct.gallery || [])
            .map((g) => (typeof g === "string" ? g : g.image_url))
            .filter((url): url is string => Boolean(url && url !== main));
        return [main, ...extras];
    }, [selectedProduct]);

    const detailUnitPrice = useMemo(() => {
        if (!selectedProduct) {
            return 0;
        }
        let delta = 0;
        (selectedProduct.option_groups || []).forEach((grp) => {
            (grp.options || []).forEach((opt) => {
                if (detailOptions.includes(Number(opt.id))) {
                    delta += Number(opt.price_delta || 0);
                }
            });
        });
        return Number(selectedProduct.price) + delta;
    }, [selectedProduct, detailOptions]);

    const relatedProducts = useMemo(() => {
        if (!selectedProduct) {
            return [];
        }
        return orderedProducts
            .filter(
                (p) =>
                    p.category === selectedProduct.category &&
                    p.id !== selectedProduct.id,
            )
            .slice(0, 3);
    }, [selectedProduct, orderedProducts]);

    const jsonLd = useMemo(() => {
        const specs = (businessHours || [])
            .filter((h) => !h.is_closed)
            .map((h) => ({
                "@type": "OpeningHoursSpecification",
                dayOfWeek: DAY_SCHEMA[h.day_of_week ?? 1] || "Monday",
                opens: String(h.open_time || "09:00").slice(0, 5),
                closes: String(h.close_time || "17:00").slice(0, 5),
            }));

        return JSON.stringify({
            "@context": "https://schema.org",
            "@type": "Restaurant",
            name: social.name || "DeSego Cevichería",
            description:
                "Restaurante peruano en Huaycán, Ate especializado en pescados, mariscos, ceviches, arroces marinos, frituras y rondas marinas.",
            servesCuisine: ["Peruana", "Marina", "Cevichería"],
            currenciesAccepted: "PEN",
            telephone: social.whatsapp_phone || "+51 922 119 238",
            address: {
                "@type": "PostalAddress",
                streetAddress:
                    social.address || "UCV 19, Lote 13, Zona A, Huaycán, Ate",
                addressLocality: social.district || "Ate",
                addressRegion: "Lima",
                postalCode: social.postal_code || "15479",
                addressCountry: "PE",
            },
            geo: {
                "@type": "GeoCoordinates",
                latitude: social.latitude ?? -12.009536180504373,
                longitude: social.longitude ?? -76.82422937768825,
            },
            sameAs: [
                social.facebook || "https://facebook.com/desegocevicheria",
                social.instagram || "https://instagram.com/desegocevicheria",
                social.tiktok || "https://www.tiktok.com/@desegocevicheria/",
            ].filter(Boolean),
            openingHoursSpecification: specs,
        });
    }, [social, businessHours]);

    const accountUser = auth?.user?.cliente_id ? auth.user : null;
    const isStaff = Boolean(
        auth?.user?.empleado_id && auth.user.permissions?.length,
    );
    const showCustomerAccess = Boolean(accountUser || !isStaff);
    const accountHref = accountUser ? "/cuenta" : "/ingresar";
    const hasActiveFilter =
        category !== "all" || onlyFavorites || query.trim() !== "";

    return (
        <div
            ref={rootRef}
            className={`dg-site im-store ${scenePaused ? "im-paused" : ""} ${sceneMotionEnabled ? "im-motion-enabled" : ""}`}
        >
            <Head title="DeSego Cevichería · Pescados, mariscos y cocina marina en Huaycán, Ate">
                {canonicalUrl && <link rel="canonical" href={canonicalUrl} />}
                <link
                    rel="icon"
                    type="image/png"
                    sizes="48x48"
                    href="/images/favicon_desego.png"
                />
                <link rel="icon" type="image/png" href="/favicon.png" />
                <link rel="shortcut icon" href="/favicon.ico" />
                <link
                    rel="apple-touch-icon"
                    href="/images/favicon_desego.png"
                />
                <meta
                    name="description"
                    content="DeSego Cevichería en Huaycán, Ate: ceviches frescos, arroces marinos, chicharrones, jaleas, dúos, tríos y rondas marinas. Pedidos por delivery, recojo en local y reservas de mesa."
                />
                <meta name="robots" content="index, follow" />
                <meta name="theme-color" content="#004797" />
                <meta property="og:type" content="restaurant" />
                <meta
                    property="og:title"
                    content="DeSego Cevichería · Pescados, mariscos y cocina marina"
                />
                <meta
                    property="og:description"
                    content="Cevichería peruana en UCV 19, Lote 13, Zona A, Huaycán, Ate. Explora nuestra carta digital, haz tu pedido en línea o reserva tu mesa."
                />
                <meta property="og:locale" content="es_PE" />
                <meta property="og:site_name" content="DeSego Cevichería" />
                <meta
                    property="og:image"
                    content="/assets/images/hero_ceviche_plate.png"
                />
                <meta name="twitter:card" content="summary_large_image" />
                <meta
                    property="twitter:title"
                    content="DeSego Cevichería · Cocina Marina en Huaycán"
                />
                <meta
                    name="twitter:description"
                    content="Pescados, mariscos y gastronomía marina peruana preparada al momento."
                />
                <script
                    type="application/ld+json"
                    dangerouslySetInnerHTML={{ __html: jsonLd }}
                />
            </Head>

            <a
                href={STORE_SECTION_PATHS.carta}
                className="im-skip"
                onClick={(e) => scrollToSection("carta", e)}
            >
                Ir a la carta
            </a>

            <header className="im-header">
                <a
                    href={STORE_SECTION_PATHS.inicio}
                    onClick={(e) => scrollToSection("inicio", e)}
                    className="im-brand"
                    aria-label="DeSego Cevichería, inicio"
                >
                    <img
                        src="/assets/desego-logo.png"
                        alt="DESEGO CEVICHERÍA"
                        className="im-brand-logo"
                        width="800"
                        height="300"
                    />
                </a>

                <nav
                    className="im-desktop-nav"
                    aria-label="Accesos principales"
                >
                    <a
                        href={STORE_SECTION_PATHS.carta}
                        onClick={(e) => scrollToSection("carta", e)}
                    >
                        La carta
                    </a>
                    <a
                        href={STORE_SECTION_PATHS.esencia}
                        onClick={(e) => scrollToSection("esencia", e)}
                    >
                        Nuestra esencia
                    </a>
                    {services.reservations_enabled !== false && (
                        <a
                            href={STORE_SECTION_PATHS.reservas}
                            onClick={(e) => scrollToSection("reservas", e)}
                        >
                            Reservas
                        </a>
                    )}
                    <a
                        href={STORE_SECTION_PATHS.contacto}
                        onClick={(e) => scrollToSection("contacto", e)}
                    >
                        Ubicación y horarios
                    </a>
                </nav>

                <div className="im-header-right">
                    <span
                        className={`im-status-badge ${isOpenNow ? "is-open" : "is-closed"}`}
                        title={
                            social.schedule ||
                            "Lun - Dom: 9:00 a. m. – 5:00 p. m."
                        }
                    >
                        <span className="im-status-dot" />
                        {isOpenNow
                            ? "Abierto ahora"
                            : "9:00 a. m. – 5:00 p. m."}
                    </span>

                    {isStaff && (
                        <Link href="/admin" className="im-pill im-pill-outline">
                            <ShieldCheck size={15} />
                            <span>Admin</span>
                        </Link>
                    )}

                    {showCustomerAccess && (
                        <Link href={accountHref} className="im-pill">
                            <UserRound size={15} />
                            <span>
                                {accountUser ? "Mi cuenta" : "Ingresar"}
                            </span>
                        </Link>
                    )}

                    {services.reservations_enabled !== false && (
                        <a
                            href={STORE_SECTION_PATHS.reservas}
                            onClick={(e) => scrollToSection("reservas", e)}
                            className="im-pill im-pill-primary"
                        >
                            <span>Reservar mesa</span>
                        </a>
                    )}

                    <button
                        type="button"
                        className={`im-pill im-bag ${cart.count > 0 ? "has-items" : ""}`}
                        onClick={() => setCartOpen(true)}
                        aria-label={`Abrir pedido, ${cart.count} productos`}
                    >
                        <ShoppingBag size={16} />
                        <span>{cart.count}</span>
                    </button>

                    <button
                        ref={menuButtonRef}
                        type="button"
                        className="im-pill im-mobile-toggle"
                        onClick={() => setNavigationOpen(!navigationOpen)}
                        aria-expanded={navigationOpen}
                        aria-controls="im-navigation"
                    >
                        {navigationOpen ? <X size={16} /> : <Menu size={16} />}
                        <span>{navigationOpen ? "Cerrar" : "Menú"}</span>
                    </button>
                </div>
            </header>

            {navigationOpen && (
                <nav
                    ref={navigationRef}
                    className="im-navigation"
                    id="im-navigation"
                    aria-label="Navegación principal"
                >
                    {(
                        [
                            ["inicio", "Inicio"],
                            ["carta", "Carta digital"],
                            ["esencia", "Nuestra esencia"],
                            ...(services.reservations_enabled !== false
                                ? [["reservas", "Reservar mesa"]]
                                : []),
                            ["contacto", "Ubicación y horarios"],
                        ] as Array<[keyof typeof STORE_SECTION_PATHS, string]>
                    ).map(([id, label], index) => (
                        <a
                            key={id}
                            href={STORE_SECTION_PATHS[id]}
                            onClick={(e) => scrollToSection(id, e)}
                        >
                            <small>0{index + 1}</small>
                            <span>{label}</span>
                            <ArrowUpRight size={26} />
                        </a>
                    ))}
                    {showCustomerAccess && (
                        <Link href={accountHref} onClick={closeNavigation}>
                            <UserRound size={20} />
                            <span>
                                {accountUser
                                    ? "Mi cuenta"
                                    : "Ingresar / Registrarse"}
                            </span>
                            <ArrowUpRight size={26} />
                        </Link>
                    )}
                    {isStaff && (
                        <Link href="/admin" onClick={closeNavigation}>
                            <ShieldCheck size={20} />
                            <span>Panel Administrativo</span>
                            <ArrowUpRight size={26} />
                        </Link>
                    )}
                </nav>
            )}

            <main>
                {/* MÓDULO 1: HERO EDITORIAL ORDENADO Y ARMÓNICO */}
                <section className="im-intro" id="inicio">
                    <div className="im-hero-main">
                        <div className="im-hero-kicker">
                            <span className="im-kicker-dot" />
                            <span>DESEGO CEVICHERÍA · HUAYCÁN, ATE</span>
                        </div>
                        <h1>
                            El Pacífico.
                            <br />
                            En todos los <span>sentidos.</span>
                        </h1>
                        <div className="im-hero-actions">
                            <a
                                href={STORE_SECTION_PATHS.carta}
                                onClick={(e) => scrollToSection("carta", e)}
                                className="im-btn-brand"
                            >
                                <span>Ver carta</span>
                                <ArrowUpRight size={17} />
                            </a>
                            <button
                                type="button"
                                onClick={(e) => {
                                    if (cart.count > 0) {
                                        setCartOpen(true);
                                    } else {
                                        scrollToSection("carta", e);
                                    }
                                }}
                                className="im-btn-outline-brand"
                            >
                                <ShoppingBag size={16} />
                                <span>Ordenar ahora</span>
                            </button>
                            {services.reservations_enabled !== false && (
                                <a
                                    href={STORE_SECTION_PATHS.reservas}
                                    onClick={(e) =>
                                        scrollToSection("reservas", e)
                                    }
                                    className="im-btn-tonal"
                                >
                                    <span>Reservar mesa</span>
                                    <ArrowRight size={16} />
                                </a>
                            )}
                        </div>
                    </div>
                </section>

                <section
                    className="im-experience"
                    ref={stageRef}
                    onPointerMove={moveScene}
                    onPointerLeave={() => {
                        const stage = stageRef.current;
                        stage?.style.setProperty("--pointer-x", "0deg");
                        stage?.style.setProperty("--pointer-y", "0deg");
                    }}
                    aria-label="Experiencia interactiva de cocina marina"
                >
                    <div
                        className="im-ocean-landscape"
                        aria-hidden="true"
                        style={{
                            backgroundImage:
                                "url('/assets/images/hero-pacific-coast.jpg')",
                        }}
                    />
                    <OceanScene paused={scenePaused} />
                    <div className="im-ocean-wash" aria-hidden="true" />
                    <div className="im-scene-top">
                        <span>01 / EL ORIGEN DEL ANTOJO</span>
                        <div className="im-scene-controls">
                            <button
                                type="button"
                                onClick={() => {
                                    setSceneMotionEnabled(true);
                                    setScenePaused((paused) => !paused);
                                    const stage = stageRef.current;
                                    stage?.style.setProperty(
                                        "--pointer-x",
                                        "0deg",
                                    );
                                    stage?.style.setProperty(
                                        "--pointer-y",
                                        "0deg",
                                    );
                                }}
                                aria-pressed={scenePaused}
                            >
                                {scenePaused
                                    ? "Reanudar escena"
                                    : "Pausar escena"}
                            </button>
                        </div>
                    </div>
                    <span className="im-scene-word" aria-hidden="true">
                        PURO
                        <br />
                        MAR.
                    </span>
                    <div className="im-floating-plate">
                        <div className="im-plate-inner">
                            <img
                                src="/assets/images/hero-ceviche-coastal.png"
                                alt="Ceviche peruano servido en un plato tendido de porcelana, con pescado fresco, cebolla morada, choclo y camote"
                                fetchPriority="high"
                            />
                        </div>
                        <span
                            className="im-water-ripple im-water-ripple-one"
                            aria-hidden="true"
                        />
                        <span
                            className="im-water-ripple im-water-ripple-two"
                            aria-hidden="true"
                        />
                    </div>
                    <div className="im-scene-signature">
                        <img
                            src="/assets/desego-logo.png"
                            alt="Desego Cevichería"
                            width="800"
                            height="300"
                        />
                        <span>Frescura que se siente.</span>
                    </div>
                    <a
                        href={STORE_SECTION_PATHS.carta}
                        onClick={(e) => scrollToSection("carta", e)}
                        className="im-scene-cta"
                    >
                        <span>
                            Descubre
                            <br />
                            la carta.
                        </span>
                        <span className="im-circle-arrow">
                            <ArrowUpRight size={26} />
                        </span>
                    </a>
                    <div className="im-scene-bottom">
                        <span>EL SABOR NO SE EXPLICA. SE PRUEBA.</span>
                        <span>DESEGO CEVICHERÍA · HUAYCÁN, ATE</span>
                    </div>
                </section>

                {/* CATEGORÍAS DESTACADAS & PLATOS POPULARES */}
                <section
                    className="im-highlights"
                    aria-label="Especialidades y destacados"
                >
                    {promotions.length > 0 && (
                        <div className="im-promo-banner">
                            <div>
                                <span className="im-promo-kicker">
                                    <Sparkles size={13} /> Promoción vigente
                                </span>
                                <h3>{promotions[0].name}</h3>
                                <p>
                                    {promotions[0].description ||
                                        `Beneficio especial aplicable desde ${money(promotions[0].min_subtotal)} de consumo.`}
                                </p>
                            </div>
                            <a
                                href={STORE_SECTION_PATHS.carta}
                                onClick={(e) => scrollToSection("carta", e)}
                                className="im-promo-cta"
                            >
                                Aprovechar ahora <ArrowRight size={15} />
                            </a>
                        </div>
                    )}

                    <div className="im-highlights-block">
                        <div className="im-highlights-head">
                            <div>
                                <span className="im-eyebrow">
                                    EXPLORA POR ESPECIALIDAD
                                </span>
                                <h3>Nuestras líneas de cocina marina</h3>
                            </div>
                        </div>
                        <div className="im-specialty-grid">
                            {(catalogCategories.length
                                ? catalogCategories
                                : categories.map((n) => ({
                                      name: n,
                                      description: "",
                                  }))
                            ).map((cat) => {
                                const count = categoryCounts[cat.name] || 0;
                                const isActive =
                                    !onlyFavorites && category === cat.name;
                                return (
                                    <button
                                        key={cat.name}
                                        type="button"
                                        className={`im-specialty-card ${isActive ? "is-active" : ""}`}
                                        onClick={(e) => {
                                            setCategory(cat.name);
                                            setOnlyFavorites(false);
                                            scrollToSection("carta", e);
                                        }}
                                    >
                                        <div className="im-specialty-top">
                                            <span className="im-specialty-count">
                                                {count > 0
                                                    ? `${count} ${count === 1 ? "plato" : "platos"}`
                                                    : "Próximamente"}
                                            </span>
                                            <span className="im-specialty-arrow">
                                                <ArrowUpRight size={15} />
                                            </span>
                                        </div>
                                        <strong>{cat.name}</strong>
                                        {cat.description && (
                                            <p>{cat.description}</p>
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    {popularShowcase.length > 0 && (
                        <div className="im-highlights-block">
                            <div className="im-highlights-head">
                                <div>
                                    <span className="im-eyebrow">
                                        RECOMENDADOS DEL DÍA
                                    </span>
                                    <h3>
                                        Los favoritos de nuestra barra marina
                                    </h3>
                                </div>
                                <a
                                    href={STORE_SECTION_PATHS.carta}
                                    onClick={(e) => scrollToSection("carta", e)}
                                    className="im-link-brand"
                                >
                                    Ver los {products.length} platos{" "}
                                    <ArrowRight size={14} />
                                </a>
                            </div>
                            <div className="im-popular-grid">
                                {popularShowcase.map((dish) => (
                                    <div
                                        key={dish.id}
                                        className="im-popular-card"
                                    >
                                        <button
                                            type="button"
                                            className="im-popular-thumb"
                                            onClick={() =>
                                                setSelectedProduct(dish)
                                            }
                                            aria-label={`Ver ${dish.name}`}
                                        >
                                            <img
                                                src={foodImage(dish)}
                                                alt={dish.name}
                                                loading="lazy"
                                            />
                                        </button>
                                        <div className="im-popular-body">
                                            <button
                                                type="button"
                                                className="im-popular-title"
                                                onClick={() =>
                                                    setSelectedProduct(dish)
                                                }
                                            >
                                                {dish.name}
                                            </button>
                                            <strong className="im-popular-price">
                                                {money(dish.price)}
                                            </strong>
                                        </div>
                                        <button
                                            type="button"
                                            className="im-popular-add"
                                            disabled={dish.can_order === false}
                                            onClick={() => addProduct(dish)}
                                            aria-label={`Agregar ${dish.name}`}
                                        >
                                            <Plus size={16} />
                                        </button>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}
                </section>

                <div className="im-scroll-line">
                    <Plus size={15} />
                    <span>DESLIZA PARA DESCUBRIR</span>
                    <Plus size={15} />
                </div>

                <section className="im-statement" id="esencia" data-reveal>
                    <span className="im-eyebrow">
                        EL MAR ES EL PUNTO DE PARTIDA.
                    </span>
                    <div>
                        <h2>
                            Lo demás es
                            <br />
                            <span>puro instinto.</span>
                        </h2>
                        <p>
                            En DeSego Cevichería preparamos cada plato al
                            momento con el auténtico carácter de la cocina
                            marina peruana en Huaycán, Ate. Ceviches frescos,
                            arroces al wok, frituras doradas y rondas pensadas
                            para compartir en familia o entre amigos.
                        </p>
                        <a
                            href={STORE_SECTION_PATHS.carta}
                            onClick={(e) => scrollToSection("carta", e)}
                            className="im-btn-brand"
                        >
                            <span>Explorar carta digital</span>
                            <ArrowUpRight size={16} />
                        </a>
                    </div>
                    <Waves size={56} strokeWidth={0.9} />
                </section>

                {/* MÓDULO 2: CARTA DIGITAL */}
                <section
                    className="im-menu-section"
                    id="carta"
                    aria-labelledby="menu-title"
                >
                    <div className="im-section-heading" data-reveal>
                        <div>
                            <span className="im-eyebrow">
                                02 / CARTA DIGITAL OFICIAL
                            </span>
                            <h2 id="menu-title">
                                La carta<span>.</span>
                            </h2>
                            <p>
                                El sabor de nuestra costa peruana, preparado al
                                instante.
                            </p>
                        </div>
                        <div className="im-service-choice">
                            <span>Modalidad de atención</span>
                            <div
                                className="im-order-mode"
                                aria-label="Tipo de pedido"
                            >
                                {services.delivery_enabled !== false && (
                                    <button
                                        type="button"
                                        aria-pressed={mode === "Delivery"}
                                        onClick={() => setMode("Delivery")}
                                    >
                                        A domicilio
                                    </button>
                                )}
                                {services.pickup_enabled !== false && (
                                    <button
                                        type="button"
                                        aria-pressed={mode === "Para llevar"}
                                        onClick={() => setMode("Para llevar")}
                                    >
                                        Para recoger
                                    </button>
                                )}
                            </div>
                        </div>
                    </div>

                    <div className="im-menu-tools" ref={menuToolsRef}>
                        <div
                            className="im-categories"
                            role="group"
                            aria-label="Categorías de la carta"
                        >
                            {(["all", ...categories] as string[]).map(
                                (value) => (
                                    <button
                                        key={value}
                                        type="button"
                                        aria-pressed={
                                            !onlyFavorites && category === value
                                        }
                                        onClick={() => {
                                            setOnlyFavorites(false);
                                            setCategory(value);
                                        }}
                                    >
                                        {value === "all"
                                            ? "Toda la carta"
                                            : value}
                                    </button>
                                ),
                            )}
                            <button
                                type="button"
                                aria-pressed={onlyFavorites}
                                onClick={() => setOnlyFavorites(!onlyFavorites)}
                                className="im-fav-filter-btn"
                            >
                                <Heart
                                    size={14}
                                    fill={
                                        onlyFavorites ? "currentColor" : "none"
                                    }
                                />
                                <span>Favoritos ({favorites.length})</span>
                            </button>
                        </div>

                        <div className="im-menu-controls-right">
                            <label className="im-search">
                                <Search size={17} />
                                <input
                                    type="search"
                                    aria-label="Buscar en la carta"
                                    placeholder="Buscar plato, ingrediente o categoría"
                                    value={query}
                                    onChange={(event) =>
                                        setQuery(event.target.value)
                                    }
                                />
                            </label>
                            <select
                                aria-label="Ordenar carta"
                                className="im-sort-select"
                                value={sortBy}
                                onChange={(e) => setSortBy(e.target.value)}
                            >
                                <option value="default">Orden oficial</option>
                                <option value="featured">
                                    Destacados primero
                                </option>
                                <option value="price_asc">Menor precio</option>
                                <option value="price_desc">Mayor precio</option>
                                <option value="rating">Mejor valorados</option>
                            </select>
                        </div>
                    </div>

                    <div
                        className="im-menu-results"
                        role="status"
                        ref={menuResultsRef}
                    >
                        <span>
                            Mostrando <strong>{filteredProducts.length}</strong>{" "}
                            {filteredProducts.length === 1
                                ? "plato disponible"
                                : "platos disponibles"}
                            {category !== "all" && !onlyFavorites
                                ? ` en ${category}`
                                : ""}
                        </span>
                        {hasActiveFilter && (
                            <button
                                type="button"
                                className="im-reset-filters"
                                onClick={() => {
                                    setCategory("all");
                                    setOnlyFavorites(false);
                                    setQuery("");
                                }}
                            >
                                Limpiar filtros ×
                            </button>
                        )}
                    </div>

                    <div className="im-menu-grid">
                        {filteredProducts.map((product) => {
                            const isFav = favorites.includes(
                                Number(product.id),
                            );
                            return (
                                <article
                                    className="im-product"
                                    key={product.id}
                                >
                                    <div className="im-product-media">
                                        <button
                                            type="button"
                                            className="im-product-visual"
                                            onClick={() =>
                                                setSelectedProduct(product)
                                            }
                                            aria-label={`Ver detalles de ${product.name}`}
                                        >
                                            <img
                                                src={foodImage(product)}
                                                alt={product.name}
                                                loading="lazy"
                                                onError={(e) => {
                                                    const img = e.currentTarget;
                                                    if (
                                                        img.dataset
                                                            .fallbackApplied
                                                    ) {
                                                        return;
                                                    }
                                                    img.dataset.fallbackApplied =
                                                        "1";
                                                    img.src =
                                                        "/images/menu/food_ceviche.jpg";
                                                }}
                                            />
                                            <span
                                                className="im-product-explore"
                                                aria-hidden="true"
                                            >
                                                <ArrowUpRight size={18} />
                                            </span>
                                        </button>
                                    </div>

                                    <div className="im-product-info">
                                        <div className="im-product-meta">
                                            <span className="im-product-cat">
                                                {product.category}
                                            </span>
                                            <div className="im-product-badges">
                                                {product.is_new && (
                                                    <span className="im-badge im-badge-new">
                                                        Nuevo
                                                    </span>
                                                )}
                                                <span
                                                    className={`im-badge ${product.can_order === false ? "im-badge-out" : "im-badge-ok"}`}
                                                >
                                                    {product.can_order === false
                                                        ? "Agotado"
                                                        : "Disponible"}
                                                </span>
                                                {(product.review?.count ?? 0) >
                                                    0 && (
                                                    <span className="im-badge-rating">
                                                        ★{" "}
                                                        {Number(
                                                            product.review
                                                                ?.average ?? 0,
                                                        ).toFixed(1)}
                                                    </span>
                                                )}
                                            </div>
                                        </div>

                                        <h3>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setSelectedProduct(product)
                                                }
                                            >
                                                {product.name}
                                            </button>
                                        </h3>

                                        <p className="im-product-desc">
                                            {
                                                formatProductPresentation(
                                                    product,
                                                ).cardDescription
                                            }
                                        </p>

                                        <div className="im-product-footer">
                                            <div className="im-product-price-wrap">
                                                <small>Precio</small>
                                                <strong>
                                                    {money(product.price)}
                                                </strong>
                                            </div>
                                            <div className="im-product-actions">
                                                <button
                                                    type="button"
                                                    className="im-btn-details"
                                                    onClick={() =>
                                                        setSelectedProduct(
                                                            product,
                                                        )
                                                    }
                                                >
                                                    Detalles
                                                </button>
                                                <button
                                                    type="button"
                                                    className="im-add"
                                                    disabled={
                                                        product.can_order ===
                                                        false
                                                    }
                                                    onClick={() =>
                                                        addProduct(product)
                                                    }
                                                    aria-label={
                                                        product.can_order ===
                                                        false
                                                            ? `${product.name}, no disponible`
                                                            : `Agregar ${product.name}`
                                                    }
                                                >
                                                    {product.can_order ===
                                                    false ? (
                                                        <span>Agotado</span>
                                                    ) : (
                                                        <>
                                                            <span>Agregar</span>
                                                            <Plus size={16} />
                                                        </>
                                                    )}
                                                </button>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            className={`im-favorite-action ${isFav ? "is-favorite" : ""}`}
                                            onClick={(event) =>
                                                toggleFavorite(product, event)
                                            }
                                            aria-pressed={isFav}
                                        >
                                            <Heart
                                                size={16}
                                                fill={
                                                    isFav
                                                        ? "currentColor"
                                                        : "none"
                                                }
                                            />
                                            <span>
                                                {isFav
                                                    ? "Quitar de favoritos"
                                                    : "Agregar a favoritos"}
                                            </span>
                                        </button>
                                    </div>
                                </article>
                            );
                        })}
                    </div>

                    {!filteredProducts.length && (
                        <div className="im-empty">
                            <Fish size={36} />
                            <p>
                                {category === "Bebidas" &&
                                !query &&
                                !onlyFavorites
                                    ? "La carta de bebidas se habilitará próximamente con nuestros precios oficiales."
                                    : products.length
                                      ? "No encontramos platos con ese criterio. Prueba otra categoría o término de búsqueda."
                                      : "Nuestra carta estará disponible pronto."}
                            </p>
                            {products.length > 0 && (
                                <button
                                    type="button"
                                    className="im-btn-brand"
                                    onClick={() => {
                                        setQuery("");
                                        setCategory("all");
                                        setOnlyFavorites(false);
                                    }}
                                >
                                    <span>Ver toda la carta</span>
                                    <ArrowRight size={15} />
                                </button>
                            )}
                        </div>
                    )}

                    <div className="im-menu-footnote">
                        <span>
                            ¿Deseas poco ají, sin cebolla o alguna indicación
                            especial? Puedes anotarlo en cada plato o al
                            confirmar tu pedido.
                        </span>
                        <button type="button" onClick={() => setCartOpen(true)}>
                            <span>Ver mi pedido ({cart.count})</span>
                            <ArrowUpRight size={16} />
                        </button>
                    </div>
                </section>

                <section className="im-interlude" data-reveal>
                    <img
                        src="/assets/images/ambience_chef_plating.jpg"
                        alt="El cuidado de nuestra cocina al preparar cada plato"
                        loading="lazy"
                    />
                    <div>
                        <span className="im-eyebrow">
                            MANOS QUE SABEN. SABORES QUE SE QUEDAN.
                        </span>
                        <h2>
                            Sin prisa.
                            <br />
                            Con todo
                            <br />
                            <span>el sabor.</span>
                        </h2>
                        {services.reservations_enabled !== false && (
                            <a
                                className="im-btn-brand"
                                href={STORE_SECTION_PATHS.reservas}
                                onClick={(e) => scrollToSection("reservas", e)}
                            >
                                <span>Reservar una mesa</span>
                                <ArrowUpRight size={17} />
                            </a>
                        )}
                    </div>
                    <span className="im-interlude-number">DESEGO / 03</span>
                </section>

                {/* MÓDULO 7: RESERVAS */}
                {services.reservations_enabled !== false && (
                    <section className="im-reservation" id="reservas">
                        <div className="im-reservation-intro" data-reveal>
                            <span className="im-eyebrow">
                                04 / RESERVA DE MESAS EN SALÓN
                            </span>
                            <h2>
                                Hagamos
                                <br />
                                <span>un plan.</span>
                            </h2>
                            <p>
                                Para celebrar, reencontrarse en familia o
                                disfrutar nuestra carta marina recién salida de
                                cocina. Contamos con 12 mesas en salón listas
                                para recibirte.
                            </p>
                            <div className="im-reservation-facts">
                                <div className="im-fact-row">
                                    <MapPin size={17} />
                                    <span>
                                        {social.address ||
                                            branch?.address ||
                                            "UCV 19, Lote 13, Zona A, Huaycán, Ate"}
                                    </span>
                                </div>
                                <div className="im-fact-row">
                                    <Clock3 size={17} />
                                    <span>
                                        {social.schedule ||
                                            "Lunes a Domingo: 9:00 a. m. – 5:00 p. m."}
                                    </span>
                                </div>
                            </div>
                            <a
                                className="im-contact-wa"
                                href={
                                    social.whatsapp_url ||
                                    "https://wa.me/51922119238"
                                }
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <BrandWhatsapp size={17} />
                                <span>
                                    Consultas por WhatsApp:{" "}
                                    {social.whatsapp_phone || "+51 922 119 238"}
                                </span>
                                <ArrowUpRight size={15} />
                            </a>
                            <img
                                src="/assets/images/ambience_dining_room.jpg"
                                alt="Salón principal de DeSego Cevichería"
                                loading="lazy"
                            />
                        </div>
                        <DeferredMount
                            fallback={
                                <div
                                    className="im-reservation-form-loading"
                                    role="status"
                                    aria-label="Formulario de reservas"
                                    style={{ minHeight: 420 }}
                                />
                            }
                        >
                            <Suspense
                                fallback={
                                    <div
                                        className="im-reservation-form-loading"
                                        role="status"
                                    >
                                        Cargando formulario...
                                    </div>
                                }
                            >
                                <ReservationForm />
                            </Suspense>
                        </DeferredMount>
                    </section>
                )}

                {/* MÓDULO 1 & 6: SECCIÓN DE UBICACIÓN, HORARIOS Y CONTACTO OFICIAL */}
                <section className="im-location-section" id="contacto">
                    <div className="im-location-head">
                        <span className="im-eyebrow">
                            05 / VISÍTANOS EN HUAYCÁN, ATE
                        </span>
                        <h2>
                            Ubicación, horarios y atención directa<span>.</span>
                        </h2>
                        <p>
                            Encuéntranos en el corazón de la Zona A de Huaycán o
                            comunícate por nuestros canales oficiales.
                        </p>
                    </div>

                    <div className="im-location-grid">
                        <div className="im-location-card">
                            <div className="im-location-venue">
                                <span className="im-venue-badge">
                                    Sede Oficial
                                </span>
                                <h3>{social.name || "DeSego Cevichería"}</h3>
                                <p>
                                    <MapPin size={16} />
                                    <span>
                                        {social.address ||
                                            "UCV 19, Lote 13, Zona A, Huaycán, Ate"}{" "}
                                        · Lima, Perú
                                    </span>
                                </p>
                            </div>

                            <div className="im-hours-box">
                                <h4>
                                    <Clock3 size={16} />
                                    <span>Horarios de atención semanal</span>
                                </h4>
                                <div className="im-hours-list">
                                    {(businessHours.length
                                        ? businessHours
                                        : [
                                              {
                                                  day_of_week: 1,
                                                  day_name: "Lunes",
                                                  open_time: "09:00",
                                                  close_time: "17:00",
                                                  is_closed: false,
                                              },
                                              {
                                                  day_of_week: 2,
                                                  day_name: "Martes",
                                                  open_time: "09:00",
                                                  close_time: "17:00",
                                                  is_closed: false,
                                              },
                                              {
                                                  day_of_week: 3,
                                                  day_name: "Miércoles",
                                                  open_time: "09:00",
                                                  close_time: "17:00",
                                                  is_closed: false,
                                              },
                                              {
                                                  day_of_week: 4,
                                                  day_name: "Jueves",
                                                  open_time: "09:00",
                                                  close_time: "17:00",
                                                  is_closed: false,
                                              },
                                              {
                                                  day_of_week: 5,
                                                  day_name: "Viernes",
                                                  open_time: "09:00",
                                                  close_time: "17:00",
                                                  is_closed: false,
                                              },
                                              {
                                                  day_of_week: 6,
                                                  day_name: "Sábado",
                                                  open_time: "09:00",
                                                  close_time: "17:00",
                                                  is_closed: false,
                                              },
                                              {
                                                  day_of_week: 7,
                                                  day_name: "Domingo",
                                                  open_time: "09:00",
                                                  close_time: "17:00",
                                                  is_closed: false,
                                              },
                                          ]
                                    ).map((h) => {
                                        const isToday =
                                            Number(h.day_of_week) === todayIso;
                                        return (
                                            <div
                                                key={h.day_of_week}
                                                className={`im-hour-row ${isToday ? "is-today" : ""}`}
                                            >
                                                <span>
                                                    {h.day_name ||
                                                        BUSINESS_DAY_NAMES[
                                                            Number(
                                                                h.day_of_week,
                                                            ) - 1
                                                        ]}
                                                    {isToday && <em>Hoy</em>}
                                                </span>
                                                <strong
                                                    className={
                                                        h.is_closed
                                                            ? "is-closed"
                                                            : ""
                                                    }
                                                >
                                                    {h.is_closed
                                                        ? "Cerrado"
                                                        : `${String(h.open_time).slice(0, 5)} – ${String(h.close_time).slice(0, 5)}`}
                                                </strong>
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>

                            <div className="im-social-strip">
                                <a
                                    href={
                                        social.whatsapp_url ||
                                        "https://wa.me/51922119238"
                                    }
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="im-social-wa"
                                >
                                    <BrandWhatsapp size={17} />
                                    <span>
                                        WhatsApp{" "}
                                        {social.whatsapp_phone ||
                                            "+51 922 119 238"}
                                    </span>
                                </a>
                                <div className="im-social-links">
                                    {social.facebook && (
                                        <a
                                            href={social.facebook}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            Facebook <ArrowUpRight size={13} />
                                        </a>
                                    )}
                                    {social.instagram && (
                                        <a
                                            href={social.instagram}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            Instagram <ArrowUpRight size={13} />
                                        </a>
                                    )}
                                    {social.tiktok && (
                                        <a
                                            href={social.tiktok}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            TikTok <ArrowUpRight size={13} />
                                        </a>
                                    )}
                                </div>
                            </div>
                        </div>

                        <div className="im-location-map-wrap">
                            <DeferredMount
                                fallback={
                                    <div
                                        className="im-location-map-loading"
                                        role="status"
                                        aria-label="Mapa del restaurante"
                                        style={{ height: 430 }}
                                    />
                                }
                            >
                                <Suspense
                                    fallback={
                                        <div
                                            className="im-location-map-loading"
                                            role="status"
                                        >
                                            Cargando mapa...
                                        </div>
                                    }
                                >
                                    <InteractiveMap
                                        mode="restaurant"
                                        height={430}
                                        restaurantLat={
                                            social.latitude ??
                                            -12.009536180504373
                                        }
                                        restaurantLng={
                                            social.longitude ??
                                            -76.82422937768825
                                        }
                                        restaurantName={
                                            social.name || "DeSego Cevichería"
                                        }
                                        restaurantAddress={
                                            social.address ||
                                            "UCV 19, Lote 13, Zona A, Huaycán, Ate"
                                        }
                                        deliveryZones={
                                            catalog?.delivery_zones || []
                                        }
                                    />
                                </Suspense>
                            </DeferredMount>
                        </div>
                    </div>
                </section>
            </main>

            <footer className="im-footer">
                <div className="im-footer-top">
                    <div>
                        <span className="im-eyebrow">
                            EL MAR NOS VUELVE A ENCONTRAR.
                        </span>
                        <a
                            href={STORE_SECTION_PATHS.carta}
                            onClick={(e) => scrollToSection("carta", e)}
                            className="im-footer-cta"
                        >
                            <span>¿Repetimos?</span>
                            <ArrowUpRight />
                        </a>
                    </div>
                    <div className="im-footer-quick-actions">
                        <a
                            href="/descargas/desego.apk"
                            download
                            className="im-btn-brand"
                        >
                            <span>Descargar nuestro aplicativo Android</span>
                            <ArrowRight size={16} />
                        </a>
                        <a
                            href={STORE_SECTION_PATHS.carta}
                            onClick={(e) => scrollToSection("carta", e)}
                            className="im-btn-brand"
                        >
                            <span>Ver carta digital</span>
                            <ArrowUpRight size={16} />
                        </a>
                        <a
                            href={
                                social.whatsapp_url ||
                                "https://wa.me/51922119238"
                            }
                            target="_blank"
                            rel="noopener noreferrer"
                            className="im-footer-wa-pill"
                        >
                            <BrandWhatsapp size={16} />
                            <span>
                                {social.whatsapp_phone || "+51 922 119 238"}
                            </span>
                        </a>
                    </div>
                </div>

                <div className="im-footer-meta-bar">
                    <div className="im-footer-address">
                        <strong>{social.name || "DeSego Cevichería"}</strong>
                        <span>
                            {social.address ||
                                "UCV 19, Lote 13, Zona A, Huaycán, Ate"}{" "}
                            ·{" "}
                            {social.schedule ||
                                "Lunes a Domingo: 9:00 a. m. – 5:00 p. m."}
                        </span>
                    </div>
                    <div className="im-footer-socials">
                        <a
                            href={
                                social.facebook ||
                                "https://facebook.com/desegocevicheria"
                            }
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Facebook
                        </a>
                        <a
                            href={
                                social.instagram ||
                                "https://instagram.com/desegocevicheria"
                            }
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Instagram
                        </a>
                        <a
                            href={
                                social.tiktok ||
                                "https://www.tiktok.com/@desegocevicheria/"
                            }
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            TikTok
                        </a>
                    </div>
                </div>

                <span className="im-footer-word" aria-hidden="true">
                    DESEGO®
                </span>

                <div className="im-footer-bottom">
                    <span>
                        © {new Date().getFullYear()} DESEGO CEVICHERÍA · COCINA
                        MARINA PERUANA · HUAYCÁN, ATE, LIMA
                    </span>
                    <div className="im-footer-nav-links">
                        <Link
                            href={showCustomerAccess ? accountHref : "/admin"}
                        >
                            {showCustomerAccess
                                ? "Mi cuenta"
                                : "Panel Administrativo"}{" "}
                            <ArrowUpRight size={13} />
                        </Link>
                        <a
                            href={STORE_SECTION_PATHS.carta}
                            onClick={(e) => scrollToSection("carta", e)}
                        >
                            La carta <ArrowUpRight size={13} />
                        </a>
                        <a
                            href={STORE_SECTION_PATHS.contacto}
                            onClick={(e) => scrollToSection("contacto", e)}
                        >
                            Ubicación <ArrowUpRight size={13} />
                        </a>
                        <a
                            href={STORE_SECTION_PATHS.inicio}
                            onClick={(e) => scrollToSection("inicio", e)}
                        >
                            Volver arriba ↑
                        </a>
                    </div>
                </div>
            </footer>

            <Checkout
                open={cartOpen}
                close={() => setCartOpen(false)}
                cart={cart}
                mode={mode}
                setMode={setMode}
                fee={fee}
                accountUser={accountUser}
                lastOrder={lastOrder}
                deliveryZones={catalog?.delivery_zones || []}
                social={social}
                branch={branch}
                customerProfile={customerProfile}
                customerAddresses={customerAddresses}
                paymentMethods={paymentMethods}
                services={services}
            />

            {/* MÓDULO 3: DETALLE COMPLETO DEL PRODUCTO */}
            <dialog
                ref={detailDialog}
                className="im-detail-dialog"
                onCancel={() => setSelectedProduct(null)}
                onClose={() => setSelectedProduct(null)}
            >
                {selectedProduct && (
                    <div className="im-detail-layout">
                        <button
                            type="button"
                            className="im-dialog-close"
                            onClick={() => setSelectedProduct(null)}
                            aria-label="Cerrar detalle"
                        >
                            <X size={18} />
                        </button>

                        <div className="im-detail-media">
                            <div className="im-detail-main-photo">
                                <img
                                    src={
                                        activeGalleryImg ||
                                        foodImage(selectedProduct)
                                    }
                                    alt={selectedProduct.name}
                                />
                            </div>
                            {detailGallery.length > 1 && (
                                <div className="im-detail-thumbs">
                                    {detailGallery.map((gUrl, idx) => (
                                        <button
                                            key={idx}
                                            type="button"
                                            aria-label={`Ver imagen ${idx + 1} de ${selectedProduct.name}`}
                                            className={`im-detail-thumb ${activeGalleryImg === gUrl ? "is-active" : ""}`}
                                            onClick={() =>
                                                setActiveGalleryImg(gUrl)
                                            }
                                        >
                                            <img src={gUrl} alt="" />
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>

                        <div className="im-detail-body">
                            <div className="im-detail-top-meta">
                                <span className="im-eyebrow">
                                    {selectedProduct.category}
                                </span>
                                <span
                                    className={`im-badge ${selectedProduct.can_order === false ? "im-badge-out" : "im-badge-ok"}`}
                                >
                                    {selectedProduct.can_order === false
                                        ? "No disponible"
                                        : "Disponible hoy"}
                                </span>
                            </div>

                            <h2>{selectedProduct.name}</h2>

                            {(() => {
                                const detailPresentation =
                                    formatProductPresentation(selectedProduct);
                                return (
                                    <>
                                        <p className="im-detail-desc">
                                            {
                                                detailPresentation.detailDescription
                                            }
                                        </p>

                                        {(detailPresentation.includedList
                                            .length > 0 ||
                                            detailPresentation.includedNote) && (
                                            <div className="im-detail-combo-box">
                                                <span className="im-detail-combo-title">
                                                    Incluye en este plato
                                                </span>
                                                {detailPresentation.includedList
                                                    .length > 0 ? (
                                                    <ul className="im-detail-combo-list">
                                                        {detailPresentation.includedList.map(
                                                            (item, idx) => (
                                                                <li
                                                                    key={idx}
                                                                    className="im-detail-combo-chip"
                                                                >
                                                                    <Check
                                                                        size={
                                                                            13
                                                                        }
                                                                    />
                                                                    <span>
                                                                        {item}
                                                                    </span>
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                ) : (
                                                    <p className="im-detail-combo-note">
                                                        {
                                                            detailPresentation.includedNote
                                                        }
                                                    </p>
                                                )}
                                            </div>
                                        )}
                                    </>
                                );
                            })()}

                            {selectedProduct.allergens && (
                                <p className="im-allergens">
                                    Alérgenos: {selectedProduct.allergens}
                                </p>
                            )}

                            {(selectedProduct.option_groups || []).length >
                                0 && (
                                <div className="im-detail-options">
                                    {(selectedProduct.option_groups ?? []).map(
                                        (grp) => (
                                            <div
                                                key={grp.id}
                                                className="im-option-group"
                                            >
                                                <div className="im-option-group-head">
                                                    <span>{grp.name}</span>
                                                    <small>
                                                        {grp.is_required
                                                            ? "Obligatorio"
                                                            : "Opcional"}
                                                    </small>
                                                </div>
                                                <div className="im-option-list">
                                                    {(grp.options || []).map(
                                                        (opt) => {
                                                            const checked =
                                                                detailOptions.includes(
                                                                    Number(
                                                                        opt.id,
                                                                    ),
                                                                );
                                                            return (
                                                                <label
                                                                    key={opt.id}
                                                                    className={`im-option-item ${checked ? "is-checked" : ""}`}
                                                                >
                                                                    <span>
                                                                        <input
                                                                            type={
                                                                                Number(
                                                                                    grp.max_selections ||
                                                                                        1,
                                                                                ) ===
                                                                                1
                                                                                    ? "radio"
                                                                                    : "checkbox"
                                                                            }
                                                                            name={`grp-${grp.id}`}
                                                                            checked={
                                                                                checked
                                                                            }
                                                                            onChange={() =>
                                                                                toggleDetailOption(
                                                                                    grp,
                                                                                    opt.id,
                                                                                )
                                                                            }
                                                                        />
                                                                        {
                                                                            opt.name
                                                                        }
                                                                    </span>
                                                                    <strong>
                                                                        {Number(
                                                                            opt.price_delta,
                                                                        ) > 0
                                                                            ? `+ ${money(opt.price_delta)}`
                                                                            : "Incluido"}
                                                                    </strong>
                                                                </label>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                            </div>
                                        ),
                                    )}
                                </div>
                            )}

                            <div className="im-detail-customize">
                                <div className="im-detail-qty-row">
                                    <span>Cantidad</span>
                                    <div className="im-qty-stepper">
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setDetailQty((q) =>
                                                    Math.max(1, q - 1),
                                                )
                                            }
                                            aria-label="Reducir cantidad"
                                        >
                                            <Minus size={14} />
                                        </button>
                                        <strong>{detailQty}</strong>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setDetailQty((q) =>
                                                    Math.min(20, q + 1),
                                                )
                                            }
                                            aria-label="Aumentar cantidad"
                                        >
                                            <Plus size={14} />
                                        </button>
                                    </div>
                                </div>

                                <label className="im-detail-note-label">
                                    <span>
                                        Observaciones para cocina (opcional)
                                    </span>
                                    <input
                                        type="text"
                                        maxLength={160}
                                        className="focus:outline-none focus:ring-0"
                                        placeholder="Ej. Sin culantro, poco ají, limón aparte..."
                                        value={detailNotes}
                                        onChange={(e) =>
                                            setDetailNotes(e.target.value)
                                        }
                                    />
                                </label>
                            </div>

                            <div className="im-detail-cta-bar">
                                <div className="im-detail-total-box">
                                    <small>Subtotal</small>
                                    <strong>
                                        {money(detailUnitPrice * detailQty)}
                                    </strong>
                                </div>
                                <button
                                    type="button"
                                    className="im-btn-brand"
                                    disabled={
                                        selectedProduct.can_order === false ||
                                        (
                                            selectedProduct.option_groups || []
                                        ).some(
                                            (group) =>
                                                group.is_required &&
                                                !group.options?.some((option) =>
                                                    detailOptions.includes(
                                                        Number(option.id),
                                                    ),
                                                ),
                                        )
                                    }
                                    onClick={() => {
                                        addProduct(
                                            selectedProduct,
                                            detailQty,
                                            detailOptions,
                                            detailNotes,
                                        );
                                        setSelectedProduct(null);
                                    }}
                                >
                                    <span>
                                        {selectedProduct.can_order === false
                                            ? "No disponible"
                                            : "Agregar a mi pedido"}
                                    </span>
                                    <Plus size={17} />
                                </button>
                            </div>

                            {/* RESEÑAS APROBADAS DEL PLATO */}

                            {/* PLATOS RELACIONADOS */}
                            {relatedProducts.length > 0 && (
                                <div className="im-detail-section">
                                    <h4>También te puede provocar</h4>
                                    <div className="im-related-grid">
                                        {relatedProducts.map((rel) => (
                                            <button
                                                key={rel.id}
                                                type="button"
                                                className="im-related-card"
                                                onClick={() =>
                                                    setSelectedProduct(rel)
                                                }
                                            >
                                                <img
                                                    src={foodImage(rel)}
                                                    alt={rel.name}
                                                />
                                                <span>{rel.name}</span>
                                                <strong>
                                                    {money(rel.price)}
                                                </strong>
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                )}
            </dialog>

            <div className={`im-toast ${toast ? "visible" : ""}`} role="status">
                <Check size={17} />
                <span>{toast}</span>
                <button
                    type="button"
                    onClick={() => {
                        setToast("");
                        setCartOpen(true);
                    }}
                >
                    Ver pedido <ArrowRight size={15} />
                </button>
            </div>

            <ChatBot />
        </div>
    );
}
