import React, { useEffect, useMemo, useRef, useState } from "react";
import type {
    AccountConfirmation,
    AccountOrder,
    AccountPageProps,
    AccountReservation,
} from "../../Components/Restaurant/accountTypes";
import { Head, Link, router, useForm, usePage } from "@inertiajs/react";
import {
    ArrowUpRight,
    ArrowRight,
    LogOut,
    MapPin,
    ShoppingBag,
    CalendarDays,
    UserRound,
    Trash2,
    RefreshCw,
    Plus,
    Heart,
    MessagesSquare,
    FileText,
    ShieldCheck,
    Check,
    Award,
    Sparkles,
    Truck,
    Receipt,
    Gift,
    Star,
    CircleHelp,
    Send,
    Copy,
    Mail,
} from "../../Components/Restaurant/Icons";
import {
    Pencil,
    Search,
    ChevronRight,
    Menu,
    X,
    UtensilsCrossed,
    CreditCard,
    Wallet,
} from "lucide-react";
import {
    ErrorList,
    foodImage,
    money,
} from "../../Components/Restaurant/ShopParts";
import InteractiveMap from "../../Components/Restaurant/InteractiveMap";
import "../../../css/restaurant.css";
import "../../../css/restaurant-mobile.css";
import "../../../css/restaurant-account.css";

const ACCOUNT_SECTIONS = [
    ["orders", "Mis pedidos", ShoppingBag, "Historial y seguimiento"],
    ["loyalty", "Club DeSego", Award, "Puntos y recompensas"],
    ["reservations", "Mis reservas", CalendarDays, "Reserva de mesa"],
    ["addresses", "Mis direcciones", MapPin, "Direcciones para delivery"],
    ["payments", "Métodos de pago", CreditCard, "Formas de pago"],
    ["favorites", "Favoritos", Heart, "Tus platos guardados"],
    ["reviews", "Mis reseñas", Star, "Opiniones sobre tus pedidos"],
    ["support", "Ayuda y soporte", CircleHelp, "Estamos para ayudarte"],
    ["profile", "Mi perfil", UserRound, "Datos y seguridad"],
] as const;

const MOBILE_PRIMARY_TABS = [
    ["orders", "Pedidos", ShoppingBag],
    ["reservations", "Reservas", CalendarDays],
    ["profile", "Perfil", UserRound],
] as const;

const RESERVATION_STATUS_LABELS: Record<string, string> = {
    CONFIRMED: "Confirmada",
    Confirmada: "Confirmada",
    Pendiente: "Pendiente",
    Solicitada: "Solicitada",
    PENDING_PAYMENT: "Pendiente de pago",
    CHECKED_IN: "Check-in en salón",
    IN_SERVICE: "En mesa",
    Sentada: "En mesa",
    COMPLETED: "Completada",
    Completada: "Completada",
    CANCELLED: "Cancelada",
    Cancelada: "Cancelada",
    NO_SHOW: "No asistió",
    EXPIRED: "Expirada",
};

const ORDER_STEPS_DELIVERY = [
    "Pendiente",
    "Preparando",
    "Listo",
    "En reparto",
    "Entregado",
];
const ORDER_STEPS_LOCAL = ["Pendiente", "Preparando", "Listo", "Entregado"];

export default function Account({ account }: AccountPageProps) {
    const { flash, auth } = usePage<AccountPageProps>().props;
    const [tab, setTab] = useState<string>(() => {
        if (typeof window === "undefined") {
            return "orders";
        }
        const fromUrl = new URLSearchParams(window.location.search)
            .get("seccion")
            ?.trim();
        return ACCOUNT_SECTIONS.some(([k]) => k === fromUrl)
            ? (fromUrl as string)
            : "orders";
    });
    const [navigationOpen, setNavigationOpen] = useState(false);
    const mobileMenuRef = useRef<HTMLDialogElement>(null);
    const pillRefs = useRef<Record<string, HTMLButtonElement | null>>({});
    const appNavScrollRef = useRef<HTMLDivElement>(null);
    const [accountConfirmation, setAccountConfirmation] =
        useState<AccountConfirmation | null>(null);
    const accountConfirmationDialogRef = useRef<HTMLDialogElement>(null);
    const currentSection = ACCOUNT_SECTIONS.find(([key]) => key === tab);

    const selectSection = (key: string): void => {
        setTab(key);
        setNavigationOpen(false);
        if (window.matchMedia("(max-width: 768px)").matches) {
            requestAnimationFrame(() => {
                document
                    .getElementById("account-content")
                    ?.scrollIntoView({ behavior: "smooth", block: "start" });
            });
        }
    };

    useEffect(() => {
        const el = pillRefs.current[tab];
        if (el) {
            el.scrollIntoView({
                behavior: "smooth",
                block: "nearest",
                inline: "center",
            });
        }
    }, [tab]);

    useEffect(() => {
        const dialog = mobileMenuRef.current;
        if (!navigationOpen) {
            dialog?.close();
            return;
        }

        dialog?.showModal();
        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = "hidden";
        const desktopMedia = window.matchMedia("(min-width: 769px)");
        const closeOnDesktop = () => {
            if (desktopMedia.matches) {
                setNavigationOpen(false);
            }
        };
        desktopMedia.addEventListener("change", closeOnDesktop);

        return () => {
            document.body.style.overflow = previousOverflow;
            desktopMedia.removeEventListener("change", closeOnDesktop);
        };
    }, [navigationOpen]);

    useEffect(() => {
        const dialog = accountConfirmationDialogRef.current;
        if (!dialog) {
            return;
        }

        if (accountConfirmation && !dialog.open) {
            dialog.showModal();
        } else if (!accountConfirmation && dialog.open) {
            dialog.close();
        }
    }, [accountConfirmation]);

    const cancelOrderForm = useForm({});

    const requestAccountConfirmation = (
        confirmation: Omit<AccountConfirmation, "type">,
    ): void => {
        setAccountConfirmation({
            type: "action",
            tone: "danger",
            ...confirmation,
        });
    };

    const closeAccountConfirmation = () => {
        if (!cancelOrderForm.processing) {
            setAccountConfirmation(null);
        }
    };

    const confirmAccountAction = () => {
        if (!accountConfirmation || cancelOrderForm.processing) {
            return;
        }

        if (accountConfirmation.type === "cancel-order") {
            cancelOrderForm.post(
                `/cuenta/pedidos/${accountConfirmation.orderId}/cancelar`,
                {
                    preserveScroll: true,
                    onSuccess: () => setAccountConfirmation(null),
                },
            );
            return;
        }

        const { onConfirm } = accountConfirmation;
        setAccountConfirmation(null);
        onConfirm?.();
    };

    // Order Filters
    const [orderStatusFilter, setOrderStatusFilter] = useState("all");
    const [orderTypeFilter, setOrderTypeFilter] = useState("all");
    const [orderSearch, setOrderSearch] = useState("");

    // Reschedule Reservation Modal
    const [rescheduleModal, setRescheduleModal] =
        useState<AccountReservation | null>(null);
    const rescheduleForm = useForm({
        date: "",
        time: "13:00",
        people: 2,
        notes: "",
    });

    // Modify Pending Order Modal (synced with desego-app)
    const [modifyOrderModal, setModifyOrderModal] =
        useState<AccountOrder | null>(null);
    const modifyOrderForm = useForm({
        notes: "",
        recipient_phone: "",
        address_line: "",
        district: "Ate",
    });

    const openModifyOrder = (order: AccountOrder): void => {
        modifyOrderForm.clearErrors();
        modifyOrderForm.setData({
            notes: order.notes || "",
            recipient_phone:
                order.delivery?.recipient_phone ||
                (account.customer.phone || "").replace(/\D/g, "").slice(0, 9),
            address_line: order.delivery?.address_line || "",
            district: order.delivery?.zone || "Ate",
        });
        setModifyOrderModal(order);
    };

    const submitModifyOrder = (e: React.FormEvent<HTMLFormElement>): void => {
        e.preventDefault();
        if (!modifyOrderModal) {
            return;
        }
        modifyOrderForm.post(
            `/cuenta/pedidos/${modifyOrderModal.id}/modificar`,
            {
                preserveScroll: true,
                onSuccess: () => setModifyOrderModal(null),
            },
        );
    };

    // Profile Form
    const profile = useForm<{
        name: string;
        phone: string;
        document_type: string;
        document_number: string;
        birth_date: string;
        canal_contacto_preferido: string;
        avatar: File | null;
    }>({
        name: account.customer.full_name || "",
        phone: (account.customer.phone || "").replace(/\D/g, "").slice(0, 9),
        document_type:
            account.customer.document_type &&
            account.customer.document_type !== "SIN_DOCUMENTO"
                ? account.customer.document_type
                : "DNI",
        document_number: account.customer.document_number || "",
        birth_date: account.customer.birth_date
            ? account.customer.birth_date.substring(0, 10)
            : "",
        canal_contacto_preferido:
            account.customer.canal_contacto_preferido || "web",
        avatar: null,
    });
    const [docLookupBusy, setDocLookupBusy] = useState(false);
    const [docLookupNotice, setDocLookupNotice] = useState<string | null>(null);

    const lookupCustomerDocument = async (): Promise<void> => {
        const docType = profile.data.document_type;
        const docNum = profile.data.document_number.trim();
        if (
            docLookupBusy ||
            (docType === "DNI" && docNum.length !== 8) ||
            (docType === "RUC" && docNum.length !== 11)
        ) {
            return;
        }
        setDocLookupBusy(true);
        setDocLookupNotice(null);
        try {
            const response = await fetch(
                `/consulta-documento?type=${encodeURIComponent(docType)}&number=${encodeURIComponent(docNum)}`,
                { headers: { Accept: "application/json" } },
            );
            const result = await response.json();
            if (!response.ok || !result?.name) {
                throw new Error(
                    result?.message ||
                        "No se encontró información para este documento.",
                );
            }
            profile.setData("name", String(result.name));
            setDocLookupNotice(`Datos verificados: ${result.name}`);
        } catch (cause) {
            setDocLookupNotice(
                cause instanceof Error
                    ? cause.message
                    : "No se pudo consultar el documento.",
            );
        } finally {
            setDocLookupBusy(false);
        }
    };
    const [profileAvatarPreview, setProfileAvatarPreview] = useState<
        string | null
    >(null);
    const activeAvatarUrl =
        profileAvatarPreview || account.customer.avatar_url || null;

    const [paymentStarting, setPaymentStarting] = useState<number | null>(null);
    const [paymentError, setPaymentError] = useState<{
        orderId: number;
        message: string;
    } | null>(null);

    const startOnlinePayment = async (orderId: number): Promise<void> => {
        if (paymentStarting !== null) {
            return;
        }
        setPaymentStarting(orderId);
        setPaymentError(null);
        try {
            const response = await fetch(`/cuenta/pedidos/${orderId}/pagar`, {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "X-CSRF-TOKEN":
                        document.querySelector<HTMLMetaElement>(
                            'meta[name="csrf-token"]',
                        )?.content || "",
                },
            });
            const result = await response.json();
            if (!response.ok || !result.checkout_url) {
                throw new Error(
                    result.message ||
                        "No pudimos iniciar el pago. Inténtalo nuevamente.",
                );
            }
            window.location.assign(result.checkout_url);
        } catch (cause) {
            setPaymentError({
                orderId,
                message:
                    cause instanceof Error
                        ? cause.message
                        : "No se pudo iniciar el pago.",
            });
        } finally {
            setPaymentStarting(null);
        }
    };

    // Preferences Form
    const preferencesForm = useForm({
        desktop_notifications:
            account.preferences?.desktop_notifications ?? true,
        sound_notifications: account.preferences?.sound_notifications ?? false,
        order_emails: account.preferences?.order_emails ?? true,
        promo_emails: account.preferences?.promo_emails ?? true,
        preferred_payment:
            account.preferences?.preferred_payment === "Efectivo"
                ? "Pago en efectivo"
                : account.preferences?.preferred_payment || "Pago en efectivo",
    });

    // Password Form
    const passwordForm = useForm({
        current_password: "",
        password: "",
        password_confirmation: "",
    });

    // Address Form
    const address = useForm<{
        id: string | number;
        label: string;
        address_line: string;
        district: string;
        reference: string;
        phone: string;
        latitude: string | number;
        longitude: string | number;
        is_default: boolean;
    }>({
        id: "",
        label: "Casa",
        address_line: "",
        district: "Ate",
        reference: "",
        phone: (account.customer.phone || "").replace(/\D/g, "").slice(0, 9),
        latitude: "",
        longitude: "",
        is_default: false,
    });

    // Payment Method Form
    const paymentMethodForm = useForm<{
        id: string | number;
        type: string;
        label: string;
        holder_name: string;
        phone: string;
        brand: string;
        last4: string;
        expiry: string;
        change_amount: string;
        notes: string;
        is_default: boolean;
    }>({
        id: "",
        type: "cash",
        label: "Pago en efectivo",
        holder_name: "",
        phone: "",
        brand: "Visa",
        last4: "",
        expiry: "",
        change_amount: "100",
        notes: "",
        is_default: true,
    });

    // Loyalty, Reviews, Support & Email Verification State
    const redeemForm = useForm<{ reward_id: number }>({ reward_id: 0 });
    const deliveredOrdersForReview = useMemo(
        () =>
            (account.orders || []).filter((o) =>
                ["Listo", "Entregado"].includes(o.status),
            ),
        [account.orders],
    );
    const reviewForm = useForm<{
        order_id: number;
        product_id: number;
        rating: number;
        comment: string;
    }>({
        order_id: deliveredOrdersForReview[0]?.id || 0,
        product_id: deliveredOrdersForReview[0]?.items?.[0]?.product_id || 0,
        rating: 5,
        comment: "",
    });
    const supportForm = useForm({
        subject: "",
        category: "orders",
        priority: "normal",
        message: "",
    });
    const [supportReplyDrafts, setSupportReplyDrafts] = useState<
        Record<number, string>
    >({});
    const [replyingTicketId, setReplyingTicketId] = useState<number | null>(
        null,
    );
    const [favoriteBusyId, setFavoriteBusyId] = useState<number | null>(null);
    const [copiedCouponCode, setCopiedCouponCode] = useState<string | null>(
        null,
    );
    const [verificationCodeSent, setVerificationCodeSent] = useState(false);
    const [verificationNotice, setVerificationNotice] = useState<string | null>(
        null,
    );
    const [verificationSending, setVerificationSending] = useState(false);
    const verifyCodeForm = useForm({
        channel: "email",
        code: "",
    });

    const sendEmailVerificationCode = async (): Promise<void> => {
        if (verificationSending) {
            return;
        }
        setVerificationSending(true);
        setVerificationNotice(null);
        try {
            const csrfToken =
                document.querySelector<HTMLMetaElement>(
                    'meta[name="csrf-token"]',
                )?.content || "";
            const response = await fetch("/cuenta/verificacion/enviar", {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                },
                body: JSON.stringify({ channel: "email" }),
            });
            const result = await response.json();
            if (!response.ok) {
                throw new Error(
                    result?.message || "No se pudo enviar el código.",
                );
            }
            setVerificationCodeSent(true);
            setVerificationNotice(
                result?.dev_code
                    ? `${result.message || "Código enviado."} (Código de prueba: ${result.dev_code})`
                    : result?.message || "Código enviado a tu correo.",
            );
        } catch (cause) {
            setVerificationNotice(
                cause instanceof Error
                    ? cause.message
                    : "No se pudo enviar el código de verificación.",
            );
        } finally {
            setVerificationSending(false);
        }
    };

    const toggleAccountFavorite = async (productId: number): Promise<void> => {
        if (favoriteBusyId !== null) {
            return;
        }
        setFavoriteBusyId(productId);
        try {
            const csrfToken =
                document.querySelector<HTMLMetaElement>(
                    'meta[name="csrf-token"]',
                )?.content || "";
            const response = await fetch(`/cuenta/favoritos/${productId}`, {
                method: "PUT",
                headers: {
                    Accept: "application/json",
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                },
                body: JSON.stringify({ favorited: false }),
            });
            const data = await response.json().catch(() => null);
            if (Array.isArray(data?.favorite_ids)) {
                try {
                    localStorage.setItem(
                        "desego.favorites.v1",
                        JSON.stringify(data.favorite_ids),
                    );
                } catch {}
            }
            router.reload({ only: ["account"] });
        } finally {
            setFavoriteBusyId(null);
        }
    };

    // Deactivate & Delete Account Forms
    const [showDeactivate, setShowDeactivate] = useState(false);
    const deactivateForm = useForm({
        password: "",
    });
    const [showDeleteAccount, setShowDeleteAccount] = useState(false);
    const deleteAccountForm = useForm({
        password: "",
        confirmation: "",
    });

    const isStaff = Boolean(
        auth?.user && auth.user.role_code && auth.user.role_code !== "customer",
    );

    const activeOrdersCount = useMemo(
        () =>
            (account.orders || []).filter((o) =>
                [
                    "Pendiente",
                    "Preparando",
                    "Listo",
                    "En reparto",
                    "En camino",
                ].includes(o.status),
            ).length,
        [account.orders],
    );

    const activeReservationsCount = useMemo(
        () => Number(account.stats?.active_reservations ?? 0),
        [account.stats?.active_reservations],
    );

    const getSectionBadge = (key: string): string | null => {
        switch (key) {
            case "orders":
                return activeOrdersCount > 0
                    ? `${activeOrdersCount} en curso`
                    : account.orders?.length
                      ? `${account.orders.length}`
                      : null;
            case "loyalty":
                return `${account.loyalty?.points_balance ?? 0} pts`;
            case "reservations":
                return activeReservationsCount > 0
                    ? `${activeReservationsCount} activa${activeReservationsCount > 1 ? "s" : ""}`
                    : account.reservations?.length
                      ? `${account.reservations.length}`
                      : null;
            case "addresses":
                return account.addresses?.length
                    ? `${account.addresses.length}`
                    : null;
            case "payments":
                return account.payment_methods?.length
                    ? `${account.payment_methods.length}`
                    : null;
            case "favorites":
                return account.favorites?.length
                    ? `${account.favorites.length}`
                    : null;
            case "reviews":
                return account.reviews?.length
                    ? `${account.reviews.length}`
                    : null;
            case "support": {
                const openCount = (account.tickets || []).filter(
                    (t) => !["Cerrado", "Resuelto"].includes(t.status),
                ).length;
                return openCount > 0
                    ? `${openCount} abierto${openCount > 1 ? "s" : ""}`
                    : account.tickets?.length
                      ? `${account.tickets.length}`
                      : null;
            }

            default:
                return null;
        }
    };

    const lastAccountSyncRef = useRef(0);

    useEffect(() => {
        const ids = Array.isArray(account.favorite_ids)
            ? account.favorite_ids
            : (account.favorites || []).map((f) => Number(f.id));
        try {
            localStorage.setItem("desego.favorites.v1", JSON.stringify(ids));
        } catch {}
    }, [account.favorite_ids, account.favorites]);

    useEffect(() => {
        if (!profile.isDirty) {
            profile.setData({
                name: account.customer.full_name || "",
                phone: (account.customer.phone || "")
                    .replace(/\D/g, "")
                    .slice(0, 9),
                document_type:
                    account.customer.document_type &&
                    account.customer.document_type !== "SIN_DOCUMENTO"
                        ? account.customer.document_type
                        : "DNI",
                document_number: account.customer.document_number || "",
                birth_date: account.customer.birth_date
                    ? account.customer.birth_date.substring(0, 10)
                    : "",
                canal_contacto_preferido:
                    account.customer.canal_contacto_preferido || "web",
                avatar: null,
            });
        }
    }, [
        account.customer.full_name,
        account.customer.phone,
        account.customer.document_type,
        account.customer.document_number,
        account.customer.birth_date,
        account.customer.canal_contacto_preferido,
        profile.isDirty,
        profile,
    ]);

    useEffect(() => {
        const syncAccount = () => {
            if (
                document.visibilityState !== "visible" ||
                rescheduleModal !== null ||
                modifyOrderModal !== null ||
                accountConfirmation !== null
            ) {
                return;
            }
            const now = Date.now();
            if (now - lastAccountSyncRef.current < 5000) {
                return;
            }
            lastAccountSyncRef.current = now;
            router.reload({ only: ["account"] });
        };

        window.addEventListener("focus", syncAccount);
        document.addEventListener("visibilitychange", syncAccount);
        const intervalMs = 15000;
        const timer = setInterval(syncAccount, intervalMs);

        return () => {
            window.removeEventListener("focus", syncAccount);
            document.removeEventListener("visibilitychange", syncAccount);
            clearInterval(timer);
        };
    }, [rescheduleModal, modifyOrderModal, accountConfirmation]);

    const filteredOrders = useMemo(() => {
        const q = orderSearch.trim().toLowerCase();
        return (account.orders || []).filter((o) => {
            if (
                orderStatusFilter === "active" &&
                ![
                    "Pendiente",
                    "Preparando",
                    "Listo",
                    "En reparto",
                    "En camino",
                ].includes(o.status)
            ) {
                return false;
            }
            if (orderStatusFilter === "delivered" && o.status !== "Entregado") {
                return false;
            }
            if (orderStatusFilter === "cancelled" && o.status !== "Cancelado") {
                return false;
            }
            if (orderTypeFilter !== "all" && o.order_type !== orderTypeFilter) {
                return false;
            }
            if (!q) {
                return true;
            }
            const itemsText = (o.items || [])
                .map((i) => i.product_name)
                .join(" ");
            return `${o.order_number} ${itemsText} ${o.status}`
                .toLowerCase()
                .includes(q);
        });
    }, [account.orders, orderStatusFilter, orderTypeFilter, orderSearch]);

    const reorder = (order: AccountOrder): void => {
        localStorage.setItem(
            "desego.cart.v1",
            JSON.stringify(
                order.items.map((item) => ({
                    id: item.product_id,
                    quantity: Math.min(20, item.quantity),
                    notes: item.notes || "",
                })),
            ),
        );
        localStorage.setItem("desego.open_cart", "1");
        router.visit("/carta");
    };

    const quickOrderProduct = (productId: number): void => {
        localStorage.setItem("desego.reorder_product", String(productId));
        router.visit("/carta");
    };

    const openReschedule = (resItem: AccountReservation): void => {
        const dt = new Date(
            resItem.reservation_at.replace(" ", "T") +
                (resItem.reservation_at.endsWith("Z") ? "" : "Z"),
        );
        const dateStr = new Intl.DateTimeFormat("en-CA", {
            timeZone: "America/Lima",
            year: "numeric",
            month: "2-digit",
            day: "2-digit",
        }).format(dt);
        const timeStr = new Intl.DateTimeFormat("en-GB", {
            timeZone: "America/Lima",
            hour: "2-digit",
            minute: "2-digit",
            hour12: false,
        }).format(dt);

        rescheduleForm.setData({
            date: dateStr,
            time: timeStr,
            people: resItem.guest_count || 2,
            notes: resItem.notes || "",
        });
        setRescheduleModal(resItem);
    };

    const submitReschedule = (e: React.FormEvent<HTMLFormElement>): void => {
        e.preventDefault();
        if (!rescheduleModal) {
            return;
        }
        rescheduleForm.post(
            `/cuenta/reservas/${rescheduleModal.id}/reprogramar`,
            {
                preserveScroll: true,
                onSuccess: () => setRescheduleModal(null),
            },
        );
    };

    return (
        <main className="dg-account">
            <Head title="Mi Cuenta · DeSego Cevichería" />

            {/* TOP NAVIGATION HEADER */}
            <header className="dg-account-header">
                <div className="dg-container dg-account-header-inner">
                    <div className="dg-account-header-brand">
                        <Link
                            href="/"
                            className="dg-account-logo"
                            aria-label="DeSego, inicio"
                        >
                            <img
                                src="/images/logodesego-1.png"
                                alt="DeSego Cevichería"
                                width={800}
                                height={300}
                            />
                        </Link>
                    </div>
                    <div className="dg-account-header-actions">
                        {isStaff && (
                            <Link
                                href="/admin"
                                className="dg-btn-outline dg-account-admin-link"
                                aria-label="Panel de control"
                            >
                                <span>Panel de control</span>{" "}
                                <ArrowUpRight size={14} />
                            </Link>
                        )}
                        <Link href="/carta" className="dg-button">
                            <UtensilsCrossed size={15} /> Ver la carta
                        </Link>
                    </div>
                </div>
            </header>

            <div className="dg-container">
                {/* STAFF ACCESS NOTICE */}
                {isStaff && (
                    <aside className="dg-staff-banner">
                        <span>
                            <ShieldCheck size={15} /> Sesión de gestión ·{" "}
                            <strong>
                                {auth?.user?.role_name || auth?.user?.role_code}
                            </strong>
                        </span>
                        <Link href="/admin">
                            Ir a administración <ArrowUpRight size={14} />
                        </Link>
                    </aside>
                )}

                <div className="dg-account-breadcrumb">
                    <Link href="/">Inicio</Link>
                    <ChevronRight size={12} />
                    <span>Mi cuenta</span>
                </div>

                <div className="dg-account-layout">
                    <aside className="dg-account-sidebar">
                        <div className="dg-account-sidebar-person">
                            <div
                                className="dg-user-avatar-circle"
                                style={{ overflow: "hidden" }}
                            >
                                {activeAvatarUrl ? (
                                    <img
                                        src={activeAvatarUrl}
                                        alt={
                                            account.customer.full_name ||
                                            "Cliente DeSego"
                                        }
                                        style={{
                                            width: "100%",
                                            height: "100%",
                                            objectFit: "cover",
                                            borderRadius: "50%",
                                        }}
                                    />
                                ) : (
                                    (account.customer.full_name || "C")
                                        .charAt(0)
                                        .toUpperCase()
                                )}
                            </div>
                            <strong>
                                {account.customer.full_name || "Cliente DeSego"}
                            </strong>
                            <span>{account.customer.email}</span>
                            <span className="dg-account-member">
                                <Award size={12} /> Club DeSego ·{" "}
                                {account.loyalty?.tier || "Bronce"}
                            </span>
                        </div>
                        <nav
                            id="account-navigation"
                            className="dg-account-tabs"
                            aria-label="Secciones de mi cuenta"
                        >
                            {ACCOUNT_SECTIONS.map(([key, title, Icon]) => {
                                const badge = getSectionBadge(key);
                                return (
                                    <button
                                        className={tab === key ? "active" : ""}
                                        key={key}
                                        onClick={() => selectSection(key)}
                                        type="button"
                                        aria-current={
                                            tab === key ? "page" : undefined
                                        }
                                    >
                                        <Icon size={18} />
                                        <span>{title}</span>
                                        {badge && (
                                            <span className="dg-sidebar-badge">
                                                {badge}
                                            </span>
                                        )}
                                        <ChevronRight size={14} />
                                    </button>
                                );
                            })}
                        </nav>
                        <button
                            type="button"
                            className="dg-account-club-preview"
                            onClick={() => selectSection("loyalty")}
                        >
                            <span className="dg-account-club-icon">
                                <Award size={18} />
                            </span>
                            <div>
                                <small>PUNTOS CLUB</small>
                                <strong>
                                    {account.loyalty?.points_balance ?? 0}{" "}
                                    <span
                                        style={{
                                            fontSize: "11px",
                                            fontWeight: 500,
                                            color: "#64748b",
                                        }}
                                    >
                                        pts disponibles
                                    </span>
                                </strong>
                            </div>
                        </button>
                        <div className="dg-account-sidebar-bottom">
                            <button
                                type="button"
                                onClick={() => router.post("/salir")}
                            >
                                <LogOut size={16} /> Cerrar sesión
                            </button>
                        </div>
                    </aside>

                    <div className={`dg-account-main dg-account-view-${tab}`}>
                        <section className="dg-account-hero">
                            <div className="dg-account-hero-content">
                                <div className="dg-account-hero-left">
                                    <div className="dg-account-hero-avatar-wrap">
                                        <div
                                            className="dg-user-avatar-circle"
                                            style={{ overflow: "hidden" }}
                                        >
                                            {activeAvatarUrl ? (
                                                <img
                                                    src={activeAvatarUrl}
                                                    alt={
                                                        account.customer
                                                            .full_name ||
                                                        "Cliente DeSego"
                                                    }
                                                    style={{
                                                        width: "100%",
                                                        height: "100%",
                                                        objectFit: "cover",
                                                        borderRadius: "50%",
                                                    }}
                                                />
                                            ) : (
                                                (
                                                    account.customer
                                                        .full_name || "C"
                                                )
                                                    .charAt(0)
                                                    .toUpperCase()
                                            )}
                                        </div>
                                    </div>
                                    <div className="dg-account-hero-info">
                                        <div className="dg-account-hero-badges">
                                            <span
                                                className="dg-account-member"
                                                style={{ margin: 0 }}
                                            >
                                                <Award size={12} /> Nivel{" "}
                                                {account.loyalty?.tier ||
                                                    "Bronce"}
                                            </span>
                                            <button
                                                type="button"
                                                className="dg-account-hero-points-badge"
                                                onClick={() =>
                                                    selectSection("loyalty")
                                                }
                                                title="Ver Club DeSego y Puntos"
                                            >
                                                <Sparkles size={11} />{" "}
                                                {account.loyalty
                                                    ?.points_balance ?? 0}{" "}
                                                pts
                                            </button>
                                        </div>
                                        <h1 className="dg-account-hero-title">
                                            Hola,{" "}
                                            {
                                                (
                                                    account.customer
                                                        .full_name || "Cliente"
                                                ).split(" ")[0]
                                            }
                                        </h1>
                                        <p className="dg-account-hero-subtitle">
                                            {currentSection
                                                ? currentSection[3] ||
                                                  currentSection[1]
                                                : "Tu espacio gastronómico en DeSego"}
                                        </p>
                                    </div>
                                </div>

                                <div className="dg-hero-actions">
                                    <Link
                                        href="/reservar"
                                        className="dg-btn-outline"
                                    >
                                        <CalendarDays size={15} /> Reservar mesa
                                    </Link>
                                </div>
                            </div>
                        </section>

                        {/* TOP APP HORIZONTAL NAVIGATION (MOBILE & RESPONSIVE - ALL 8 SECTIONS DIRECTLY ACCESSIBLE) */}
                        <nav
                            className="dg-account-app-nav"
                            aria-label="Navegación principal de cuenta"
                        >
                            <div
                                className="dg-account-app-nav-scroll"
                                ref={appNavScrollRef}
                            >
                                {ACCOUNT_SECTIONS.map(([key, title, Icon]) => {
                                    const isActive = tab === key;
                                    const badge = getSectionBadge(key);
                                    return (
                                        <button
                                            key={key}
                                            type="button"
                                            ref={(el) => {
                                                pillRefs.current[key] = el;
                                            }}
                                            className={`dg-account-app-pill ${isActive ? "is-active" : ""}`}
                                            onClick={() => selectSection(key)}
                                            aria-current={
                                                isActive ? "page" : undefined
                                            }
                                        >
                                            <Icon size={16} />
                                            <span>{title}</span>
                                            {badge && (
                                                <span className="dg-app-pill-badge">
                                                    {badge}
                                                </span>
                                            )}
                                        </button>
                                    );
                                })}
                            </div>
                        </nav>

                        {/* 4 STAT METRIC CARDS */}
                        {tab === "orders" && (
                            <section className="dg-account-stats">
                                <button
                                    type="button"
                                    className="dg-stat-card"
                                    onClick={() => selectSection("orders")}
                                >
                                    <div className="dg-stat-icon-wrap dg-stat-icon-blue">
                                        <ShoppingBag size={20} />
                                    </div>
                                    <div className="dg-stat-card-body">
                                        <span>Consumo total</span>
                                        <strong>
                                            {money(
                                                account.stats?.total_spent ?? 0,
                                            )}
                                        </strong>
                                        <small>
                                            {account.stats?.orders_count ?? 0}{" "}
                                            {account.stats?.orders_count === 1
                                                ? "pedido"
                                                : "pedidos"}
                                        </small>
                                    </div>
                                </button>

                                <button
                                    type="button"
                                    className="dg-stat-card"
                                    onClick={() => selectSection("loyalty")}
                                >
                                    <div className="dg-stat-icon-wrap dg-stat-icon-gold">
                                        <Award size={20} />
                                    </div>
                                    <div className="dg-stat-card-body">
                                        <span>Club DeSego</span>
                                        <strong>
                                            {account.loyalty?.points_balance ??
                                                0}{" "}
                                            pts
                                        </strong>
                                        <small>
                                            Nivel{" "}
                                            {account.loyalty?.tier ?? "Bronce"}
                                        </small>
                                    </div>
                                </button>

                                <button
                                    type="button"
                                    className="dg-stat-card"
                                    onClick={() =>
                                        selectSection("reservations")
                                    }
                                >
                                    <div className="dg-stat-icon-wrap dg-stat-icon-green">
                                        <CalendarDays size={20} />
                                    </div>
                                    <div className="dg-stat-card-body">
                                        <span>Reservas</span>
                                        <strong>
                                            {account.stats
                                                ?.active_reservations ?? 0}
                                        </strong>
                                        <small>
                                            {account.stats
                                                ?.active_reservations === 1
                                                ? "reserva activa"
                                                : "reservas activas"}
                                        </small>
                                    </div>
                                </button>

                                <button
                                    type="button"
                                    className="dg-stat-card"
                                    onClick={() => selectSection("favorites")}
                                >
                                    <div className="dg-stat-icon-wrap dg-stat-icon-rose">
                                        <Heart size={20} />
                                    </div>
                                    <div className="dg-stat-card-body">
                                        <span>Favoritos</span>
                                        <strong>
                                            {account.favorites?.length ?? 0}
                                        </strong>
                                        <small>
                                            Sincronizados en Web y App
                                        </small>
                                    </div>
                                </button>
                            </section>
                        )}

                        <div id="account-content" />

                        {/* FLASH FEEDBACK MESSAGE */}
                        {flash?.success && (
                            <output className="dg-confirmation">
                                <Check size={18} />
                                <span>{flash.success}</span>
                            </output>
                        )}

                        {/* ============================================================ */}
                        {/* TAB 1: MIS PEDIDOS, PLATOS FRECUENTES & CONSTANCIAS          */}
                        {/* ============================================================ */}
                        {tab === "orders" && (
                            <section className="dg-account-section">
                                {/* PLATOS FRECUENTES */}
                                {account.frequent_products?.length > 0 && (
                                    <div className="dg-frequent-box">
                                        <div className="dg-frequent-head">
                                            <h3>Tus platos frecuentes</h3>
                                            <Link href="/carta">
                                                Ver carta completa →
                                            </Link>
                                        </div>
                                        <div className="dg-frequent-grid">
                                            {account.frequent_products.map(
                                                (fp) => (
                                                    <div
                                                        key={fp.id}
                                                        className="dg-frequent-item"
                                                    >
                                                        <img
                                                            src={foodImage(fp)}
                                                            alt={fp.name}
                                                        />
                                                        <div className="dg-frequent-info">
                                                            <span className="dg-frequent-title">
                                                                {fp.name}
                                                            </span>
                                                            <span className="dg-frequent-meta">
                                                                {money(
                                                                    fp.price,
                                                                )}{" "}
                                                                ·{" "}
                                                                {
                                                                    fp.total_quantity
                                                                }{" "}
                                                                {fp.total_quantity ===
                                                                1
                                                                    ? "pedido"
                                                                    : "pedidos"}
                                                            </span>
                                                        </div>
                                                        <button
                                                            type="button"
                                                            disabled={
                                                                !fp.can_order
                                                            }
                                                            onClick={() =>
                                                                quickOrderProduct(
                                                                    fp.id,
                                                                )
                                                            }
                                                            className="dg-button"
                                                        >
                                                            Pedir
                                                        </button>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    </div>
                                )}

                                <div className="dg-account-section-head">
                                    <h2>Mis pedidos</h2>
                                    <button
                                        className="dg-btn-outline"
                                        onClick={() =>
                                            router.reload({ only: ["account"] })
                                        }
                                    >
                                        <RefreshCw size={14} /> Actualizar
                                    </button>
                                </div>

                                {/* FILTROS DE PEDIDOS */}
                                {account.orders.length > 0 && (
                                    <div className="dg-orders-filter-bar">
                                        <div className="dg-account-order-search">
                                            <Search size={15} />
                                            <input
                                                type="search"
                                                aria-label="Buscar pedidos por código o plato"
                                                placeholder="Buscar por código de orden o plato…"
                                                value={orderSearch}
                                                onChange={(e) =>
                                                    setOrderSearch(
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                        <select
                                            aria-label="Filtrar pedidos por estado"
                                            value={orderStatusFilter}
                                            onChange={(e) =>
                                                setOrderStatusFilter(
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            <option value="all">
                                                Todos los estados
                                            </option>
                                            <option value="active">
                                                En curso (Activos)
                                            </option>
                                            <option value="delivered">
                                                Entregados
                                            </option>
                                            <option value="cancelled">
                                                Cancelados
                                            </option>
                                        </select>
                                        <select
                                            aria-label="Filtrar pedidos por modalidad"
                                            value={orderTypeFilter}
                                            onChange={(e) =>
                                                setOrderTypeFilter(
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            <option value="all">
                                                Todas las modalidades
                                            </option>
                                            <option value="Delivery">
                                                Delivery
                                            </option>
                                            <option value="Para llevar">
                                                Para llevar
                                            </option>
                                            <option value="Mesa">
                                                Salón / Mesa
                                            </option>
                                        </select>
                                    </div>
                                )}

                                {filteredOrders.length ? (
                                    filteredOrders.map((order) => {
                                        const statusClass =
                                            order.status === "Entregado"
                                                ? "status-entregado"
                                                : order.status === "Cancelado"
                                                  ? "status-cancelado"
                                                  : [
                                                          "En reparto",
                                                          "En camino",
                                                          "Listo",
                                                      ].includes(order.status)
                                                    ? "status-camino"
                                                    : "status-pendiente";

                                        const steps =
                                            order.order_type === "Delivery"
                                                ? ORDER_STEPS_DELIVERY
                                                : ORDER_STEPS_LOCAL;
                                        const currentStepIdx = steps.indexOf(
                                            order.status === "En camino"
                                                ? "En reparto"
                                                : order.status,
                                        );
                                        const paymentIsSettled = [
                                            "Pagado",
                                            "Reembolsado",
                                        ].includes(order.payment_status || "");
                                        const paymentMethod = paymentIsSettled
                                            ? order.payment_method ||
                                              order.payment_preference ||
                                              "No registrado"
                                            : order.payment_preference ||
                                              "No especificado";

                                        let paymentStatusLabel =
                                            "Pago pendiente";
                                        let paymentStatusClass =
                                            "status-pendiente";

                                        if (order.payment_status === "Pagado") {
                                            paymentStatusLabel = `Pagado · ${order.payment_method || "Confirmado"}`;
                                            paymentStatusClass =
                                                "status-entregado";
                                        } else if (
                                            order.payment_status ===
                                            "Reembolsado"
                                        ) {
                                            paymentStatusLabel = "Reembolsado";
                                            paymentStatusClass =
                                                "status-cancelado";
                                        } else if (
                                            order.online_payment_declined
                                        ) {
                                            paymentStatusLabel =
                                                "No autorizado (Niubiz)";
                                            paymentStatusClass =
                                                "status-cancelado";
                                        } else if (
                                            order.online_payment_pending
                                        ) {
                                            paymentStatusLabel =
                                                "Verificando con Niubiz";
                                            paymentStatusClass =
                                                "status-camino";
                                        } else if (
                                            order.payment_preference ===
                                            "Niubiz"
                                        ) {
                                            paymentStatusLabel =
                                                "Por pagar en línea";
                                            paymentStatusClass =
                                                "status-pendiente";
                                        } else if (
                                            order.payment_preference ===
                                            "Yape/Plin"
                                        ) {
                                            paymentStatusLabel =
                                                "Por confirmar en caja (Yape)";
                                            paymentStatusClass =
                                                "status-pendiente";
                                        } else if (
                                            order.payment_preference ===
                                            "Tarjeta al repartidor"
                                        ) {
                                            paymentStatusLabel =
                                                "Por cobrar en POS móvil";
                                            paymentStatusClass =
                                                "status-pendiente";
                                        } else if (
                                            order.payment_preference ===
                                            "Tarjeta al recoger"
                                        ) {
                                            paymentStatusLabel =
                                                "Por cobrar en caja (Tarjeta)";
                                            paymentStatusClass =
                                                "status-pendiente";
                                        } else if (
                                            order.payment_preference ===
                                            "Efectivo con vuelto"
                                        ) {
                                            paymentStatusLabel =
                                                "Por cobrar (con vuelto)";
                                            paymentStatusClass =
                                                "status-pendiente";
                                        } else if (
                                            order.payment_preference ===
                                            "Pago en efectivo"
                                        ) {
                                            paymentStatusLabel =
                                                "Por cobrar en efectivo";
                                            paymentStatusClass =
                                                "status-pendiente";
                                        }

                                        return (
                                            <article
                                                className="dg-order-card"
                                                key={order.id}
                                            >
                                                <header>
                                                    <div>
                                                        <div className="dg-order-number-title">
                                                            ORDEN #
                                                            {order.order_number}
                                                        </div>
                                                        <div className="dg-order-date">
                                                            {new Date(
                                                                /(?:Z|[+-]\d{2}:?\d{2})$/i.test(
                                                                    order.created_at,
                                                                )
                                                                    ? order.created_at
                                                                    : order.created_at.replace(
                                                                          " ",
                                                                          "T",
                                                                      ) + "Z",
                                                            ).toLocaleString(
                                                                "es-PE",
                                                                {
                                                                    timeZone:
                                                                        "America/Lima",
                                                                    dateStyle:
                                                                        "medium",
                                                                    timeStyle:
                                                                        "short",
                                                                },
                                                            )}
                                                        </div>
                                                    </div>
                                                    <div
                                                        style={{
                                                            display: "flex",
                                                            alignItems:
                                                                "center",
                                                            gap: "8px",
                                                            flexWrap: "wrap",
                                                        }}
                                                    >
                                                        <span
                                                            className={`dg-status-pill ${statusClass}`}
                                                        >
                                                            {order.status}
                                                        </span>
                                                        <span
                                                            className={`dg-status-pill ${paymentStatusClass}`}
                                                            aria-label={`Estado del pago: ${paymentStatusLabel}`}
                                                        >
                                                            {paymentStatusLabel}
                                                        </span>
                                                        <strong
                                                            style={{
                                                                fontSize:
                                                                    "19px",
                                                                fontWeight: 700,
                                                                color: "#004797",
                                                            }}
                                                        >
                                                            {money(order.total)}
                                                        </strong>
                                                    </div>
                                                </header>

                                                {/* BARRA DE PROGRESO EN VIVO */}
                                                {order.status !== "Cancelado" &&
                                                    currentStepIdx >= 0 && (
                                                        <div className="dg-order-progress-box">
                                                            <div
                                                                className="dg-order-progress"
                                                                style={{
                                                                    gridTemplateColumns: `repeat(${steps.length}, minmax(0, 1fr))`,
                                                                }}
                                                            >
                                                                {steps.map(
                                                                    (
                                                                        st,
                                                                        idx,
                                                                    ) => {
                                                                        const done =
                                                                            idx <=
                                                                            currentStepIdx;
                                                                        return (
                                                                            <div
                                                                                key={
                                                                                    st
                                                                                }
                                                                                className={`dg-order-progress-step ${done ? "is-done" : ""}`}
                                                                            >
                                                                                <div className="dg-order-progress-bar" />
                                                                                <span className="dg-order-progress-label">
                                                                                    {
                                                                                        st
                                                                                    }
                                                                                </span>
                                                                            </div>
                                                                        );
                                                                    },
                                                                )}
                                                            </div>
                                                        </div>
                                                    )}

                                                {/* ITEMS LIST */}
                                                <div className="dg-order-items-table">
                                                    {order.items.map((item) => {
                                                        return (
                                                            <div
                                                                className="dg-order-item-row"
                                                                key={item.id}
                                                            >
                                                                <div>
                                                                    <div className="dg-order-item-name">
                                                                        {
                                                                            item.quantity
                                                                        }{" "}
                                                                        ×{" "}
                                                                        {
                                                                            item.product_name
                                                                        }
                                                                    </div>
                                                                    {(item
                                                                        .selected_options
                                                                        ?.length ??
                                                                        0) >
                                                                        0 && (
                                                                        <div
                                                                            style={{
                                                                                fontSize:
                                                                                    "11px",
                                                                                color: "#004797",
                                                                                marginTop:
                                                                                    "2px",
                                                                            }}
                                                                        >
                                                                            +{" "}
                                                                            {item.selected_options
                                                                                ?.map(
                                                                                    (
                                                                                        o,
                                                                                    ) =>
                                                                                        o.name,
                                                                                )
                                                                                .join(
                                                                                    " · ",
                                                                                )}
                                                                        </div>
                                                                    )}
                                                                    {item.notes && (
                                                                        <div className="dg-order-item-note">
                                                                            Instrucción
                                                                            especial:{" "}
                                                                            {
                                                                                item.notes
                                                                            }
                                                                        </div>
                                                                    )}
                                                                </div>
                                                                <div
                                                                    style={{
                                                                        display:
                                                                            "flex",
                                                                        alignItems:
                                                                            "center",
                                                                        gap: "14px",
                                                                    }}
                                                                >
                                                                    <span
                                                                        style={{
                                                                            fontWeight: 600,
                                                                            color: "#1e293b",
                                                                        }}
                                                                    >
                                                                        {money(
                                                                            item.line_total,
                                                                        )}
                                                                    </span>
                                                                </div>
                                                            </div>
                                                        );
                                                    })}
                                                </div>

                                                {/* INVOICE RECEIPT WHEN ISSUED */}
                                                {order.invoice && (
                                                    <div className="dg-invoice-box">
                                                        <header>
                                                            <strong>
                                                                <Receipt
                                                                    size={16}
                                                                />
                                                                Comprobante:{" "}
                                                                {order.invoice.document_type?.toUpperCase()}{" "}
                                                                {
                                                                    order
                                                                        .invoice
                                                                        .document_number
                                                                }
                                                            </strong>
                                                            <span
                                                                style={{
                                                                    color: "#004797",
                                                                    fontWeight: 700,
                                                                    fontSize:
                                                                        "11px",
                                                                }}
                                                            >
                                                                <Check
                                                                    size={13}
                                                                    style={{
                                                                        display:
                                                                            "inline",
                                                                        marginRight:
                                                                            "3px",
                                                                    }}
                                                                />{" "}
                                                                REGISTRADO
                                                            </span>
                                                        </header>
                                                        <div className="dg-invoice-meta">
                                                            <div>
                                                                <strong>
                                                                    Adquirente:
                                                                </strong>{" "}
                                                                {
                                                                    order
                                                                        .invoice
                                                                        .buyer_name
                                                                }{" "}
                                                                (
                                                                {
                                                                    order
                                                                        .invoice
                                                                        .buyer_document_type
                                                                }
                                                                :{" "}
                                                                {
                                                                    order
                                                                        .invoice
                                                                        .buyer_document
                                                                }
                                                                )
                                                            </div>
                                                            <div>
                                                                <strong>
                                                                    Total
                                                                    facturado:
                                                                </strong>{" "}
                                                                {money(
                                                                    order
                                                                        .invoice
                                                                        .total_amount ??
                                                                        order.total,
                                                                )}
                                                            </div>
                                                        </div>
                                                    </div>
                                                )}

                                                {/* DELIVERY DETAILS */}
                                                {order.delivery && (
                                                    <div
                                                        style={{
                                                            fontSize: "12px",
                                                            color: "#64748b",
                                                            background:
                                                                "#f8fafc",
                                                            padding:
                                                                "10px 16px",
                                                            borderRadius:
                                                                "10px",
                                                            display: "flex",
                                                            alignItems:
                                                                "center",
                                                            gap: "8px",
                                                            margin: "8px 0",
                                                        }}
                                                    >
                                                        <Truck
                                                            size={16}
                                                            style={{
                                                                color: "#004797",
                                                            }}
                                                        />
                                                        <span>
                                                            Entrega en:{" "}
                                                            <strong>
                                                                {
                                                                    order
                                                                        .delivery
                                                                        .address_line
                                                                }
                                                            </strong>
                                                            {order.delivery.zone
                                                                ? ` (${order.delivery.zone})`
                                                                : ""}
                                                            {order.delivery
                                                                .delivery_status
                                                                ? ` · Estado reparto: ${order.delivery.delivery_status}`
                                                                : ""}
                                                        </span>
                                                    </div>
                                                )}

                                                {order.online_payment_declined && (
                                                    <div
                                                        style={{
                                                            background:
                                                                "#fef2f2",
                                                            border: "1px solid #fecaca",
                                                            borderRadius:
                                                                "10px",
                                                            padding:
                                                                "10px 14px",
                                                            fontSize: "12px",
                                                            color: "#991b1b",
                                                            margin: "10px 0",
                                                            lineHeight: 1.45,
                                                        }}
                                                    >
                                                        <strong>
                                                            ⚠️ Pago no
                                                            autorizado por
                                                            Niubiz:
                                                        </strong>{" "}
                                                        La pasarela o el banco
                                                        emisor rechazó la
                                                        operación. Tu pedido
                                                        sigue registrado; puedes
                                                        intentar nuevamente con
                                                        otra tarjeta o coordinar
                                                        el pago al recibir.
                                                    </div>
                                                )}

                                                <footer>
                                                    <small
                                                        style={{
                                                            color: "#64748b",
                                                            fontSize: "12px",
                                                        }}
                                                    >
                                                        Modalidad:{" "}
                                                        <strong>
                                                            {order.order_type}
                                                        </strong>{" "}
                                                        · Método de pago:{" "}
                                                        <strong>
                                                            {paymentMethod}
                                                        </strong>
                                                    </small>
                                                    <div
                                                        style={{
                                                            display: "flex",
                                                            alignItems:
                                                                "center",
                                                            gap: "8px",
                                                            flexWrap: "wrap",
                                                        }}
                                                    >
                                                        {account.niubiz_available &&
                                                            !order.has_dining_session &&
                                                            order.payment_status ===
                                                                "Pendiente" &&
                                                            order.status !==
                                                                "Cancelado" && (
                                                                <button
                                                                    type="button"
                                                                    className="dg-button"
                                                                    disabled={
                                                                        paymentStarting !==
                                                                        null
                                                                    }
                                                                    onClick={() =>
                                                                        startOnlinePayment(
                                                                            order.id,
                                                                        )
                                                                    }
                                                                >
                                                                    <ShieldCheck
                                                                        size={
                                                                            15
                                                                        }
                                                                    />{" "}
                                                                    {paymentStarting ===
                                                                    order.id
                                                                        ? "Conectando…"
                                                                        : order.online_payment_declined
                                                                          ? "Reintentar pago Niubiz"
                                                                          : order.online_payment_pending
                                                                            ? "Continuar pago Niubiz"
                                                                            : "Pagar con Niubiz"}
                                                                </button>
                                                            )}
                                                        <a
                                                            href={`/cuenta/pedidos/${order.id}/comprobante`}
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            className="dg-btn-outline"
                                                            style={{
                                                                fontSize:
                                                                    "12px",
                                                                display:
                                                                    "inline-flex",
                                                                alignItems:
                                                                    "center",
                                                                gap: "5px",
                                                                textDecoration:
                                                                    "none",
                                                            }}
                                                        >
                                                            <FileText
                                                                size={14}
                                                            />{" "}
                                                            Constancia / PDF
                                                        </a>

                                                        <button
                                                            className="dg-button"
                                                            style={{
                                                                background:
                                                                    "#004797",
                                                            }}
                                                            onClick={() =>
                                                                reorder(order)
                                                            }
                                                        >
                                                            Volver a Pedir{" "}
                                                            <ArrowRight
                                                                size={14}
                                                            />
                                                        </button>

                                                        {order.status ===
                                                            "Pendiente" && (
                                                            <button
                                                                type="button"
                                                                className="dg-btn-outline"
                                                                onClick={() =>
                                                                    openModifyOrder(
                                                                        order,
                                                                    )
                                                                }
                                                            >
                                                                <Pencil
                                                                    size={13}
                                                                />{" "}
                                                                Editar entrega /
                                                                nota
                                                            </button>
                                                        )}

                                                        {order.status ===
                                                            "Pendiente" &&
                                                            order.payment_status ===
                                                                "Pendiente" && (
                                                                <button
                                                                    type="button"
                                                                    className="dg-btn-outline"
                                                                    style={{
                                                                        color: "#b91c1c",
                                                                        borderColor:
                                                                            "#fca5a5",
                                                                    }}
                                                                    onClick={() => {
                                                                        cancelOrderForm.clearErrors();
                                                                        setAccountConfirmation(
                                                                            {
                                                                                type: "cancel-order",
                                                                                title: "Cancelar pedido",
                                                                                message: `¿Confirmas la cancelación del pedido #${order.order_number}? Esta acción no se puede deshacer.`,
                                                                                confirmLabel:
                                                                                    "Sí, cancelar pedido",
                                                                                orderId:
                                                                                    order.id,
                                                                            },
                                                                        );
                                                                    }}
                                                                >
                                                                    Cancelar
                                                                    pedido
                                                                </button>
                                                            )}
                                                    </div>
                                                </footer>
                                                {paymentError?.orderId ===
                                                    order.id && (
                                                    <div
                                                        className="dg-error"
                                                        role="alert"
                                                    >
                                                        {paymentError.message}
                                                    </div>
                                                )}
                                            </article>
                                        );
                                    })
                                ) : (
                                    <div className="dg-empty">
                                        <ShoppingBag
                                            size={48}
                                            strokeWidth={1.5}
                                            style={{ color: "#004797" }}
                                        />
                                        <h3>
                                            {account.orders.length
                                                ? "No hay pedidos que coincidan con este filtro."
                                                : "Tu primer antojo marino te espera."}
                                        </h3>
                                        <p
                                            style={{
                                                fontSize: "13px",
                                                maxWidth: "400px",
                                                margin: "8px auto 20px",
                                            }}
                                        >
                                            Explora nuestra carta oficial de
                                            pescados, mariscos, arroces y rondas
                                            marinas preparadas al momento.
                                        </p>
                                        <Link
                                            href="/carta"
                                            className="dg-button"
                                            style={{ background: "#004797" }}
                                        >
                                            Descubrir la Carta{" "}
                                            <ArrowUpRight size={16} />
                                        </Link>
                                    </div>
                                )}
                            </section>
                        )}

                        {/* ============================================================ */}
                        {/* TAB 2: CLUB DESEGO (PUNTOS, NIVELES Y RECOMPENSAS)           */}
                        {/* ============================================================ */}
                        {tab === "loyalty" && (
                            <section className="dg-account-section">
                                <div
                                    style={{
                                        background:
                                            "linear-gradient(135deg, #0f172a 0%, #004797 100%)",
                                        color: "#ffffff",
                                        borderRadius: "20px",
                                        padding: "24px",
                                        marginBottom: "22px",
                                        boxShadow:
                                            "0 14px 32px rgba(0, 71, 151, 0.18)",
                                    }}
                                >
                                    <div
                                        style={{
                                            display: "flex",
                                            justifyContent: "space-between",
                                            alignItems: "flex-start",
                                            gap: "16px",
                                            flexWrap: "wrap",
                                        }}
                                    >
                                        <div>
                                            <span
                                                style={{
                                                    display: "inline-flex",
                                                    alignItems: "center",
                                                    gap: "6px",
                                                    background:
                                                        "rgba(255,255,255,0.14)",
                                                    padding: "4px 12px",
                                                    borderRadius: "999px",
                                                    fontSize: "12px",
                                                    fontWeight: 700,
                                                }}
                                            >
                                                <Award size={14} /> Nivel{" "}
                                                {account.loyalty?.tier ||
                                                    "Bronce"}
                                            </span>
                                            <div
                                                style={{
                                                    fontSize: "34px",
                                                    fontWeight: 800,
                                                    marginTop: "10px",
                                                    lineHeight: 1.1,
                                                }}
                                            >
                                                {account.loyalty
                                                    ?.points_balance ?? 0}{" "}
                                                <span
                                                    style={{
                                                        fontSize: "16px",
                                                        fontWeight: 600,
                                                        opacity: 0.85,
                                                    }}
                                                >
                                                    puntos disponibles
                                                </span>
                                            </div>
                                            <p
                                                style={{
                                                    margin: "8px 0 0",
                                                    fontSize: "13px",
                                                    opacity: 0.9,
                                                }}
                                            >
                                                Acumulas{" "}
                                                <strong>1 punto</strong> por
                                                cada <strong>S/ 10.00</strong>{" "}
                                                pagados en tus pedidos web, app
                                                o salón.
                                            </p>
                                        </div>
                                        <div
                                            style={{
                                                background:
                                                    "rgba(255,255,255,0.1)",
                                                borderRadius: "14px",
                                                padding: "12px 16px",
                                                minWidth: "210px",
                                            }}
                                        >
                                            <div
                                                style={{
                                                    fontSize: "12px",
                                                    opacity: 0.85,
                                                }}
                                            >
                                                Histórico acumulado:{" "}
                                                <strong>
                                                    {account.loyalty
                                                        ?.lifetime_earned ??
                                                        0}{" "}
                                                    pts
                                                </strong>
                                            </div>
                                            <div
                                                style={{
                                                    fontSize: "12px",
                                                    opacity: 0.85,
                                                    marginTop: "4px",
                                                }}
                                            >
                                                Puntos canjeados:{" "}
                                                <strong>
                                                    {account.loyalty
                                                        ?.lifetime_redeemed ??
                                                        0}{" "}
                                                    pts
                                                </strong>
                                            </div>
                                            {account.loyalty?.next_tier ? (
                                                <div
                                                    style={{
                                                        fontSize: "12px",
                                                        marginTop: "8px",
                                                        fontWeight: 700,
                                                        color: "#fde68a",
                                                    }}
                                                >
                                                    Faltan{" "}
                                                    {
                                                        account.loyalty
                                                            .points_to_next_tier
                                                    }{" "}
                                                    pts para Nivel{" "}
                                                    {account.loyalty.next_tier}
                                                </div>
                                            ) : (
                                                <div
                                                    style={{
                                                        fontSize: "12px",
                                                        marginTop: "8px",
                                                        fontWeight: 700,
                                                        color: "#fde68a",
                                                    }}
                                                >
                                                    ¡Alcanzaste el nivel máximo!
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                </div>

                                <div className="dg-account-section-head">
                                    <h2>Recompensas para canjear</h2>
                                    <button
                                        type="button"
                                        className="dg-btn-outline"
                                        onClick={() =>
                                            router.reload({ only: ["account"] })
                                        }
                                    >
                                        <RefreshCw size={14} /> Sincronizar
                                    </button>
                                </div>
                                <ErrorList errors={redeemForm.errors} />

                                <div
                                    style={{
                                        display: "grid",
                                        gridTemplateColumns:
                                            "repeat(auto-fill, minmax(260px, 1fr))",
                                        gap: "14px",
                                        marginBottom: "24px",
                                    }}
                                >
                                    {(account.loyalty?.rewards || []).map(
                                        (reward) => {
                                            const canRedeem =
                                                (account.loyalty
                                                    ?.points_balance ?? 0) >=
                                                reward.points_cost;
                                            return (
                                                <article
                                                    key={reward.id}
                                                    style={{
                                                        background: "#ffffff",
                                                        border: "1px solid #e2e8f0",
                                                        borderRadius: "16px",
                                                        padding: "16px",
                                                        display: "flex",
                                                        flexDirection: "column",
                                                        justifyContent:
                                                            "space-between",
                                                        gap: "12px",
                                                        boxShadow:
                                                            "0 4px 12px rgba(15, 23, 42, 0.04)",
                                                    }}
                                                >
                                                    <div>
                                                        <div
                                                            style={{
                                                                display: "flex",
                                                                justifyContent:
                                                                    "space-between",
                                                                alignItems:
                                                                    "center",
                                                                gap: "8px",
                                                            }}
                                                        >
                                                            <span
                                                                style={{
                                                                    display:
                                                                        "inline-flex",
                                                                    alignItems:
                                                                        "center",
                                                                    gap: "5px",
                                                                    fontSize:
                                                                        "12px",
                                                                    fontWeight: 700,
                                                                    color: "#004797",
                                                                    background:
                                                                        "#eff6ff",
                                                                    padding:
                                                                        "3px 10px",
                                                                    borderRadius:
                                                                        "999px",
                                                                }}
                                                            >
                                                                <Gift
                                                                    size={13}
                                                                />{" "}
                                                                {
                                                                    reward.points_cost
                                                                }{" "}
                                                                pts
                                                            </span>
                                                            {Number(
                                                                reward.discount_amount ||
                                                                    0,
                                                            ) > 0 && (
                                                                <span
                                                                    style={{
                                                                        fontSize:
                                                                            "12px",
                                                                        fontWeight: 700,
                                                                        color: "#15803d",
                                                                    }}
                                                                >
                                                                    Valor{" "}
                                                                    {money(
                                                                        reward.discount_amount ||
                                                                            0,
                                                                    )}
                                                                </span>
                                                            )}
                                                        </div>
                                                        <h3
                                                            style={{
                                                                fontSize:
                                                                    "15px",
                                                                fontWeight: 700,
                                                                color: "#1e293b",
                                                                margin: "10px 0 4px",
                                                            }}
                                                        >
                                                            {reward.name}
                                                        </h3>
                                                        <p
                                                            style={{
                                                                fontSize:
                                                                    "12px",
                                                                color: "#64748b",
                                                                margin: 0,
                                                                lineHeight: 1.45,
                                                            }}
                                                        >
                                                            {reward.description}
                                                        </p>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        className="dg-button"
                                                        disabled={
                                                            !canRedeem ||
                                                            redeemForm.processing
                                                        }
                                                        style={{
                                                            width: "100%",
                                                            background:
                                                                canRedeem
                                                                    ? "#004797"
                                                                    : "#94a3b8",
                                                        }}
                                                        onClick={() => {
                                                            redeemForm.transform(
                                                                () => ({
                                                                    reward_id:
                                                                        reward.id,
                                                                }),
                                                            );
                                                            redeemForm.post(
                                                                "/cuenta/fidelizacion/canjear",
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            );
                                                        }}
                                                    >
                                                        {canRedeem
                                                            ? "Canjear ahora"
                                                            : `Te faltan ${reward.points_cost - (account.loyalty?.points_balance ?? 0)} pts`}
                                                    </button>
                                                </article>
                                            );
                                        },
                                    )}
                                </div>

                                {(account.loyalty?.redemptions?.length ?? 0) >
                                    0 && (
                                    <div style={{ marginBottom: "24px" }}>
                                        <h3
                                            style={{
                                                fontSize: "16px",
                                                fontWeight: 700,
                                                color: "#1e293b",
                                                marginBottom: "10px",
                                            }}
                                        >
                                            Mis cupones canjeados
                                        </h3>
                                        <div
                                            style={{
                                                display: "grid",
                                                gap: "10px",
                                            }}
                                        >
                                            {account.loyalty.redemptions.map(
                                                (red) => (
                                                    <div
                                                        key={red.id}
                                                        className="dg-address-card"
                                                        style={{
                                                            alignItems:
                                                                "center",
                                                        }}
                                                    >
                                                        <div
                                                            style={{ flex: 1 }}
                                                        >
                                                            <strong
                                                                style={{
                                                                    color: "#1e293b",
                                                                    fontSize:
                                                                        "14px",
                                                                }}
                                                            >
                                                                {
                                                                    red.reward_name
                                                                }
                                                            </strong>
                                                            <div
                                                                style={{
                                                                    fontSize:
                                                                        "12px",
                                                                    color: "#64748b",
                                                                    marginTop:
                                                                        "2px",
                                                                }}
                                                            >
                                                                Código:{" "}
                                                                <code
                                                                    style={{
                                                                        background:
                                                                            "#f1f5f9",
                                                                        padding:
                                                                            "2px 6px",
                                                                        borderRadius:
                                                                            "6px",
                                                                        color: "#004797",
                                                                        fontWeight: 700,
                                                                    }}
                                                                >
                                                                    {
                                                                        red.redemption_code
                                                                    }
                                                                </code>{" "}
                                                                ·{" "}
                                                                {
                                                                    red.points_spent
                                                                }{" "}
                                                                pts ·{" "}
                                                                {red.status}
                                                            </div>
                                                        </div>
                                                        <button
                                                            type="button"
                                                            className="dg-btn-outline"
                                                            onClick={() => {
                                                                void navigator.clipboard?.writeText(
                                                                    red.redemption_code,
                                                                );
                                                                setCopiedCouponCode(
                                                                    red.redemption_code,
                                                                );
                                                            }}
                                                        >
                                                            <Copy size={14} />{" "}
                                                            {copiedCouponCode ===
                                                            red.redemption_code
                                                                ? "Copiado"
                                                                : "Copiar"}
                                                        </button>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    </div>
                                )}

                                <h3
                                    style={{
                                        fontSize: "16px",
                                        fontWeight: 700,
                                        color: "#1e293b",
                                        marginBottom: "10px",
                                    }}
                                >
                                    Movimientos de puntos
                                </h3>
                                {(account.loyalty?.transactions?.length ?? 0) >
                                0 ? (
                                    <div
                                        style={{ display: "grid", gap: "8px" }}
                                    >
                                        {account.loyalty.transactions.map(
                                            (tx) => (
                                                <div
                                                    key={tx.id}
                                                    style={{
                                                        background: "#ffffff",
                                                        border: "1px solid #e2e8f0",
                                                        borderRadius: "12px",
                                                        padding: "12px 16px",
                                                        display: "flex",
                                                        justifyContent:
                                                            "space-between",
                                                        alignItems: "center",
                                                        gap: "10px",
                                                    }}
                                                >
                                                    <div>
                                                        <strong
                                                            style={{
                                                                fontSize:
                                                                    "13px",
                                                                color: "#1e293b",
                                                            }}
                                                        >
                                                            {tx.description ||
                                                                "Movimiento Club DeSego"}
                                                        </strong>
                                                        <small
                                                            style={{
                                                                display:
                                                                    "block",
                                                                color: "#64748b",
                                                            }}
                                                        >
                                                            Saldo resultante:{" "}
                                                            {tx.balance_after}{" "}
                                                            pts
                                                        </small>
                                                    </div>
                                                    <span
                                                        style={{
                                                            fontWeight: 800,
                                                            fontSize: "14px",
                                                            color:
                                                                tx.points_delta >=
                                                                0
                                                                    ? "#15803d"
                                                                    : "#b91c1c",
                                                        }}
                                                    >
                                                        {tx.points_delta >= 0
                                                            ? `+${tx.points_delta}`
                                                            : tx.points_delta}{" "}
                                                        pts
                                                    </span>
                                                </div>
                                            ),
                                        )}
                                    </div>
                                ) : (
                                    <p
                                        style={{
                                            fontSize: "13px",
                                            color: "#64748b",
                                        }}
                                    >
                                        Aún no registras movimientos de puntos.
                                        Realiza tu primer pedido para empezar a
                                        acumular.
                                    </p>
                                )}
                            </section>
                        )}

                        {/* ============================================================ */}
                        {/* TAB 3: RESERVAS DE MESA                                      */}
                        {/* ============================================================ */}
                        {tab === "reservations" && (
                            <section className="dg-account-section">
                                <div className="dg-account-section-head">
                                    <h2>Mis reservas</h2>
                                    <Link
                                        href="/reservar"
                                        className="dg-button"
                                        style={{ background: "#004797" }}
                                    >
                                        <Plus size={15} /> Nueva reserva
                                    </Link>
                                </div>

                                {account.reservations.length ? (
                                    account.reservations.map((item) => {
                                        const canManageRes =
                                            item.can_cancel ||
                                            item.can_reschedule;
                                        const statusLabel =
                                            RESERVATION_STATUS_LABELS[
                                                item.status
                                            ] || item.status;
                                        const isCancelledRes = [
                                            "Cancelada",
                                            "CANCELLED",
                                            "NO_SHOW",
                                            "EXPIRED",
                                        ].includes(item.status);
                                        const isCompletedRes = [
                                            "Completada",
                                            "COMPLETED",
                                        ].includes(item.status);

                                        return (
                                            <article
                                                className="dg-reservation-card"
                                                key={item.id}
                                            >
                                                <div
                                                    className="dg-reservation-date"
                                                    aria-hidden="true"
                                                >
                                                    <span>
                                                        {new Date(
                                                            item.reservation_at.replace(
                                                                " ",
                                                                "T",
                                                            ) +
                                                                (item.reservation_at.endsWith(
                                                                    "Z",
                                                                )
                                                                    ? ""
                                                                    : "Z"),
                                                        )
                                                            .toLocaleDateString(
                                                                "es-PE",
                                                                {
                                                                    timeZone:
                                                                        "America/Lima",
                                                                    month: "short",
                                                                },
                                                            )
                                                            .replace(".", "")}
                                                    </span>
                                                    <strong>
                                                        {new Date(
                                                            item.reservation_at.replace(
                                                                " ",
                                                                "T",
                                                            ) +
                                                                (item.reservation_at.endsWith(
                                                                    "Z",
                                                                )
                                                                    ? ""
                                                                    : "Z"),
                                                        ).toLocaleDateString(
                                                            "es-PE",
                                                            {
                                                                timeZone:
                                                                    "America/Lima",
                                                                day: "2-digit",
                                                            },
                                                        )}
                                                    </strong>
                                                    <CalendarDays size={16} />
                                                </div>
                                                <div className="dg-reservation-body">
                                                    <div className="dg-reservation-card-top">
                                                        <span className="dg-reservation-code">
                                                            {
                                                                item.reservation_code
                                                            }
                                                        </span>
                                                        <span
                                                            className={`dg-status-pill ${isCancelledRes ? "status-cancelado" : isCompletedRes ? "status-entregado" : "status-camino"}`}
                                                        >
                                                            {statusLabel}
                                                        </span>
                                                    </div>
                                                    <h3 className="dg-reservation-title">
                                                        Tu mesa en DeSego
                                                    </h3>
                                                    <p className="dg-reservation-time">
                                                        {new Date(
                                                            item.reservation_at.replace(
                                                                " ",
                                                                "T",
                                                            ) +
                                                                (item.reservation_at.endsWith(
                                                                    "Z",
                                                                )
                                                                    ? ""
                                                                    : "Z"),
                                                        ).toLocaleString(
                                                            "es-PE",
                                                            {
                                                                timeZone:
                                                                    "America/Lima",
                                                                dateStyle:
                                                                    "full",
                                                                timeStyle:
                                                                    "short",
                                                            },
                                                        )}
                                                    </p>
                                                    <div className="dg-reservation-details">
                                                        <span>
                                                            <UserRound
                                                                size={15}
                                                            />{" "}
                                                            {item.guest_count}{" "}
                                                            personas
                                                        </span>
                                                        <span>
                                                            <MapPin size={15} />{" "}
                                                            {item.tables
                                                                ?.map(
                                                                    (table) =>
                                                                        typeof table ===
                                                                        "string"
                                                                            ? table
                                                                            : `${table.label}${table.zone ? ` · ${table.zone}` : ""}`,
                                                                )
                                                                .join(" + ") ||
                                                                "Mesa por asignar"}
                                                        </span>
                                                        {Number(
                                                            item.advance_amount ||
                                                                0,
                                                        ) > 0 && (
                                                            <span>
                                                                <Receipt
                                                                    size={15}
                                                                />{" "}
                                                                Anticipo:{" "}
                                                                {money(
                                                                    item.advance_amount,
                                                                )}{" "}
                                                                (
                                                                {item.payment_status ===
                                                                "paid"
                                                                    ? "Pagado"
                                                                    : "Pendiente"}
                                                                )
                                                            </span>
                                                        )}
                                                    </div>
                                                    {item.notes && (
                                                        <p className="dg-reservation-note">
                                                            <MessagesSquare
                                                                size={14}
                                                            />{" "}
                                                            {item.notes}
                                                        </p>
                                                    )}
                                                </div>
                                                {canManageRes && (
                                                    <div className="dg-reservation-actions">
                                                        {item.can_reschedule && (
                                                            <button
                                                                type="button"
                                                                className="dg-btn-outline"
                                                                onClick={() =>
                                                                    openReschedule(
                                                                        item,
                                                                    )
                                                                }
                                                            >
                                                                <Pencil
                                                                    size={13}
                                                                />{" "}
                                                                Reprogramar
                                                            </button>
                                                        )}
                                                        {item.can_cancel && (
                                                            <button
                                                                type="button"
                                                                className="dg-reservation-cancel"
                                                                onClick={() =>
                                                                    requestAccountConfirmation(
                                                                        {
                                                                            title: "Cancelar reserva",
                                                                            message: `¿Deseas cancelar la reserva ${item.reservation_code}?`,
                                                                            confirmLabel:
                                                                                "Sí, cancelar reserva",
                                                                            onConfirm:
                                                                                () =>
                                                                                    router.post(
                                                                                        `/cuenta/reservas/${item.id}/cancelar`,
                                                                                        {},
                                                                                        {
                                                                                            preserveScroll: true,
                                                                                        },
                                                                                    ),
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                Cancelar reserva
                                                            </button>
                                                        )}
                                                    </div>
                                                )}
                                            </article>
                                        );
                                    })
                                ) : (
                                    <div className="dg-empty">
                                        <CalendarDays
                                            size={44}
                                            strokeWidth={1.5}
                                            style={{ color: "#004797" }}
                                        />
                                        <h3>
                                            Planifica tu próxima visita a DeSego
                                        </h3>
                                        <p
                                            style={{
                                                fontSize: "13px",
                                                maxWidth: "380px",
                                                margin: "6px auto 18px",
                                            }}
                                        >
                                            Asegura tu mesa en nuestro salón de
                                            Huaycán con confirmación inmediata.
                                        </p>
                                        <Link
                                            href="/reservar"
                                            className="dg-button"
                                            style={{ background: "#004797" }}
                                        >
                                            Reservar mesa{" "}
                                            <ArrowUpRight size={15} />
                                        </Link>
                                    </div>
                                )}
                            </section>
                        )}

                        {/* ============================================================ */}

                        {/* ============================================================ */}

                        {/* ============================================================ */}

                        {/* ============================================================ */}

                        {/* ============================================================ */}
                        {/* TAB 6: DIRECCIONES DE ENTREGA                                */}
                        {/* ============================================================ */}
                        {tab === "addresses" && (
                            <section className="dg-account-section dg-account-columns">
                                <div>
                                    <div
                                        className="dg-account-section-head"
                                        style={{ marginBottom: "16px" }}
                                    >
                                        <h2>Mis direcciones</h2>
                                    </div>

                                    {account.addresses.map((item) => (
                                        <article
                                            className="dg-address-card"
                                            key={item.id}
                                        >
                                            <div
                                                style={{
                                                    background: "#f0f6ff",
                                                    color: "#004797",
                                                    padding: "10px",
                                                    borderRadius: "10px",
                                                }}
                                            >
                                                <MapPin size={20} />
                                            </div>
                                            <div style={{ flex: 1 }}>
                                                <div
                                                    style={{
                                                        display: "flex",
                                                        alignItems: "center",
                                                        gap: "8px",
                                                        flexWrap: "wrap",
                                                    }}
                                                >
                                                    <strong>
                                                        {item.label}
                                                    </strong>
                                                    {item.is_default ? (
                                                        <span className="dg-badge-default">
                                                            Predeterminada
                                                        </span>
                                                    ) : (
                                                        <button
                                                            type="button"
                                                            className="dg-text-button"
                                                            style={{
                                                                fontSize:
                                                                    "11px",
                                                                padding:
                                                                    "0 4px",
                                                            }}
                                                            onClick={() =>
                                                                router.post(
                                                                    `/cuenta/direcciones/${item.id}/predeterminada`,
                                                                )
                                                            }
                                                        >
                                                            Hacer predeterminada
                                                        </button>
                                                    )}
                                                </div>
                                                <p
                                                    style={{
                                                        margin: "4px 0 2px",
                                                    }}
                                                >
                                                    {item.address_line},{" "}
                                                    {item.district}
                                                </p>
                                                <small>
                                                    {item.reference ||
                                                        "Sin referencia registrada"}
                                                </small>
                                                {item.phone && (
                                                    <small
                                                        style={{
                                                            display: "block",
                                                            color: "#004797",
                                                        }}
                                                    >
                                                        Teléfono: {item.phone}
                                                    </small>
                                                )}
                                            </div>
                                            <div
                                                style={{
                                                    display: "flex",
                                                    alignItems: "center",
                                                    gap: "6px",
                                                }}
                                            >
                                                <button
                                                    type="button"
                                                    className="dg-btn-outline"
                                                    style={{
                                                        padding: "7px 11px",
                                                        color: "#004797",
                                                        borderColor: "#bfdbfe",
                                                    }}
                                                    aria-label={`Editar ${item.label}`}
                                                    title="Editar dirección"
                                                    onClick={() => {
                                                        address.setData({
                                                            id: item.id,
                                                            label:
                                                                item.label ||
                                                                "Casa",
                                                            address_line:
                                                                item.address_line ||
                                                                "",
                                                            district:
                                                                item.district ||
                                                                "Ate",
                                                            reference:
                                                                item.reference ||
                                                                "",
                                                            phone: (
                                                                item.phone ||
                                                                account.customer
                                                                    .phone ||
                                                                ""
                                                            )
                                                                .replace(
                                                                    /\D/g,
                                                                    "",
                                                                )
                                                                .slice(0, 9),
                                                            latitude:
                                                                item.latitude ??
                                                                "",
                                                            longitude:
                                                                item.longitude ??
                                                                "",
                                                            is_default: Boolean(
                                                                item.is_default,
                                                            ),
                                                        });
                                                    }}
                                                >
                                                    <Pencil size={14} />
                                                </button>
                                                <button
                                                    type="button"
                                                    className="dg-btn-outline"
                                                    style={{
                                                        padding: "7px 11px",
                                                        color: "#b91c1c",
                                                        borderColor: "#fca5a5",
                                                    }}
                                                    aria-label={`Eliminar ${item.label}`}
                                                    title="Eliminar dirección"
                                                    onClick={() =>
                                                        requestAccountConfirmation(
                                                            {
                                                                title: "Eliminar dirección",
                                                                message: `¿Deseas eliminar la dirección "${item.label}"? Esta acción no se puede deshacer.`,
                                                                confirmLabel:
                                                                    "Sí, eliminar dirección",
                                                                onConfirm: () =>
                                                                    router.delete(
                                                                        `/cuenta/direcciones/${item.id}`,
                                                                        {
                                                                            preserveScroll: true,
                                                                        },
                                                                    ),
                                                            },
                                                        )
                                                    }
                                                >
                                                    <Trash2 size={14} />
                                                </button>
                                            </div>
                                        </article>
                                    ))}

                                    {!account.addresses.length && (
                                        <div
                                            className="dg-empty"
                                            style={{ padding: "24px 16px" }}
                                        >
                                            <MapPin
                                                size={34}
                                                strokeWidth={1.5}
                                                style={{ color: "#004797" }}
                                            />
                                            <p
                                                style={{
                                                    margin: "6px 0 0",
                                                    fontSize: "13px",
                                                }}
                                            >
                                                Aún no tienes direcciones
                                                registradas.
                                            </p>
                                        </div>
                                    )}
                                </div>

                                {/* FORM: AGREGAR O EDITAR DIRECCIÓN CON MAPA */}
                                <form
                                    className="dg-form dg-account-form"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        address.post("/cuenta/direcciones", {
                                            preserveScroll: true,
                                            onSuccess: () =>
                                                address.setData({
                                                    id: "",
                                                    label: "Casa",
                                                    address_line: "",
                                                    district: "Ate",
                                                    reference: "",
                                                    phone: (
                                                        account.customer
                                                            .phone || ""
                                                    )
                                                        .replace(/\D/g, "")
                                                        .slice(0, 9),
                                                    latitude: "",
                                                    longitude: "",
                                                    is_default: false,
                                                }),
                                        });
                                    }}
                                >
                                    <div
                                        style={{
                                            display: "flex",
                                            justifyContent: "space-between",
                                            alignItems: "center",
                                            gap: "8px",
                                        }}
                                    >
                                        <h3 style={{ margin: 0 }}>
                                            {address.data.id
                                                ? "Editar dirección"
                                                : "Nueva dirección"}
                                        </h3>
                                        {address.data.id && (
                                            <button
                                                type="button"
                                                className="dg-btn-outline"
                                                style={{
                                                    fontSize: "12px",
                                                    padding: "5px 10px",
                                                }}
                                                onClick={() =>
                                                    address.setData({
                                                        id: "",
                                                        label: "Casa",
                                                        address_line: "",
                                                        district: "Ate",
                                                        reference: "",
                                                        phone: (
                                                            account.customer
                                                                .phone || ""
                                                        )
                                                            .replace(/\D/g, "")
                                                            .slice(0, 9),
                                                        latitude: "",
                                                        longitude: "",
                                                        is_default: false,
                                                    })
                                                }
                                            >
                                                Cancelar edición
                                            </button>
                                        )}
                                    </div>
                                    <ErrorList errors={address.errors} />

                                    <label>
                                        Etiqueta de la dirección
                                        <input
                                            required
                                            placeholder="Ej. Casa, Trabajo, Huaycán Zona A"
                                            value={address.data.label}
                                            onChange={(e) =>
                                                address.setData(
                                                    "label",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>

                                    <label>
                                        Dirección completa (Av., Jr., UCV, Lote,
                                        Calle)
                                        <input
                                            required
                                            placeholder="Ej. UCV 24, Lote 8, Zona A, Huaycán"
                                            value={address.data.address_line}
                                            onChange={(e) =>
                                                address.setData(
                                                    "address_line",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>

                                    <label>
                                        Distrito / Zona
                                        <input
                                            required
                                            placeholder="Ej. Ate / Huaycán"
                                            value={address.data.district}
                                            onChange={(e) =>
                                                address.setData(
                                                    "district",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>

                                    <label>
                                        Teléfono de contacto para delivery (9
                                        dígitos)
                                        <input
                                            type="tel"
                                            inputMode="numeric"
                                            maxLength={9}
                                            required
                                            placeholder="Ej. 987654321"
                                            value={address.data.phone}
                                            onChange={(e) =>
                                                address.setData(
                                                    "phone",
                                                    e.target.value
                                                        .replace(/\D/g, "")
                                                        .slice(0, 9),
                                                )
                                            }
                                        />
                                    </label>

                                    <div style={{ margin: "10px 0" }}>
                                        <InteractiveMap
                                            mode="delivery"
                                            height={180}
                                            latitude={
                                                address.data.latitude
                                                    ? Number(
                                                          address.data.latitude,
                                                      )
                                                    : null
                                            }
                                            longitude={
                                                address.data.longitude
                                                    ? Number(
                                                          address.data
                                                              .longitude,
                                                      )
                                                    : null
                                            }
                                            onLocationChange={(lat, lng) => {
                                                address.setData((d) => ({
                                                    ...d,
                                                    latitude: lat,
                                                    longitude: lng,
                                                }));
                                            }}
                                        />
                                    </div>

                                    <label>
                                        Referencia para encontrar tu domicilio
                                        <textarea
                                            rows={3}
                                            maxLength={255}
                                            placeholder="Ej. Portón blanco frente al parque, casa de dos pisos junto a la bodega..."
                                            value={address.data.reference}
                                            onChange={(e) =>
                                                address.setData(
                                                    "reference",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <small style={{ color: "#64748b" }}>
                                            Agrega un punto de referencia, color
                                            del portón, piso o indicación útil
                                            para el repartidor.
                                        </small>
                                    </label>

                                    <label
                                        className="dg-checkbox-row"
                                        style={{
                                            display: "inline-flex",
                                            flexDirection: "row",
                                            alignItems: "center",
                                            gap: "10px",
                                            cursor: "pointer",
                                            marginTop: "8px",
                                        }}
                                    >
                                        <input
                                            type="checkbox"
                                            checked={address.data.is_default}
                                            onChange={(e) =>
                                                address.setData(
                                                    "is_default",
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
                                                margin: 0,
                                                accentColor: "#004797",
                                                cursor: "pointer",
                                                flexShrink: 0,
                                                borderRadius: "4px",
                                                boxShadow: "none",
                                            }}
                                        />
                                        <span
                                            style={{
                                                fontSize: "13px",
                                                color: "#1e293b",
                                                fontWeight: 500,
                                            }}
                                        >
                                            Marcar como dirección predeterminada
                                        </span>
                                    </label>

                                    <button
                                        className="dg-button"
                                        disabled={address.processing}
                                        style={{
                                            width: "100%",
                                            marginTop: "14px",
                                            background: "#004797",
                                        }}
                                    >
                                        {address.data.id ? (
                                            <Check size={16} />
                                        ) : (
                                            <Plus size={16} />
                                        )}{" "}
                                        {address.data.id
                                            ? "Actualizar dirección"
                                            : "Guardar dirección"}
                                    </button>
                                </form>
                            </section>
                        )}

                        {/* ============================================================ */}
                        {/* TAB 6B: MÉTODOS DE PAGO GUARDADOS                            */}
                        {/* ============================================================ */}
                        {tab === "payments" && (
                            <section className="dg-account-section dg-account-columns">
                                <div>
                                    <div
                                        className="dg-account-section-head"
                                        style={{ marginBottom: "12px" }}
                                    >
                                        <h2>Métodos de pago</h2>
                                    </div>
                                    <p
                                        style={{
                                            fontSize: "13px",
                                            color: "#64748b",
                                            margin: "0 0 18px",
                                            lineHeight: 1.5,
                                        }}
                                    >
                                        Elige cómo prefieres pagar. Puedes
                                        cambiarlo al hacer tu pedido.
                                    </p>

                                    {/* CATÁLOGO ORDENADO DE LOS 5 MÉTODOS OFICIALES */}
                                    <div
                                        style={{
                                            display: "grid",
                                            gap: "10px",
                                            marginBottom: "22px",
                                        }}
                                    >
                                        {(
                                            account.payment_method_options || [
                                                {
                                                    type: "cash",
                                                    code: "Pago en efectivo",
                                                    title: "Efectivo exacto",
                                                    scope_label:
                                                        "Al recibir o en caja",
                                                    description:
                                                        "Paga al recoger o recibir tu pedido.",
                                                },
                                                {
                                                    type: "cash_change",
                                                    code: "Efectivo con vuelto",
                                                    title: "Efectivo con vuelto",
                                                    scope_label:
                                                        "Entrega a domicilio",
                                                    description:
                                                        "Indica el billete y llevaremos tu vuelto.",
                                                },
                                                {
                                                    type: "card_delivery",
                                                    code: "Tarjeta al repartidor",
                                                    title: "Tarjeta con POS (Delivery)",
                                                    scope_label:
                                                        "POS a domicilio",
                                                    description:
                                                        "Paga con tarjeta al recibir tu pedido.",
                                                },
                                                {
                                                    type: "card_pickup",
                                                    code: "Tarjeta al recoger",
                                                    title: "Tarjeta en local (Recojo)",
                                                    scope_label: "POS en caja",
                                                    description:
                                                        "Paga con tarjeta al recoger tu pedido.",
                                                },
                                                {
                                                    type: "yape",
                                                    code: "Yape/Plin",
                                                    title: "Yape / Plin",
                                                    scope_label:
                                                        "Billetera digital",
                                                    description:
                                                        "Paga con Yape o Plin; confirmaremos el pago.",
                                                },
                                                {
                                                    type: "niubiz",
                                                    code: "Niubiz",
                                                    title: "Tarjeta online (Niubiz)",
                                                    scope_label:
                                                        "Pasarela web 3DS",
                                                    description:
                                                        "Paga en línea con tarjeta en el checkout de Niubiz.",
                                                },
                                            ]
                                        ).map((opt) => {
                                            const savedMatch = (
                                                account.payment_methods || []
                                            ).find((m) => m.type === opt.type);
                                            const isSelectedInForm =
                                                paymentMethodForm.data.type ===
                                                opt.type;
                                            const isCardOption = [
                                                "card_pickup",
                                                "card_delivery",
                                                "niubiz",
                                            ].includes(opt.type);

                                            return (
                                                <label
                                                    key={opt.type}
                                                    htmlFor={`account-payment-${opt.type}`}
                                                    className="account-payment-method-option"
                                                    style={{
                                                        display: "flex",
                                                        alignItems:
                                                            "flex-start",
                                                        gap: "12px",
                                                        padding: "14px 16px",
                                                        borderRadius: "12px",
                                                        border: isSelectedInForm
                                                            ? "2px solid #004797"
                                                            : savedMatch?.is_default
                                                              ? "1.5px solid #93c5fd"
                                                              : "1px solid #e2e8f0",
                                                        background:
                                                            isSelectedInForm
                                                                ? "#f8fbff"
                                                                : "#ffffff",
                                                        cursor: "pointer",
                                                        transition:
                                                            "all 0.18s ease",
                                                    }}
                                                >
                                                    <input
                                                        id={`account-payment-${opt.type}`}
                                                        className="sr-only"
                                                        type="radio"
                                                        name="account-payment-method"
                                                        value={opt.type}
                                                        checked={
                                                            isSelectedInForm
                                                        }
                                                        onChange={() =>
                                                            paymentMethodForm.setData(
                                                                {
                                                                    id:
                                                                        savedMatch?.id ||
                                                                        "",
                                                                    type: opt.type,
                                                                    label:
                                                                        opt.type ===
                                                                        "cash_change"
                                                                            ? `Efectivo (Necesito vuelto de S/ ${savedMatch?.change_amount || paymentMethodForm.data.change_amount || "100"})`
                                                                            : opt.title,
                                                                    holder_name:
                                                                        savedMatch?.holder_name ||
                                                                        "",
                                                                    phone:
                                                                        savedMatch?.phone ||
                                                                        "",
                                                                    brand:
                                                                        savedMatch?.brand ||
                                                                        "Visa",
                                                                    last4:
                                                                        savedMatch?.last4 ||
                                                                        "",
                                                                    expiry:
                                                                        savedMatch?.expiry ||
                                                                        "",
                                                                    change_amount:
                                                                        savedMatch?.change_amount
                                                                            ? String(
                                                                                  savedMatch.change_amount,
                                                                              )
                                                                            : paymentMethodForm
                                                                                  .data
                                                                                  .change_amount ||
                                                                              "100",
                                                                    notes:
                                                                        savedMatch?.notes ||
                                                                        "",
                                                                    is_default:
                                                                        savedMatch
                                                                            ? Boolean(
                                                                                  savedMatch.is_default,
                                                                              )
                                                                            : true,
                                                                },
                                                            )
                                                        }
                                                    />
                                                    <div
                                                        style={{
                                                            background:
                                                                opt.type ===
                                                                "niubiz"
                                                                    ? "#eff6ff"
                                                                    : isCardOption
                                                                      ? "#f0f9ff"
                                                                      : "#f0fdf4",
                                                            color:
                                                                opt.type ===
                                                                "niubiz"
                                                                    ? "#004797"
                                                                    : isCardOption
                                                                      ? "#0369a1"
                                                                      : "#15803d",
                                                            padding: "10px",
                                                            borderRadius:
                                                                "12px",
                                                            display: "grid",
                                                            placeItems:
                                                                "center",
                                                            flexShrink: 0,
                                                        }}
                                                    >
                                                        {opt.type ===
                                                        "niubiz" ? (
                                                            <ShieldCheck
                                                                size={20}
                                                            />
                                                        ) : isCardOption ? (
                                                            <CreditCard
                                                                size={20}
                                                            />
                                                        ) : (
                                                            <Wallet size={20} />
                                                        )}
                                                    </div>
                                                    <div style={{ flex: 1 }}>
                                                        <div
                                                            style={{
                                                                display: "flex",
                                                                alignItems:
                                                                    "center",
                                                                justifyContent:
                                                                    "space-between",
                                                                gap: "8px",
                                                                flexWrap:
                                                                    "wrap",
                                                            }}
                                                        >
                                                            <strong
                                                                style={{
                                                                    fontSize:
                                                                        "14px",
                                                                    color: "#0f172a",
                                                                }}
                                                            >
                                                                {opt.title}
                                                            </strong>
                                                            <span
                                                                style={{
                                                                    fontSize:
                                                                        "11px",
                                                                    fontWeight: 700,
                                                                    color: "#004797",
                                                                    background:
                                                                        "#eff6ff",
                                                                    border: "1px solid #dbeafe",
                                                                    padding:
                                                                        "2px 9px",
                                                                    borderRadius:
                                                                        "999px",
                                                                }}
                                                            >
                                                                {
                                                                    opt.scope_label
                                                                }
                                                            </span>
                                                        </div>
                                                        <p
                                                            style={{
                                                                margin: "4px 0 0",
                                                                fontSize:
                                                                    "12px",
                                                                color: "#64748b",
                                                                lineHeight: 1.45,
                                                            }}
                                                        >
                                                            {opt.description}
                                                        </p>
                                                        {savedMatch && (
                                                            <div
                                                                style={{
                                                                    display:
                                                                        "flex",
                                                                    alignItems:
                                                                        "center",
                                                                    gap: "8px",
                                                                    marginTop:
                                                                        "8px",
                                                                    flexWrap:
                                                                        "wrap",
                                                                }}
                                                            >
                                                                {savedMatch.is_default ? (
                                                                    <span className="dg-badge-default">
                                                                        ✓
                                                                        Predeterminado
                                                                        en tu
                                                                        cuenta
                                                                    </span>
                                                                ) : (
                                                                    <span
                                                                        style={{
                                                                            fontSize:
                                                                                "11px",
                                                                            fontWeight: 700,
                                                                            color: "#0f766e",
                                                                            background:
                                                                                "#f0fdfa",
                                                                            padding:
                                                                                "2px 8px",
                                                                            borderRadius:
                                                                                "999px",
                                                                        }}
                                                                    >
                                                                        Guardado
                                                                    </span>
                                                                )}
                                                                {savedMatch.change_amount && (
                                                                    <span
                                                                        style={{
                                                                            fontSize:
                                                                                "11px",
                                                                            fontWeight: 700,
                                                                            color: "#334155",
                                                                            background:
                                                                                "#f1f5f9",
                                                                            padding:
                                                                                "2px 8px",
                                                                            borderRadius:
                                                                                "999px",
                                                                        }}
                                                                    >
                                                                        Vuelto
                                                                        de S/{" "}
                                                                        {Number(
                                                                            savedMatch.change_amount,
                                                                        ).toFixed(
                                                                            2,
                                                                        )}
                                                                    </span>
                                                                )}
                                                            </div>
                                                        )}
                                                    </div>
                                                </label>
                                            );
                                        })}
                                    </div>

                                    {/* LISTA DE MÉTODOS GUARDADOS DEL CLIENTE */}
                                    {(account.payment_methods || []).length >
                                        0 && (
                                        <>
                                            <h3
                                                style={{
                                                    fontSize: "14px",
                                                    fontWeight: 800,
                                                    color: "#0f172a",
                                                    margin: "0 0 10px",
                                                }}
                                            >
                                                Mis métodos guardados (
                                                {account.payment_methods.length}
                                                )
                                            </h3>
                                            {(
                                                account.payment_methods || []
                                            ).map((pm) => {
                                                const scopeText =
                                                    pm.scope_label ||
                                                    (pm.type === "card_pickup"
                                                        ? "Recoger"
                                                        : pm.type ===
                                                                "card_delivery" ||
                                                            pm.type ===
                                                                "cash_change"
                                                          ? "Entrega a domicilio"
                                                          : pm.type === "niubiz"
                                                            ? "App o Web · Niubiz"
                                                            : "Recoger, Entrega a domicilio");

                                                return (
                                                    <article
                                                        className="dg-address-card"
                                                        key={pm.id}
                                                    >
                                                        <div
                                                            style={{
                                                                background:
                                                                    "#f0f6ff",
                                                                color: "#004797",
                                                                padding: "10px",
                                                                borderRadius:
                                                                    "10px",
                                                                display: "grid",
                                                                placeItems:
                                                                    "center",
                                                            }}
                                                        >
                                                            {[
                                                                "card_pickup",
                                                                "card_delivery",
                                                                "niubiz",
                                                                "card",
                                                                "pos",
                                                            ].includes(
                                                                pm.type,
                                                            ) ? (
                                                                <CreditCard
                                                                    size={20}
                                                                />
                                                            ) : (
                                                                <Wallet
                                                                    size={20}
                                                                />
                                                            )}
                                                        </div>
                                                        <div
                                                            style={{ flex: 1 }}
                                                        >
                                                            <div
                                                                style={{
                                                                    display:
                                                                        "flex",
                                                                    alignItems:
                                                                        "center",
                                                                    gap: "8px",
                                                                    flexWrap:
                                                                        "wrap",
                                                                }}
                                                            >
                                                                <strong>
                                                                    {pm.label}
                                                                </strong>
                                                                <span
                                                                    style={{
                                                                        fontSize:
                                                                            "11px",
                                                                        fontWeight: 700,
                                                                        color: "#004797",
                                                                        background:
                                                                            "#eff6ff",
                                                                        padding:
                                                                            "2px 8px",
                                                                        borderRadius:
                                                                            "999px",
                                                                    }}
                                                                >
                                                                    {scopeText}
                                                                </span>
                                                                {pm.is_default ? (
                                                                    <span className="dg-badge-default">
                                                                        Predeterminado
                                                                    </span>
                                                                ) : (
                                                                    <button
                                                                        type="button"
                                                                        className="dg-text-button"
                                                                        style={{
                                                                            fontSize:
                                                                                "11px",
                                                                            padding:
                                                                                "0 4px",
                                                                        }}
                                                                        onClick={() =>
                                                                            router.post(
                                                                                `/cuenta/metodos-pago/${pm.id}/predeterminado`,
                                                                                {},
                                                                                {
                                                                                    preserveScroll: true,
                                                                                },
                                                                            )
                                                                        }
                                                                    >
                                                                        Hacer
                                                                        predeterminado
                                                                    </button>
                                                                )}
                                                            </div>
                                                            {pm.change_amount && (
                                                                <small
                                                                    style={{
                                                                        display:
                                                                            "block",
                                                                        color: "#0f172a",
                                                                        fontWeight: 700,
                                                                        marginTop:
                                                                            "3px",
                                                                    }}
                                                                >
                                                                    Necesito
                                                                    vuelto de:
                                                                    S/{" "}
                                                                    {Number(
                                                                        pm.change_amount,
                                                                    ).toFixed(
                                                                        2,
                                                                    )}
                                                                </small>
                                                            )}
                                                            {pm.notes && (
                                                                <small
                                                                    style={{
                                                                        display:
                                                                            "block",
                                                                        color: "#64748b",
                                                                        marginTop:
                                                                            "2px",
                                                                    }}
                                                                >
                                                                    {pm.notes}
                                                                </small>
                                                            )}
                                                        </div>
                                                        <div
                                                            style={{
                                                                display: "flex",
                                                                alignItems:
                                                                    "center",
                                                                gap: "6px",
                                                            }}
                                                        >
                                                            <button
                                                                type="button"
                                                                className="dg-btn-outline"
                                                                style={{
                                                                    padding:
                                                                        "7px 11px",
                                                                    color: "#004797",
                                                                    borderColor:
                                                                        "#bfdbfe",
                                                                }}
                                                                aria-label={`Editar ${pm.label}`}
                                                                title="Editar método de pago"
                                                                onClick={() =>
                                                                    paymentMethodForm.setData(
                                                                        {
                                                                            id: pm.id,
                                                                            type:
                                                                                pm.type ||
                                                                                "cash",
                                                                            label:
                                                                                pm.label ||
                                                                                "Pago en efectivo",
                                                                            holder_name:
                                                                                pm.holder_name ||
                                                                                "",
                                                                            phone:
                                                                                pm.phone ||
                                                                                "",
                                                                            brand:
                                                                                pm.brand ||
                                                                                "Visa",
                                                                            last4:
                                                                                pm.last4 ||
                                                                                "",
                                                                            expiry:
                                                                                pm.expiry ||
                                                                                "",
                                                                            change_amount:
                                                                                pm.change_amount
                                                                                    ? String(
                                                                                          pm.change_amount,
                                                                                      )
                                                                                    : "100",
                                                                            notes:
                                                                                pm.notes ||
                                                                                "",
                                                                            is_default:
                                                                                Boolean(
                                                                                    pm.is_default,
                                                                                ),
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                <Pencil
                                                                    size={14}
                                                                />
                                                            </button>
                                                            <button
                                                                type="button"
                                                                className="dg-btn-outline"
                                                                style={{
                                                                    padding:
                                                                        "7px 11px",
                                                                    color: "#b91c1c",
                                                                    borderColor:
                                                                        "#fca5a5",
                                                                }}
                                                                aria-label={`Eliminar ${pm.label}`}
                                                                title="Eliminar método de pago"
                                                                onClick={() =>
                                                                    requestAccountConfirmation(
                                                                        {
                                                                            title: "Eliminar método de pago",
                                                                            message: `¿Deseas quitar "${pm.label}" de tus métodos guardados?`,
                                                                            confirmLabel:
                                                                                "Sí, eliminar",
                                                                            onConfirm:
                                                                                () =>
                                                                                    router.delete(
                                                                                        `/cuenta/metodos-pago/${pm.id}`,
                                                                                        {
                                                                                            preserveScroll: true,
                                                                                        },
                                                                                    ),
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                <Trash2
                                                                    size={14}
                                                                />
                                                            </button>
                                                        </div>
                                                    </article>
                                                );
                                            })}
                                        </>
                                    )}
                                </div>

                                {/* FORMULARIO SIMPLE, ELEGANTE Y REAL PARA GUARDAR EL MÉTODO DE PAGO */}
                                <form
                                    className="dg-form dg-account-form"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        paymentMethodForm.post(
                                            "/cuenta/metodos-pago",
                                            {
                                                preserveScroll: true,
                                            },
                                        );
                                    }}
                                >
                                    <div
                                        style={{
                                            display: "flex",
                                            justifyContent: "space-between",
                                            alignItems: "center",
                                            gap: "8px",
                                        }}
                                    >
                                        <h3 style={{ margin: 0 }}>
                                            {paymentMethodForm.data.id
                                                ? "Actualizar método seleccionado"
                                                : "Configurar método de pago"}
                                        </h3>
                                        {paymentMethodForm.data.id && (
                                            <button
                                                type="button"
                                                className="dg-btn-outline"
                                                style={{
                                                    fontSize: "12px",
                                                    padding: "5px 10px",
                                                }}
                                                onClick={() =>
                                                    paymentMethodForm.setData({
                                                        id: "",
                                                        type: "cash",
                                                        label: "Pago en efectivo",
                                                        holder_name: "",
                                                        phone: "",
                                                        brand: "Visa",
                                                        last4: "",
                                                        expiry: "",
                                                        change_amount: "100",
                                                        notes: "",
                                                        is_default: true,
                                                    })
                                                }
                                            >
                                                Nuevo
                                            </button>
                                        )}
                                    </div>
                                    <ErrorList
                                        errors={paymentMethodForm.errors}
                                    />

                                    <label>
                                        Método de pago
                                        <select
                                            value={paymentMethodForm.data.type}
                                            onChange={(e) => {
                                                const nextType = e.target.value;
                                                const titlesByType: Record<
                                                    string,
                                                    string
                                                > = {
                                                    cash: "Efectivo exacto",
                                                    cash_change: `Efectivo con vuelto (S/ ${paymentMethodForm.data.change_amount || "100"})`,
                                                    card_delivery:
                                                        "Tarjeta con POS (Delivery)",
                                                    card_pickup:
                                                        "Tarjeta en local (Recojo)",
                                                    yape: "Yape",
                                                    plin: "Plin",
                                                    card: "Tarjeta personal",
                                                    niubiz: "Tarjeta online (Niubiz)",
                                                };
                                                paymentMethodForm.setData({
                                                    ...paymentMethodForm.data,
                                                    type: nextType,
                                                    label:
                                                        titlesByType[
                                                            nextType
                                                        ] || "Efectivo exacto",
                                                });
                                            }}
                                        >
                                            <option value="cash">
                                                Efectivo exacto (Recojo o
                                                Delivery)
                                            </option>
                                            <option value="cash_change">
                                                Efectivo con vuelto (Delivery)
                                            </option>
                                            <option value="yape">
                                                Yape (Billetera digital)
                                            </option>
                                            <option value="plin">
                                                Plin (Billetera digital)
                                            </option>
                                            <option value="card">
                                                Tarjeta guardada (Referencia)
                                            </option>
                                            <option value="card_delivery">
                                                Tarjeta con POS (Delivery)
                                            </option>
                                            <option value="card_pickup">
                                                Tarjeta en local (Recojo)
                                            </option>
                                            <option value="niubiz">
                                                Tarjeta online (Niubiz web 3DS)
                                            </option>
                                        </select>
                                    </label>

                                    <div
                                        style={{
                                            padding: "10px 14px",
                                            borderRadius: "12px",
                                            background: "#f8fafc",
                                            border: "1px solid #e2e8f0",
                                            fontSize: "12px",
                                            color: "#334155",
                                            lineHeight: 1.5,
                                        }}
                                    >
                                        {paymentMethodForm.data.type ===
                                            "cash" && (
                                            <>
                                                <strong
                                                    style={{
                                                        color: "#004797",
                                                        display: "block",
                                                        marginBottom: "2px",
                                                    }}
                                                >
                                                    Disponible en: Recoger y
                                                    Delivery
                                                </strong>
                                                Paga al recoger o recibir tu
                                                pedido.
                                            </>
                                        )}
                                        {paymentMethodForm.data.type ===
                                            "cash_change" && (
                                            <>
                                                <strong
                                                    style={{
                                                        color: "#004797",
                                                        display: "block",
                                                        marginBottom: "2px",
                                                    }}
                                                >
                                                    Disponible en: Delivery
                                                </strong>
                                                Indica el billete y llevaremos
                                                tu vuelto.
                                            </>
                                        )}
                                        {paymentMethodForm.data.type ===
                                            "card_delivery" && (
                                            <>
                                                <strong
                                                    style={{
                                                        color: "#004797",
                                                        display: "block",
                                                        marginBottom: "2px",
                                                    }}
                                                >
                                                    Disponible en: Delivery
                                                </strong>
                                                Paga con tarjeta al recibir tu
                                                pedido.
                                            </>
                                        )}
                                        {paymentMethodForm.data.type ===
                                            "card_pickup" && (
                                            <>
                                                <strong
                                                    style={{
                                                        color: "#004797",
                                                        display: "block",
                                                        marginBottom: "2px",
                                                    }}
                                                >
                                                    Disponible en: Recojo en
                                                    local
                                                </strong>
                                                Paga con tarjeta al recoger tu
                                                pedido.
                                            </>
                                        )}
                                        {paymentMethodForm.data.type ===
                                            "yape" && (
                                            <>
                                                <strong
                                                    style={{
                                                        color: "#004797",
                                                        display: "block",
                                                        marginBottom: "2px",
                                                    }}
                                                >
                                                    Disponible en: Recoger y
                                                    Delivery
                                                </strong>
                                                Paga con Yape o Plin;
                                                confirmaremos el pago.
                                            </>
                                        )}
                                        {paymentMethodForm.data.type ===
                                            "niubiz" && (
                                            <>
                                                <strong
                                                    style={{
                                                        color: "#004797",
                                                        display: "block",
                                                        marginBottom: "2px",
                                                    }}
                                                >
                                                    Disponible en: Web y App
                                                    oficial
                                                </strong>
                                                Paga en línea con tarjeta en el
                                                checkout seguro de Niubiz.
                                            </>
                                        )}
                                    </div>

                                    {paymentMethodForm.data.type ===
                                        "cash_change" && (
                                        <div
                                            style={{
                                                display: "grid",
                                                gap: "8px",
                                            }}
                                        >
                                            <label style={{ marginBottom: 0 }}>
                                                Necesito vuelto de (S/)
                                                <div
                                                    style={{
                                                        display: "flex",
                                                        gap: "8px",
                                                        flexWrap: "wrap",
                                                        marginTop: "6px",
                                                        marginBottom: "6px",
                                                    }}
                                                >
                                                    {[
                                                        "20",
                                                        "50",
                                                        "100",
                                                        "200",
                                                    ].map((bill) => (
                                                        <button
                                                            key={bill}
                                                            type="button"
                                                            onClick={() =>
                                                                paymentMethodForm.setData(
                                                                    {
                                                                        ...paymentMethodForm.data,
                                                                        change_amount:
                                                                            bill,
                                                                        label: `Efectivo con vuelto (S/ ${bill})`,
                                                                    },
                                                                )
                                                            }
                                                            style={{
                                                                padding:
                                                                    "6px 14px",
                                                                borderRadius:
                                                                    "999px",
                                                                fontSize:
                                                                    "12px",
                                                                fontWeight: 700,
                                                                cursor: "pointer",
                                                                border:
                                                                    paymentMethodForm
                                                                        .data
                                                                        .change_amount ===
                                                                    bill
                                                                        ? "1.5px solid #004797"
                                                                        : "1px solid #cbd5e1",
                                                                background:
                                                                    paymentMethodForm
                                                                        .data
                                                                        .change_amount ===
                                                                    bill
                                                                        ? "#004797"
                                                                        : "#ffffff",
                                                                color:
                                                                    paymentMethodForm
                                                                        .data
                                                                        .change_amount ===
                                                                    bill
                                                                        ? "#ffffff"
                                                                        : "#334155",
                                                            }}
                                                        >
                                                            S/ {bill}
                                                        </button>
                                                    ))}
                                                </div>
                                                <input
                                                    type="number"
                                                    min="10"
                                                    max="500"
                                                    step="1"
                                                    required
                                                    placeholder="Ej. 100"
                                                    value={
                                                        paymentMethodForm.data
                                                            .change_amount
                                                    }
                                                    onChange={(e) => {
                                                        const val =
                                                            e.target.value;
                                                        paymentMethodForm.setData(
                                                            {
                                                                ...paymentMethodForm.data,
                                                                change_amount:
                                                                    val,
                                                                label: val
                                                                    ? `Efectivo con vuelto (S/ ${val})`
                                                                    : "Efectivo con vuelto",
                                                            },
                                                        );
                                                    }}
                                                />
                                            </label>
                                        </div>
                                    )}

                                    {(paymentMethodForm.data.type === "yape" ||
                                        paymentMethodForm.data.type ===
                                            "plin") && (
                                        <div className="dg-form-grid">
                                            <label>
                                                Celular afiliado (9 dígitos)
                                                <input
                                                    type="tel"
                                                    inputMode="numeric"
                                                    maxLength={9}
                                                    placeholder="Ej. 987654321"
                                                    value={
                                                        paymentMethodForm.data
                                                            .phone
                                                    }
                                                    onChange={(e) =>
                                                        paymentMethodForm.setData(
                                                            "phone",
                                                            e.target.value
                                                                .replace(
                                                                    /\D/g,
                                                                    "",
                                                                )
                                                                .slice(0, 9),
                                                        )
                                                    }
                                                />
                                            </label>
                                            <label>
                                                Titular (opcional)
                                                <input
                                                    maxLength={80}
                                                    placeholder="Nombre del titular"
                                                    value={
                                                        paymentMethodForm.data
                                                            .holder_name
                                                    }
                                                    onChange={(e) =>
                                                        paymentMethodForm.setData(
                                                            "holder_name",
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </label>
                                        </div>
                                    )}

                                    {paymentMethodForm.data.type === "card" && (
                                        <div
                                            style={{
                                                display: "grid",
                                                gap: "10px",
                                            }}
                                        >
                                            <div className="dg-form-grid">
                                                <label>
                                                    Marca de tarjeta
                                                    <select
                                                        value={
                                                            paymentMethodForm
                                                                .data.brand
                                                        }
                                                        onChange={(e) =>
                                                            paymentMethodForm.setData(
                                                                "brand",
                                                                e.target.value,
                                                            )
                                                        }
                                                    >
                                                        <option value="Visa">
                                                            Visa
                                                        </option>
                                                        <option value="Mastercard">
                                                            Mastercard
                                                        </option>
                                                        <option value="Amex">
                                                            American Express
                                                        </option>
                                                        <option value="Diners">
                                                            Diners Club
                                                        </option>
                                                    </select>
                                                </label>
                                                <label>
                                                    Últimos 4 dígitos
                                                    <input
                                                        inputMode="numeric"
                                                        maxLength={4}
                                                        placeholder="4242"
                                                        value={
                                                            paymentMethodForm
                                                                .data.last4
                                                        }
                                                        onChange={(e) =>
                                                            paymentMethodForm.setData(
                                                                "last4",
                                                                e.target.value
                                                                    .replace(
                                                                        /\D/g,
                                                                        "",
                                                                    )
                                                                    .slice(
                                                                        0,
                                                                        4,
                                                                    ),
                                                            )
                                                        }
                                                    />
                                                </label>
                                            </div>
                                            <div className="dg-form-grid">
                                                <label>
                                                    Titular de la tarjeta
                                                    <input
                                                        maxLength={80}
                                                        placeholder="Como aparece en la tarjeta"
                                                        value={
                                                            paymentMethodForm
                                                                .data
                                                                .holder_name
                                                        }
                                                        onChange={(e) =>
                                                            paymentMethodForm.setData(
                                                                "holder_name",
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </label>
                                                <label>
                                                    Vencimiento (MM/AA)
                                                    <input
                                                        maxLength={5}
                                                        placeholder="12/28"
                                                        value={
                                                            paymentMethodForm
                                                                .data.expiry
                                                        }
                                                        onChange={(e) =>
                                                            paymentMethodForm.setData(
                                                                "expiry",
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </label>
                                            </div>
                                        </div>
                                    )}

                                    <label>
                                        Indicaciones adicionales (opcional)
                                        <input
                                            maxLength={160}
                                            placeholder="Ej. Timbrar en el 2do piso, llevar POS con batería..."
                                            value={paymentMethodForm.data.notes}
                                            onChange={(e) =>
                                                paymentMethodForm.setData(
                                                    "notes",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>

                                    <label
                                        className="dg-checkbox-row"
                                        style={{
                                            display: "inline-flex",
                                            flexDirection: "row",
                                            alignItems: "center",
                                            gap: "10px",
                                            cursor: "pointer",
                                            marginTop: "8px",
                                        }}
                                    >
                                        <input
                                            type="checkbox"
                                            checked={
                                                paymentMethodForm.data
                                                    .is_default
                                            }
                                            onChange={(e) =>
                                                paymentMethodForm.setData(
                                                    "is_default",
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
                                                margin: 0,
                                                accentColor: "#004797",
                                                cursor: "pointer",
                                                flexShrink: 0,
                                                borderRadius: "4px",
                                                boxShadow: "none",
                                            }}
                                        />
                                        <span
                                            style={{
                                                fontSize: "13px",
                                                color: "#1e293b",
                                                fontWeight: 500,
                                            }}
                                        >
                                            Establecer como mi método de pago
                                            predeterminado
                                        </span>
                                    </label>

                                    <button
                                        className="dg-button"
                                        disabled={paymentMethodForm.processing}
                                        style={{
                                            width: "100%",
                                            marginTop: "14px",
                                            background: "#004797",
                                        }}
                                    >
                                        <Check size={16} />{" "}
                                        {paymentMethodForm.data.id
                                            ? "Actualizar método de pago"
                                            : "Guardar método de pago"}
                                    </button>
                                </form>
                            </section>
                        )}

                        {/* ============================================================ */}

                        {/* ============================================================ */}

                        {tab === "favorites" && (
                            <section className="dg-account-section">
                                <div className="dg-account-section-head">
                                    <div>
                                        <h2>Mis favoritos</h2>
                                        <p>
                                            Tus platos preferidos quedan
                                            sincronizados con tu cuenta.
                                        </p>
                                    </div>
                                    <span>
                                        {account.favorites.length} platos
                                    </span>
                                </div>
                                {account.favorites.length === 0 ? (
                                    <div className="dg-account-empty">
                                        <Heart size={24} />
                                        <h3>Aún no guardaste favoritos</h3>
                                        <p>
                                            Marca el corazón en la carta para
                                            encontrar tus platos aquí.
                                        </p>
                                        <Link
                                            href="/carta"
                                            className="dg-button"
                                        >
                                            Ver la carta{" "}
                                            <ArrowUpRight size={16} />
                                        </Link>
                                    </div>
                                ) : (
                                    <div
                                        style={{
                                            display: "grid",
                                            gridTemplateColumns:
                                                "repeat(auto-fill, minmax(220px, 1fr))",
                                            gap: "14px",
                                        }}
                                    >
                                        {account.favorites.map((product) => (
                                            <article
                                                key={product.id}
                                                style={{
                                                    background: "#fff",
                                                    border: "1px solid #e2e8f0",
                                                    borderRadius: "16px",
                                                    overflow: "hidden",
                                                }}
                                            >
                                                {product.image_url ||
                                                product.image ? (
                                                    <img
                                                        src={
                                                            product.image_url ||
                                                            product.image ||
                                                            ""
                                                        }
                                                        alt={product.name}
                                                        loading="lazy"
                                                        style={{
                                                            width: "100%",
                                                            height: "150px",
                                                            objectFit: "cover",
                                                        }}
                                                    />
                                                ) : null}
                                                <div
                                                    style={{ padding: "14px" }}
                                                >
                                                    <h3
                                                        style={{
                                                            margin: "0 0 6px",
                                                        }}
                                                    >
                                                        {product.name}
                                                    </h3>
                                                    <p
                                                        style={{
                                                            color: "#64748b",
                                                            margin: "0 0 12px",
                                                        }}
                                                    >
                                                        {product.category ||
                                                            "Carta DESEGO"}
                                                    </p>
                                                    <strong>
                                                        S/{" "}
                                                        {Number(
                                                            product.price,
                                                        ).toFixed(2)}
                                                    </strong>
                                                    <button
                                                        type="button"
                                                        className="dg-btn-outline"
                                                        aria-label={`Quitar ${product.name} de favoritos`}
                                                        disabled={
                                                            favoriteBusyId ===
                                                            product.id
                                                        }
                                                        onClick={() =>
                                                            void toggleAccountFavorite(
                                                                product.id,
                                                            )
                                                        }
                                                        style={{
                                                            width: "100%",
                                                            marginTop: "12px",
                                                        }}
                                                    >
                                                        <Heart size={15} />{" "}
                                                        Quitar de favoritos
                                                    </button>
                                                </div>
                                            </article>
                                        ))}
                                    </div>
                                )}
                            </section>
                        )}

                        {tab === "reviews" && (
                            <section className="dg-account-section">
                                <div className="dg-account-section-head">
                                    <div>
                                        <h2>Mis reseñas</h2>
                                        <p>
                                            Cuéntanos cómo estuvo tu
                                            experiencia.
                                        </p>
                                    </div>
                                </div>
                                {deliveredOrdersForReview.length > 0 && (
                                    <form
                                        className="dg-form dg-account-form"
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            reviewForm.post("/cuenta/resenas", {
                                                preserveScroll: true,
                                                onSuccess: () => {
                                                    reviewForm.reset("comment");
                                                    router.reload({
                                                        only: ["account"],
                                                    });
                                                },
                                            });
                                        }}
                                        style={{ marginBottom: "22px" }}
                                    >
                                        <h3>Calificar un pedido entregado</h3>
                                        <ErrorList errors={reviewForm.errors} />
                                        <label>
                                            Pedido
                                            <select
                                                value={reviewForm.data.order_id}
                                                onChange={(event) => {
                                                    const orderId = Number(
                                                        event.target.value,
                                                    );
                                                    const order =
                                                        deliveredOrdersForReview.find(
                                                            (item) =>
                                                                item.id ===
                                                                orderId,
                                                        );
                                                    const productId =
                                                        order?.items?.find(
                                                            (item) =>
                                                                !(
                                                                    order.reviewed_product_ids ||
                                                                    []
                                                                ).includes(
                                                                    item.product_id,
                                                                ),
                                                        )?.product_id || 0;
                                                    reviewForm.setData({
                                                        ...reviewForm.data,
                                                        order_id: orderId,
                                                        product_id: productId,
                                                    });
                                                }}
                                            >
                                                {deliveredOrdersForReview.map(
                                                    (order) => (
                                                        <option
                                                            key={order.id}
                                                            value={order.id}
                                                        >
                                                            {order.order_number}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        </label>
                                        <label>
                                            Plato
                                            <select
                                                value={
                                                    reviewForm.data.product_id
                                                }
                                                onChange={(event) =>
                                                    reviewForm.setData(
                                                        "product_id",
                                                        Number(
                                                            event.target.value,
                                                        ),
                                                    )
                                                }
                                            >
                                                {(
                                                    deliveredOrdersForReview.find(
                                                        (order) =>
                                                            order.id ===
                                                            reviewForm.data
                                                                .order_id,
                                                    )?.items || []
                                                ).map((item) => (
                                                    <option
                                                        key={item.product_id}
                                                        value={item.product_id}
                                                    >
                                                        {item.product_name}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                        <label>
                                            Calificación
                                            <select
                                                value={reviewForm.data.rating}
                                                onChange={(event) =>
                                                    reviewForm.setData(
                                                        "rating",
                                                        Number(
                                                            event.target.value,
                                                        ),
                                                    )
                                                }
                                            >
                                                {[5, 4, 3, 2, 1].map(
                                                    (rating) => (
                                                        <option
                                                            key={rating}
                                                            value={rating}
                                                        >
                                                            {"★".repeat(rating)}{" "}
                                                            ({rating}/5)
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        </label>
                                        <label>
                                            Tu comentario
                                            <textarea
                                                required
                                                minLength={4}
                                                maxLength={500}
                                                value={reviewForm.data.comment}
                                                onChange={(event) =>
                                                    reviewForm.setData(
                                                        "comment",
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                        <button
                                            className="dg-button"
                                            disabled={reviewForm.processing}
                                        >
                                            <Star size={16} /> Enviar reseña
                                        </button>
                                    </form>
                                )}
                                {(account.reviews || []).length === 0 ? (
                                    <p className="dg-account-empty">
                                        Aún no tienes reseñas. Podrás calificar
                                        tus pedidos entregados aquí.
                                    </p>
                                ) : (
                                    <div
                                        style={{ display: "grid", gap: "12px" }}
                                    >
                                        {account.reviews.map((review) => (
                                            <article
                                                key={review.id}
                                                className="dg-account-card"
                                            >
                                                <div
                                                    style={{
                                                        display: "flex",
                                                        justifyContent:
                                                            "space-between",
                                                        gap: "12px",
                                                    }}
                                                >
                                                    <strong>
                                                        {review.product_name ||
                                                            "Plato DESEGO"}
                                                    </strong>
                                                    <span
                                                        aria-label={`${review.rating} de 5 estrellas`}
                                                    >
                                                        {"★".repeat(
                                                            review.rating,
                                                        )}
                                                    </span>
                                                </div>
                                                <p>{review.comment}</p>
                                                <small>
                                                    {review.status ||
                                                        "Publicada"}
                                                </small>
                                            </article>
                                        ))}
                                    </div>
                                )}
                            </section>
                        )}

                        {tab === "support" && (
                            <section className="dg-account-section">
                                <div className="dg-account-section-head">
                                    <div>
                                        <h2>Ayuda y soporte</h2>
                                        <p>
                                            Escríbenos y continúa la
                                            conversación desde aquí.
                                        </p>
                                    </div>
                                </div>
                                <form
                                    className="dg-form dg-account-form"
                                    onSubmit={(event) => {
                                        event.preventDefault();
                                        supportForm.post("/cuenta/soporte", {
                                            preserveScroll: true,
                                            onSuccess: () => {
                                                supportForm.reset();
                                                router.reload({
                                                    only: ["account"],
                                                });
                                            },
                                        });
                                    }}
                                    style={{ marginBottom: "22px" }}
                                >
                                    <h3>Nueva solicitud</h3>
                                    <ErrorList errors={supportForm.errors} />
                                    <label>
                                        Asunto
                                        <input
                                            required
                                            minLength={4}
                                            maxLength={180}
                                            value={supportForm.data.subject}
                                            onChange={(event) =>
                                                supportForm.setData(
                                                    "subject",
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <div className="dg-form-grid">
                                        <label>
                                            Categoría
                                            <select
                                                value={
                                                    supportForm.data.category
                                                }
                                                onChange={(event) =>
                                                    supportForm.setData(
                                                        "category",
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="orders">
                                                    Pedidos
                                                </option>
                                                <option value="reservations">
                                                    Reservas
                                                </option>
                                                <option value="loyalty">
                                                    Club DESEGO
                                                </option>
                                                <option value="billing">
                                                    Pagos y comprobantes
                                                </option>
                                                <option value="access">
                                                    Acceso a la cuenta
                                                </option>
                                                <option value="other">
                                                    Otro
                                                </option>
                                            </select>
                                        </label>
                                        <label>
                                            Prioridad
                                            <select
                                                value={
                                                    supportForm.data.priority
                                                }
                                                onChange={(event) =>
                                                    supportForm.setData(
                                                        "priority",
                                                        event.target.value,
                                                    )
                                                }
                                            >
                                                <option value="low">
                                                    Baja
                                                </option>
                                                <option value="normal">
                                                    Normal
                                                </option>
                                                <option value="high">
                                                    Alta
                                                </option>
                                            </select>
                                        </label>
                                    </div>
                                    <label>
                                        Mensaje
                                        <textarea
                                            required
                                            minLength={5}
                                            maxLength={2000}
                                            value={supportForm.data.message}
                                            onChange={(event) =>
                                                supportForm.setData(
                                                    "message",
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <button
                                        className="dg-button"
                                        disabled={supportForm.processing}
                                    >
                                        <CircleHelp size={16} /> Enviar
                                        solicitud
                                    </button>
                                </form>
                                <div style={{ display: "grid", gap: "14px" }}>
                                    {(account.tickets || []).map((ticket) => (
                                        <article
                                            key={ticket.id}
                                            className="dg-account-card"
                                        >
                                            <div
                                                style={{
                                                    display: "flex",
                                                    justifyContent:
                                                        "space-between",
                                                    gap: "12px",
                                                    flexWrap: "wrap",
                                                }}
                                            >
                                                <strong>
                                                    {ticket.ticket_number} ·{" "}
                                                    {ticket.subject}
                                                </strong>
                                                <span>{ticket.status}</span>
                                            </div>
                                            <div
                                                style={{
                                                    display: "grid",
                                                    gap: "8px",
                                                    margin: "12px 0",
                                                }}
                                            >
                                                {(ticket.messages || []).map(
                                                    (message) => (
                                                        <p key={message.id}>
                                                            <strong>
                                                                {
                                                                    message.author_name
                                                                }
                                                                :{" "}
                                                            </strong>
                                                            {message.message}
                                                        </p>
                                                    ),
                                                )}
                                            </div>
                                            {replyingTicketId === ticket.id ? (
                                                <form
                                                    onSubmit={(event) => {
                                                        event.preventDefault();
                                                        const message = (
                                                            supportReplyDrafts[
                                                                ticket.id
                                                            ] || ""
                                                        ).trim();
                                                        if (!message) return;
                                                        router.post(
                                                            `/cuenta/soporte/${ticket.id}/responder`,
                                                            { message },
                                                            {
                                                                preserveScroll: true,
                                                                onSuccess:
                                                                    () => {
                                                                        setSupportReplyDrafts(
                                                                            (
                                                                                current,
                                                                            ) => ({
                                                                                ...current,
                                                                                [ticket.id]:
                                                                                    "",
                                                                            }),
                                                                        );
                                                                        setReplyingTicketId(
                                                                            null,
                                                                        );
                                                                        router.reload(
                                                                            {
                                                                                only: [
                                                                                    "account",
                                                                                ],
                                                                            },
                                                                        );
                                                                    },
                                                            },
                                                        );
                                                    }}
                                                >
                                                    <label>
                                                        Respuesta
                                                        <textarea
                                                            required
                                                            minLength={2}
                                                            maxLength={2000}
                                                            value={
                                                                supportReplyDrafts[
                                                                    ticket.id
                                                                ] || ""
                                                            }
                                                            onChange={(event) =>
                                                                setSupportReplyDrafts(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [ticket.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                        />
                                                    </label>
                                                    <button className="dg-button">
                                                        <Send size={15} />{" "}
                                                        Enviar respuesta
                                                    </button>
                                                </form>
                                            ) : (
                                                <button
                                                    type="button"
                                                    className="dg-btn-outline"
                                                    onClick={() =>
                                                        setReplyingTicketId(
                                                            ticket.id,
                                                        )
                                                    }
                                                >
                                                    <Send size={15} /> Responder
                                                </button>
                                            )}
                                        </article>
                                    ))}
                                </div>
                            </section>
                        )}

                        {/* ============================================================ */}
                        {/* MI PERFIL, SEGURIDAD Y AJUSTES                              */}
                        {/* ============================================================ */}
                        {tab === "profile" && (
                            <section className="dg-account-section">
                                <div
                                    className="dg-account-card"
                                    style={{ marginBottom: "18px" }}
                                >
                                    <h2>
                                        <Mail size={18} /> Verificación de
                                        correo
                                    </h2>
                                    <p>
                                        {account.customer.email ||
                                            auth?.user?.email ||
                                            "No hay un correo asociado a tu cuenta."}
                                    </p>
                                    {account.customer.email_verified_at ? (
                                        <output>Correo verificado</output>
                                    ) : (
                                        <>
                                            <button
                                                type="button"
                                                className="dg-btn-outline"
                                                disabled={verificationSending}
                                                onClick={() =>
                                                    void sendEmailVerificationCode()
                                                }
                                            >
                                                <Mail size={15} />
                                                {verificationSending
                                                    ? "Enviando código…"
                                                    : "Enviar código de verificación"}
                                            </button>
                                            {verificationNotice && (
                                                <output
                                                    style={{
                                                        display: "block",
                                                        marginTop: "8px",
                                                    }}
                                                >
                                                    {verificationNotice}
                                                </output>
                                            )}
                                            {verificationCodeSent && (
                                                <form
                                                    className="dg-form"
                                                    onSubmit={(event) => {
                                                        event.preventDefault();
                                                        verifyCodeForm.transform(
                                                            (data) => ({
                                                                ...data,
                                                                channel:
                                                                    "email",
                                                            }),
                                                        );
                                                        verifyCodeForm.post(
                                                            "/cuenta/verificacion/confirmar",
                                                            {
                                                                preserveScroll: true,
                                                                onSuccess:
                                                                    () => {
                                                                        verifyCodeForm.reset(
                                                                            "code",
                                                                        );
                                                                        setVerificationCodeSent(
                                                                            false,
                                                                        );
                                                                        setVerificationNotice(
                                                                            "Correo verificado correctamente.",
                                                                        );
                                                                        router.reload(
                                                                            {
                                                                                only: [
                                                                                    "account",
                                                                                ],
                                                                            },
                                                                        );
                                                                    },
                                                            },
                                                        );
                                                    }}
                                                    style={{
                                                        marginTop: "12px",
                                                    }}
                                                >
                                                    <ErrorList
                                                        errors={
                                                            verifyCodeForm.errors
                                                        }
                                                    />
                                                    <label>
                                                        Código de verificación
                                                        <input
                                                            required
                                                            minLength={4}
                                                            maxLength={12}
                                                            autoComplete="one-time-code"
                                                            value={
                                                                verifyCodeForm
                                                                    .data.code
                                                            }
                                                            onChange={(event) =>
                                                                verifyCodeForm.setData(
                                                                    "code",
                                                                    event.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                    </label>
                                                    <button
                                                        className="dg-button"
                                                        disabled={
                                                            verifyCodeForm.processing
                                                        }
                                                    >
                                                        Confirmar correo
                                                    </button>
                                                </form>
                                            )}
                                        </>
                                    )}
                                </div>
                                <div className="dg-account-columns">
                                    {/* COLUMNA 1: DATOS PERSONALES Y PREFERENCIAS */}
                                    <div>
                                        <form
                                            className="dg-form dg-account-form dg-profile-details"
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                profile.post("/cuenta/perfil", {
                                                    forceFormData: true,
                                                    preserveScroll: true,
                                                });
                                            }}
                                        >
                                            <h2>Datos personales</h2>
                                            <ErrorList
                                                errors={profile.errors}
                                            />

                                            <div
                                                style={{
                                                    display: "flex",
                                                    alignItems: "center",
                                                    gap: "14px",
                                                    padding: "12px 14px",
                                                    borderRadius: "14px",
                                                    background: "#f8fafc",
                                                    border: "1px solid #e2e8f0",
                                                    marginBottom: "14px",
                                                }}
                                            >
                                                <div
                                                    className="dg-user-avatar-circle"
                                                    style={{
                                                        width: "54px",
                                                        height: "54px",
                                                        fontSize: "20px",
                                                        overflow: "hidden",
                                                        flexShrink: 0,
                                                    }}
                                                >
                                                    {activeAvatarUrl ? (
                                                        <img
                                                            src={
                                                                activeAvatarUrl
                                                            }
                                                            alt={
                                                                account.customer
                                                                    .full_name ||
                                                                "Cliente DeSego"
                                                            }
                                                            style={{
                                                                width: "100%",
                                                                height: "100%",
                                                                objectFit:
                                                                    "cover",
                                                                borderRadius:
                                                                    "50%",
                                                            }}
                                                        />
                                                    ) : (
                                                        (
                                                            account.customer
                                                                .full_name ||
                                                            "C"
                                                        )
                                                            .charAt(0)
                                                            .toUpperCase()
                                                    )}
                                                </div>
                                                <div
                                                    style={{
                                                        flex: 1,
                                                        minWidth: 0,
                                                    }}
                                                >
                                                    <strong
                                                        style={{
                                                            display: "block",
                                                            fontSize: "13px",
                                                            color: "#0f172a",
                                                        }}
                                                    >
                                                        Foto de perfil
                                                        (opcional)
                                                    </strong>
                                                    <small
                                                        style={{
                                                            display: "block",
                                                            color: "#64748b",
                                                            marginBottom: "6px",
                                                        }}
                                                    >
                                                        Formatos permitidos:
                                                        JPG, PNG o WebP (máx. 3
                                                        MB)
                                                    </small>
                                                    <input
                                                        type="file"
                                                        accept=".jpg,.jpeg,.png,.webp"
                                                        style={{
                                                            fontSize: "12px",
                                                            padding: "4px 0",
                                                            border: "none",
                                                            background:
                                                                "transparent",
                                                            boxShadow: "none",
                                                        }}
                                                        onChange={(e) => {
                                                            const file =
                                                                e.target
                                                                    .files?.[0] ||
                                                                null;
                                                            profile.setData(
                                                                "avatar",
                                                                file,
                                                            );
                                                            if (file) {
                                                                setProfileAvatarPreview(
                                                                    (prev) => {
                                                                        if (
                                                                            prev &&
                                                                            prev.startsWith(
                                                                                "blob:",
                                                                            )
                                                                        ) {
                                                                            URL.revokeObjectURL(
                                                                                prev,
                                                                            );
                                                                        }
                                                                        return URL.createObjectURL(
                                                                            file,
                                                                        );
                                                                    },
                                                                );
                                                            } else {
                                                                setProfileAvatarPreview(
                                                                    (prev) => {
                                                                        if (
                                                                            prev &&
                                                                            prev.startsWith(
                                                                                "blob:",
                                                                            )
                                                                        ) {
                                                                            URL.revokeObjectURL(
                                                                                prev,
                                                                            );
                                                                        }
                                                                        return null;
                                                                    },
                                                                );
                                                            }
                                                        }}
                                                    />
                                                </div>
                                            </div>

                                            <div className="dg-profile-document-fields">
                                                <label>
                                                    Tipo de documento
                                                    <select
                                                        value={
                                                            profile.data
                                                                .document_type
                                                        }
                                                        onChange={(e) => {
                                                            const nextType =
                                                                e.target.value;
                                                            const rawNum =
                                                                String(
                                                                    profile.data
                                                                        .document_number ||
                                                                        "",
                                                                );
                                                            const nextNum =
                                                                nextType ===
                                                                "SIN_DOCUMENTO"
                                                                    ? ""
                                                                    : nextType ===
                                                                        "DNI"
                                                                      ? rawNum
                                                                            .replace(
                                                                                /\D/g,
                                                                                "",
                                                                            )
                                                                            .slice(
                                                                                0,
                                                                                8,
                                                                            )
                                                                      : nextType ===
                                                                          "RUC"
                                                                        ? rawNum
                                                                              .replace(
                                                                                  /\D/g,
                                                                                  "",
                                                                              )
                                                                              .slice(
                                                                                  0,
                                                                                  11,
                                                                              )
                                                                        : rawNum
                                                                              .replace(
                                                                                  /[^a-zA-Z0-9-]/g,
                                                                                  "",
                                                                              )
                                                                              .toUpperCase()
                                                                              .slice(
                                                                                  0,
                                                                                  12,
                                                                              );
                                                            profile.setData({
                                                                ...profile.data,
                                                                document_type:
                                                                    nextType,
                                                                document_number:
                                                                    nextNum,
                                                            });
                                                        }}
                                                    >
                                                        <option value="DNI">
                                                            DNI (8 dígitos)
                                                        </option>
                                                        <option value="RUC">
                                                            RUC (11 dígitos)
                                                        </option>
                                                        <option value="CE">
                                                            Carné de extranjería
                                                        </option>
                                                        <option value="PASAPORTE">
                                                            Pasaporte
                                                        </option>
                                                        <option value="OTRO">
                                                            Otro
                                                        </option>
                                                        <option value="SIN_DOCUMENTO">
                                                            Sin documento
                                                        </option>
                                                    </select>
                                                </label>
                                                <label>
                                                    {profile.data
                                                        .document_type === "DNI"
                                                        ? "N.° de DNI (8 dígitos)"
                                                        : profile.data
                                                                .document_type ===
                                                            "RUC"
                                                          ? "N.° de RUC (11 dígitos)"
                                                          : "N.° de documento"}
                                                    <div
                                                        style={{
                                                            display: "flex",
                                                            gap: "8px",
                                                            alignItems:
                                                                "center",
                                                        }}
                                                    >
                                                        <input
                                                            disabled={
                                                                profile.data
                                                                    .document_type ===
                                                                "SIN_DOCUMENTO"
                                                            }
                                                            inputMode={
                                                                [
                                                                    "DNI",
                                                                    "RUC",
                                                                ].includes(
                                                                    profile.data
                                                                        .document_type,
                                                                )
                                                                    ? "numeric"
                                                                    : "text"
                                                            }
                                                            maxLength={
                                                                profile.data
                                                                    .document_type ===
                                                                "DNI"
                                                                    ? 8
                                                                    : profile
                                                                            .data
                                                                            .document_type ===
                                                                        "RUC"
                                                                      ? 11
                                                                      : 12
                                                            }
                                                            placeholder={
                                                                profile.data
                                                                    .document_type ===
                                                                "SIN_DOCUMENTO"
                                                                    ? "No aplica"
                                                                    : profile
                                                                            .data
                                                                            .document_type ===
                                                                        "DNI"
                                                                      ? "8 dígitos numéricos"
                                                                      : profile
                                                                              .data
                                                                              .document_type ===
                                                                          "RUC"
                                                                        ? "11 dígitos numéricos"
                                                                        : "Máx. 12 caracteres"
                                                            }
                                                            value={
                                                                profile.data
                                                                    .document_type ===
                                                                "SIN_DOCUMENTO"
                                                                    ? ""
                                                                    : profile
                                                                          .data
                                                                          .document_number
                                                            }
                                                            onChange={(e) => {
                                                                const docType =
                                                                    profile.data
                                                                        .document_type;
                                                                const raw =
                                                                    e.target
                                                                        .value;
                                                                const sanitized =
                                                                    docType ===
                                                                    "DNI"
                                                                        ? raw
                                                                              .replace(
                                                                                  /\D/g,
                                                                                  "",
                                                                              )
                                                                              .slice(
                                                                                  0,
                                                                                  8,
                                                                              )
                                                                        : docType ===
                                                                            "RUC"
                                                                          ? raw
                                                                                .replace(
                                                                                    /\D/g,
                                                                                    "",
                                                                                )
                                                                                .slice(
                                                                                    0,
                                                                                    11,
                                                                                )
                                                                          : raw
                                                                                .replace(
                                                                                    /[^a-zA-Z0-9-]/g,
                                                                                    "",
                                                                                )
                                                                                .toUpperCase()
                                                                                .slice(
                                                                                    0,
                                                                                    12,
                                                                                );
                                                                profile.setData(
                                                                    "document_number",
                                                                    sanitized,
                                                                );
                                                            }}
                                                            style={{ flex: 1 }}
                                                        />
                                                    </div>
                                                </label>
                                            </div>
                                            {["DNI", "RUC"].includes(
                                                profile.data.document_type,
                                            ) && (
                                                <div
                                                    style={{
                                                        display: "flex",
                                                        alignItems: "center",
                                                        gap: "10px",
                                                        flexWrap: "wrap",
                                                        margin: "8px 0 14px",
                                                    }}
                                                >
                                                    <button
                                                        type="button"
                                                        className="dg-btn-outline"
                                                        disabled={docLookupBusy}
                                                        onClick={() =>
                                                            void lookupCustomerDocument()
                                                        }
                                                    >
                                                        {docLookupBusy
                                                            ? "Consultando documento…"
                                                            : "Consultar documento"}
                                                    </button>
                                                    {docLookupNotice && (
                                                        <output>
                                                            {docLookupNotice}
                                                        </output>
                                                    )}
                                                </div>
                                            )}
                                            <label>
                                                {profile.data.document_type ===
                                                "RUC"
                                                    ? "Razón Social"
                                                    : "Nombres y apellidos"}
                                                <input
                                                    required
                                                    autoComplete="name"
                                                    value={profile.data.name}
                                                    onChange={(e) =>
                                                        profile.setData(
                                                            "name",
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </label>

                                            <label>
                                                Fecha de nacimiento
                                                <input
                                                    type="date"
                                                    value={
                                                        profile.data.birth_date
                                                    }
                                                    onChange={(e) =>
                                                        profile.setData(
                                                            "birth_date",
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </label>

                                            <label>
                                                Teléfono / Celular (9 dígitos)
                                                <input
                                                    type="tel"
                                                    inputMode="numeric"
                                                    maxLength={9}
                                                    required
                                                    placeholder="Ej. 987654321"
                                                    value={profile.data.phone}
                                                    onChange={(e) =>
                                                        profile.setData(
                                                            "phone",
                                                            e.target.value
                                                                .replace(
                                                                    /\D/g,
                                                                    "",
                                                                )
                                                                .slice(0, 9),
                                                        )
                                                    }
                                                />
                                            </label>

                                            <label>
                                                Correo electrónico (cuenta
                                                principal)
                                                <input
                                                    disabled
                                                    value={
                                                        account.customer
                                                            .email || ""
                                                    }
                                                />
                                            </label>

                                            <button
                                                className="dg-button"
                                                disabled={profile.processing}
                                                style={{
                                                    width: "100%",
                                                    marginTop: "16px",
                                                    background: "#004797",
                                                }}
                                            >
                                                Guardar cambios{" "}
                                                <ArrowRight size={16} />
                                            </button>
                                        </form>

                                        {/* PREFERENCIAS DEL SERVICIO */}
                                        <form
                                            className="dg-form dg-account-form dg-profile-preferences"
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                preferencesForm.post(
                                                    "/cuenta/preferencias",
                                                );
                                            }}
                                        >
                                            <h2>Preferencias</h2>

                                            <div className="dg-switch-row">
                                                <div>
                                                    <strong>
                                                        Correos de confirmación
                                                        de pedido
                                                    </strong>
                                                    <small
                                                        style={{
                                                            display: "block",
                                                            color: "#64748b",
                                                        }}
                                                    >
                                                        Recibir constancias y
                                                        actualizaciones de
                                                        estado.
                                                    </small>
                                                </div>
                                                <input
                                                    type="checkbox"
                                                    role="switch"
                                                    aria-label="Correos de confirmación de pedido"
                                                    aria-checked={
                                                        preferencesForm.data
                                                            .order_emails
                                                    }
                                                    checked={
                                                        preferencesForm.data
                                                            .order_emails
                                                    }
                                                    onChange={(e) =>
                                                        preferencesForm.setData(
                                                            "order_emails",
                                                            e.target.checked,
                                                        )
                                                    }
                                                />
                                            </div>

                                            <div className="dg-switch-row">
                                                <div>
                                                    <strong>
                                                        Promociones y novedades
                                                        Club DeSego
                                                    </strong>
                                                    <small
                                                        style={{
                                                            display: "block",
                                                            color: "#64748b",
                                                        }}
                                                    >
                                                        Beneficios exclusivos y
                                                        platos de temporada.
                                                    </small>
                                                </div>
                                                <input
                                                    type="checkbox"
                                                    role="switch"
                                                    aria-label="Promociones y novedades Club DeSego"
                                                    aria-checked={
                                                        preferencesForm.data
                                                            .promo_emails
                                                    }
                                                    checked={
                                                        preferencesForm.data
                                                            .promo_emails
                                                    }
                                                    onChange={(e) =>
                                                        preferencesForm.setData(
                                                            "promo_emails",
                                                            e.target.checked,
                                                        )
                                                    }
                                                />
                                            </div>

                                            <div className="dg-switch-row">
                                                <div>
                                                    <strong>
                                                        Notificaciones en
                                                        navegador web
                                                    </strong>
                                                    <small
                                                        style={{
                                                            display: "block",
                                                            color: "#64748b",
                                                        }}
                                                    >
                                                        Alertas cuando tu pedido
                                                        esté listo o en reparto.
                                                    </small>
                                                </div>
                                                <input
                                                    type="checkbox"
                                                    role="switch"
                                                    aria-label="Notificaciones en navegador web"
                                                    aria-checked={
                                                        preferencesForm.data
                                                            .desktop_notifications
                                                    }
                                                    checked={
                                                        preferencesForm.data
                                                            .desktop_notifications
                                                    }
                                                    onChange={(e) =>
                                                        preferencesForm.setData(
                                                            "desktop_notifications",
                                                            e.target.checked,
                                                        )
                                                    }
                                                />
                                            </div>

                                            <label
                                                style={{ marginTop: "16px" }}
                                            >
                                                Método de pago habitual
                                                preferido
                                                <select
                                                    value={
                                                        preferencesForm.data
                                                            .preferred_payment
                                                    }
                                                    onChange={(e) =>
                                                        preferencesForm.setData(
                                                            "preferred_payment",
                                                            e.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="Pago en efectivo">
                                                        Pago en efectivo
                                                        (Recoger, Entrega a
                                                        domicilio)
                                                    </option>
                                                    <option value="Tarjeta al recoger">
                                                        Pago con Tarjeta al
                                                        recoger el pedido
                                                        (Recoger)
                                                    </option>
                                                    <option value="Tarjeta al repartidor">
                                                        Pago con tarjeta al
                                                        repartidor (Entrega a
                                                        domicilio)
                                                    </option>
                                                    {account.niubiz_available && (
                                                        <option value="Niubiz">
                                                            Pago con tarjeta en
                                                            el app o web con
                                                            Niubiz
                                                        </option>
                                                    )}
                                                    <option value="Efectivo con vuelto">
                                                        Efectivo (Necesito
                                                        vuelto de) (Entrega a
                                                        domicilio)
                                                    </option>
                                                </select>
                                            </label>

                                            <div
                                                style={{
                                                    marginTop: "12px",
                                                    padding: "10px 12px",
                                                    borderRadius: "12px",
                                                    background: "#f8fafc",
                                                    border: "1px solid #e2e8f0",
                                                    display: "flex",
                                                    justifyContent:
                                                        "space-between",
                                                    alignItems: "center",
                                                    gap: "10px",
                                                    flexWrap: "wrap",
                                                }}
                                            >
                                                <div>
                                                    <strong
                                                        style={{
                                                            fontSize: "12px",
                                                            color: "#0f172a",
                                                            display: "flex",
                                                            alignItems:
                                                                "center",
                                                            gap: "6px",
                                                        }}
                                                    >
                                                        <CreditCard
                                                            size={14}
                                                            color="#004797"
                                                        />{" "}
                                                        Métodos de pago
                                                        configurados (
                                                        {account.payment_methods
                                                            ?.length || 0}
                                                        )
                                                    </strong>
                                                    <small
                                                        style={{
                                                            color: "#64748b",
                                                            fontSize: "11px",
                                                        }}
                                                    >
                                                        Efectivo, Tarjeta al
                                                        recoger, Tarjeta al
                                                        repartidor o Niubiz.
                                                    </small>
                                                </div>
                                                <button
                                                    type="button"
                                                    className="dg-btn-outline"
                                                    style={{
                                                        fontSize: "11px",
                                                        padding: "6px 10px",
                                                    }}
                                                    onClick={() =>
                                                        selectSection(
                                                            "payments",
                                                        )
                                                    }
                                                >
                                                    Gestionar métodos{" "}
                                                    <ArrowRight size={12} />
                                                </button>
                                            </div>

                                            <button
                                                className="dg-button"
                                                disabled={
                                                    preferencesForm.processing
                                                }
                                                style={{
                                                    width: "100%",
                                                    marginTop: "16px",
                                                    background: "#004797",
                                                }}
                                            >
                                                Guardar preferencias{" "}
                                                <Check size={16} />
                                            </button>
                                        </form>
                                    </div>

                                    {/* CONTRASEÑA Y GESTIÓN DE CUENTA */}
                                    <div>
                                        {/* CAMBIAR CONTRASEÑA */}
                                        <form
                                            className="dg-form dg-account-form dg-profile-security"
                                            onSubmit={(e) => {
                                                e.preventDefault();
                                                passwordForm.post(
                                                    "/cuenta/password",
                                                    {
                                                        onSuccess: () =>
                                                            passwordForm.reset(),
                                                    },
                                                );
                                            }}
                                        >
                                            <h2>Seguridad y contraseña</h2>
                                            <ErrorList
                                                errors={passwordForm.errors}
                                            />

                                            <label>
                                                Contraseña actual
                                                <input
                                                    type="password"
                                                    required
                                                    placeholder="Ingresa tu clave actual"
                                                    value={
                                                        passwordForm.data
                                                            .current_password
                                                    }
                                                    onChange={(e) =>
                                                        passwordForm.setData(
                                                            "current_password",
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </label>

                                            <label>
                                                Nueva contraseña (mínimo 10
                                                caracteres)
                                                <input
                                                    type="password"
                                                    required
                                                    minLength={10}
                                                    placeholder="Ingresa tu nueva contraseña"
                                                    value={
                                                        passwordForm.data
                                                            .password
                                                    }
                                                    onChange={(e) =>
                                                        passwordForm.setData(
                                                            "password",
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </label>

                                            <label>
                                                Confirmar nueva contraseña
                                                <input
                                                    type="password"
                                                    required
                                                    minLength={10}
                                                    placeholder="Repite la nueva contraseña"
                                                    value={
                                                        passwordForm.data
                                                            .password_confirmation
                                                    }
                                                    onChange={(e) =>
                                                        passwordForm.setData(
                                                            "password_confirmation",
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </label>

                                            <button
                                                className="dg-button"
                                                disabled={
                                                    passwordForm.processing
                                                }
                                                style={{
                                                    width: "100%",
                                                    marginTop: "16px",
                                                    background: "#004797",
                                                }}
                                            >
                                                Actualizar contraseña{" "}
                                                <ShieldCheck size={16} />
                                            </button>
                                        </form>

                                        {/* VERIFICACIÓN DE CORREO (PARIDAD CON APP) */}
                                        <div
                                            className="dg-form dg-account-form"
                                            style={{ marginTop: "18px" }}
                                        >
                                            <h2>Verificación de correo</h2>
                                            {account.customer
                                                .email_verified_at ? (
                                                <div
                                                    style={{
                                                        display: "flex",
                                                        alignItems: "center",
                                                        gap: "8px",
                                                        color: "#15803d",
                                                        fontWeight: 700,
                                                        fontSize: "13px",
                                                    }}
                                                >
                                                    <Check size={16} /> Correo
                                                    electrónico verificado (
                                                    {account.customer.email})
                                                </div>
                                            ) : (
                                                <>
                                                    <p
                                                        style={{
                                                            fontSize: "13px",
                                                            color: "#64748b",
                                                            margin: "0 0 10px",
                                                        }}
                                                    >
                                                        Verifica tu correo para
                                                        proteger tu cuenta y
                                                        sincronizar tus puntos
                                                        Club DeSego.
                                                    </p>
                                                    {verificationNotice && (
                                                        <div
                                                            style={{
                                                                fontSize:
                                                                    "12px",
                                                                color: "#004797",
                                                                background:
                                                                    "#eff6ff",
                                                                padding:
                                                                    "8px 12px",
                                                                borderRadius:
                                                                    "10px",
                                                                marginBottom:
                                                                    "10px",
                                                            }}
                                                        >
                                                            {verificationNotice}
                                                        </div>
                                                    )}
                                                    <ErrorList
                                                        errors={
                                                            verifyCodeForm.errors
                                                        }
                                                    />
                                                    {verificationCodeSent ? (
                                                        <form
                                                            onSubmit={(e) => {
                                                                e.preventDefault();
                                                                verifyCodeForm.post(
                                                                    "/cuenta/verificacion/confirmar",
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                );
                                                            }}
                                                            style={{
                                                                display: "flex",
                                                                gap: "8px",
                                                            }}
                                                        >
                                                            <input
                                                                inputMode="numeric"
                                                                maxLength={8}
                                                                required
                                                                placeholder="Código de 6 dígitos"
                                                                value={
                                                                    verifyCodeForm
                                                                        .data
                                                                        .code
                                                                }
                                                                onChange={(e) =>
                                                                    verifyCodeForm.setData(
                                                                        "code",
                                                                        e.target.value
                                                                            .replace(
                                                                                /\D/g,
                                                                                "",
                                                                            )
                                                                            .slice(
                                                                                0,
                                                                                8,
                                                                            ),
                                                                    )
                                                                }
                                                                style={{
                                                                    flex: 1,
                                                                }}
                                                            />
                                                            <button
                                                                className="dg-button"
                                                                disabled={
                                                                    verifyCodeForm.processing
                                                                }
                                                                style={{
                                                                    background:
                                                                        "#004797",
                                                                }}
                                                            >
                                                                Confirmar
                                                            </button>
                                                        </form>
                                                    ) : (
                                                        <button
                                                            type="button"
                                                            className="dg-btn-outline"
                                                            disabled={
                                                                verificationSending
                                                            }
                                                            onClick={() =>
                                                                void sendEmailVerificationCode()
                                                            }
                                                        >
                                                            <Mail size={14} />{" "}
                                                            {verificationSending
                                                                ? "Enviando…"
                                                                : "Enviar código de verificación"}
                                                        </button>
                                                    )}
                                                </>
                                            )}
                                        </div>

                                        {/* DERECHOS ARCO — LEY N.º 29733 */}
                                        <div
                                            className="dg-form dg-account-form"
                                            style={{ marginTop: "18px" }}
                                        >
                                            <h2>
                                                Protección de Datos (Ley N.º
                                                29733)
                                            </h2>
                                            <p
                                                style={{
                                                    fontSize: "12px",
                                                    color: "#64748b",
                                                    margin: "0 0 10px",
                                                    lineHeight: 1.5,
                                                }}
                                            >
                                                Ejerce tus derechos ARCO
                                                (Acceso, Rectificación,
                                                Cancelación u Oposición) en
                                                cualquier momento.
                                            </p>
                                            <div
                                                style={{
                                                    display: "flex",
                                                    gap: "8px",
                                                    flexWrap: "wrap",
                                                }}
                                            >
                                                {[
                                                    [
                                                        "acceso",
                                                        "Solicitar acceso",
                                                    ],
                                                    [
                                                        "rectificacion",
                                                        "Rectificación",
                                                    ],
                                                    [
                                                        "oposicion",
                                                        "Oposición comercial",
                                                    ],
                                                ].map(([tipo, label]) => (
                                                    <button
                                                        key={tipo}
                                                        type="button"
                                                        className="dg-btn-outline"
                                                        style={{
                                                            fontSize: "12px",
                                                        }}
                                                        onClick={() =>
                                                            router.post(
                                                                "/cuenta/privacidad",
                                                                { tipo },
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        {label}
                                                    </button>
                                                ))}
                                            </div>
                                            {(account.solicitudes_privacidad
                                                ?.length ?? 0) > 0 && (
                                                <div
                                                    style={{
                                                        marginTop: "10px",
                                                        fontSize: "12px",
                                                        color: "#475569",
                                                    }}
                                                >
                                                    Solicitudes registradas:{" "}
                                                    <strong>
                                                        {
                                                            account
                                                                .solicitudes_privacidad
                                                                ?.length
                                                        }
                                                    </strong>
                                                </div>
                                            )}
                                        </div>

                                        {/* ZONA DE PELIGRO: DESACTIVAR O ELIMINAR CUENTA */}
                                        <div className="dg-danger-zone">
                                            <h4>Privacidad de la cuenta</h4>
                                            <p
                                                style={{
                                                    fontSize: "12px",
                                                    color: "#7f1d1d",
                                                    lineHeight: 1.5,
                                                    marginBottom: "14px",
                                                }}
                                            >
                                                Pausa temporalmente tu cuenta o
                                                solicita la eliminación
                                                definitiva de tus datos
                                                personales.
                                            </p>

                                            {showDeactivate ? (
                                                <form
                                                    onSubmit={(e) => {
                                                        e.preventDefault();
                                                        requestAccountConfirmation(
                                                            {
                                                                title: "Desactivar cuenta",
                                                                message:
                                                                    "¿Deseas desactivar temporalmente tu cuenta? Se cerrará tu sesión.",
                                                                confirmLabel:
                                                                    "Sí, desactivar cuenta",
                                                                onConfirm: () =>
                                                                    deactivateForm.post(
                                                                        "/cuenta/desactivar",
                                                                    ),
                                                            },
                                                        );
                                                    }}
                                                    style={{
                                                        marginBottom: "14px",
                                                    }}
                                                >
                                                    <ErrorList
                                                        errors={
                                                            deactivateForm.errors
                                                        }
                                                    />
                                                    <label
                                                        style={{
                                                            color: "#991b1b",
                                                        }}
                                                    >
                                                        Ingresa tu contraseña
                                                        para desactivar:
                                                        <input
                                                            type="password"
                                                            required
                                                            value={
                                                                deactivateForm
                                                                    .data
                                                                    .password
                                                            }
                                                            onChange={(e) =>
                                                                deactivateForm.setData(
                                                                    "password",
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                    </label>
                                                    <div
                                                        style={{
                                                            display: "flex",
                                                            gap: "10px",
                                                            marginTop: "12px",
                                                        }}
                                                    >
                                                        <button
                                                            type="submit"
                                                            className="dg-btn-danger"
                                                            disabled={
                                                                deactivateForm.processing
                                                            }
                                                        >
                                                            Confirmar
                                                            Desactivación
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="dg-btn-outline"
                                                            onClick={() =>
                                                                setShowDeactivate(
                                                                    false,
                                                                )
                                                            }
                                                        >
                                                            Cancelar
                                                        </button>
                                                    </div>
                                                </form>
                                            ) : showDeleteAccount ? (
                                                <form
                                                    onSubmit={(e) => {
                                                        e.preventDefault();
                                                        requestAccountConfirmation(
                                                            {
                                                                title: "Eliminar cuenta definitivamente",
                                                                message:
                                                                    "Esta acción anonimizará tus datos personales de forma irreversible. ¿Deseas continuar?",
                                                                confirmLabel:
                                                                    "Sí, eliminar definitivamente",
                                                                onConfirm: () =>
                                                                    deleteAccountForm.post(
                                                                        "/cuenta/eliminar",
                                                                    ),
                                                            },
                                                        );
                                                    }}
                                                >
                                                    <ErrorList
                                                        errors={
                                                            deleteAccountForm.errors
                                                        }
                                                    />
                                                    <label
                                                        style={{
                                                            color: "#991b1b",
                                                            display: "block",
                                                            marginBottom:
                                                                "10px",
                                                        }}
                                                    >
                                                        Contraseña actual:
                                                        <input
                                                            type="password"
                                                            required
                                                            value={
                                                                deleteAccountForm
                                                                    .data
                                                                    .password
                                                            }
                                                            onChange={(e) =>
                                                                deleteAccountForm.setData(
                                                                    "password",
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                    </label>
                                                    <label
                                                        style={{
                                                            color: "#991b1b",
                                                            display: "block",
                                                        }}
                                                    >
                                                        Escribe{" "}
                                                        <strong>
                                                            ELIMINAR
                                                        </strong>{" "}
                                                        en mayúsculas para
                                                        confirmar:
                                                        <input
                                                            required
                                                            placeholder="ELIMINAR"
                                                            value={
                                                                deleteAccountForm
                                                                    .data
                                                                    .confirmation
                                                            }
                                                            onChange={(e) =>
                                                                deleteAccountForm.setData(
                                                                    "confirmation",
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                    </label>
                                                    <div
                                                        style={{
                                                            display: "flex",
                                                            gap: "10px",
                                                            marginTop: "12px",
                                                        }}
                                                    >
                                                        <button
                                                            type="submit"
                                                            className="dg-btn-danger"
                                                            disabled={
                                                                deleteAccountForm.processing
                                                            }
                                                        >
                                                            Eliminar Cuenta
                                                            Definitivamente
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="dg-btn-outline"
                                                            onClick={() =>
                                                                setShowDeleteAccount(
                                                                    false,
                                                                )
                                                            }
                                                        >
                                                            Cancelar
                                                        </button>
                                                    </div>
                                                </form>
                                            ) : (
                                                <div
                                                    style={{
                                                        display: "flex",
                                                        gap: "10px",
                                                        flexWrap: "wrap",
                                                    }}
                                                >
                                                    <button
                                                        type="button"
                                                        className="dg-btn-outline"
                                                        style={{
                                                            color: "#b91c1c",
                                                            borderColor:
                                                                "#fca5a5",
                                                        }}
                                                        onClick={() =>
                                                            setShowDeactivate(
                                                                true,
                                                            )
                                                        }
                                                    >
                                                        Desactivar Temporalmente
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className="dg-btn-danger"
                                                        onClick={() =>
                                                            setShowDeleteAccount(
                                                                true,
                                                            )
                                                        }
                                                    >
                                                        Eliminar Cuenta
                                                        Definitivamente
                                                    </button>
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            </section>
                        )}
                        <footer className="dg-account-footer">
                            <span>DeSego · Cevichería & cocina peruana</span>
                            <Link href="/ubicacion">
                                ¿Necesitas una mano? <ArrowUpRight size={13} />
                            </Link>
                        </footer>
                    </div>
                </div>
            </div>

            {/* MOBILE BOTTOM NAVIGATION BAR (4 TABS: 3 PRIMARY + MENÚ) */}
            <nav
                className="dg-account-bottom-nav"
                aria-label="Navegación de cuenta móvil"
            >
                {MOBILE_PRIMARY_TABS.map(([key, title, Icon]) => {
                    const isActive = tab === key;
                    const badge =
                        key === "orders" && activeOrdersCount > 0
                            ? activeOrdersCount
                            : null;
                    return (
                        <button
                            type="button"
                            key={key}
                            className={isActive ? "is-active" : ""}
                            aria-current={isActive ? "page" : undefined}
                            onClick={() => selectSection(key)}
                        >
                            <span className="dg-account-bottom-icon">
                                <Icon size={21} />
                                {badge && (
                                    <span
                                        className="dg-bottom-nav-dot"
                                        aria-label={`${badge} en curso`}
                                    />
                                )}
                            </span>
                            <span>{title}</span>
                        </button>
                    );
                })}

                {/* 4ta OPCIÓN: MENÚ PARA LAS DEMÁS */}
                <button
                    type="button"
                    className={
                        navigationOpen ||
                        !MOBILE_PRIMARY_TABS.some(([key]) => key === tab)
                            ? "is-active"
                            : ""
                    }
                    aria-haspopup="dialog"
                    aria-expanded={navigationOpen}
                    aria-controls="account-mobile-menu"
                    onClick={() => setNavigationOpen((prev) => !prev)}
                >
                    <span className="dg-account-bottom-icon">
                        <Menu size={21} />
                    </span>
                    <span>Menú</span>
                </button>
            </nav>

            <dialog
                ref={accountConfirmationDialogRef}
                className="dg-account-confirm-dialog"
                aria-labelledby="account-confirm-title"
                aria-describedby="account-confirm-description"
                onCancel={(event) => {
                    if (cancelOrderForm.processing) {
                        event.preventDefault();
                        return;
                    }
                    setAccountConfirmation(null);
                }}
                onClose={() => setAccountConfirmation(null)}
            >
                {accountConfirmation && (
                    <div className="dg-account-confirm-dialog-content">
                        <span
                            className={`dg-account-confirm-dialog-icon is-${accountConfirmation.tone || "danger"}`}
                            aria-hidden="true"
                        >
                            {accountConfirmation.type === "cancel-order" ? (
                                <ShoppingBag size={22} />
                            ) : accountConfirmation.tone === "primary" ? (
                                <Award size={22} />
                            ) : (
                                <ShieldCheck size={22} />
                            )}
                        </span>
                        <h2 id="account-confirm-title">
                            {accountConfirmation.title}
                        </h2>
                        <p id="account-confirm-description">
                            {accountConfirmation.message}
                        </p>
                        {accountConfirmation.type === "cancel-order" && (
                            <ErrorList errors={cancelOrderForm.errors} />
                        )}
                        <div className="dg-account-confirm-dialog-actions">
                            <button
                                type="button"
                                className="dg-btn-outline"
                                onClick={closeAccountConfirmation}
                                disabled={cancelOrderForm.processing}
                                autoFocus
                            >
                                Volver
                            </button>
                            <button
                                type="button"
                                className={`dg-button ${accountConfirmation.tone === "primary" ? "is-primary" : "is-danger"}`}
                                disabled={cancelOrderForm.processing}
                                onClick={confirmAccountAction}
                            >
                                {cancelOrderForm.processing
                                    ? "Procesando…"
                                    : accountConfirmation.confirmLabel}
                            </button>
                        </div>
                    </div>
                )}
            </dialog>

            <dialog
                ref={mobileMenuRef}
                id="account-mobile-menu"
                className="dg-account-mobile-sheet"
                aria-labelledby="account-mobile-menu-title"
                onCancel={() => setNavigationOpen(false)}
                onClose={() => setNavigationOpen(false)}
            >
                <div className="dg-account-mobile-sheet-inner">
                    <div
                        className="dg-account-sheet-handle"
                        aria-hidden="true"
                    />

                    {/* CUSTOMER PROFILE CARD INSIDE SHEET (LIKE DESEGO-APP) */}
                    <div className="dg-account-sheet-profile">
                        <div
                            className="dg-account-sheet-avatar"
                            style={{ overflow: "hidden" }}
                        >
                            {activeAvatarUrl ? (
                                <img
                                    src={activeAvatarUrl}
                                    alt={
                                        account.customer.full_name ||
                                        "Cliente DeSego"
                                    }
                                    style={{
                                        width: "100%",
                                        height: "100%",
                                        objectFit: "cover",
                                        borderRadius: "50%",
                                    }}
                                />
                            ) : (
                                (account.customer.full_name || "C")
                                    .charAt(0)
                                    .toUpperCase()
                            )}
                        </div>
                        <div className="dg-account-sheet-user-info">
                            <div className="dg-sheet-user-name">
                                <strong>
                                    {account.customer.full_name ||
                                        "Cliente DeSego"}
                                </strong>
                                <span className="dg-sheet-tier-badge">
                                    <Award size={11} />{" "}
                                    {account.loyalty?.tier || "Bronce"}
                                </span>
                            </div>
                            <span className="dg-sheet-user-email">
                                {account.customer.email}
                            </span>
                            <div className="dg-sheet-user-meta">
                                <span className="dg-sheet-points-pill">
                                    <Sparkles size={11} />{" "}
                                    {account.loyalty?.points_balance ?? 0} pts
                                    disponibles
                                </span>
                            </div>
                        </div>
                        <button
                            type="button"
                            className="dg-account-sheet-close"
                            aria-label="Cerrar menú de cuenta"
                            onClick={() => setNavigationOpen(false)}
                        >
                            <X size={18} />
                        </button>
                    </div>

                    <div className="dg-account-sheet-title-row">
                        <span
                            className="dg-eyebrow"
                            style={{ color: "#004797" }}
                        >
                            TU ESPACIO GASTRONÓMICO
                        </span>
                        <h2 id="account-mobile-menu-title">
                            Todas las opciones de tu cuenta
                        </h2>
                    </div>

                    <nav
                        className="dg-account-sheet-list"
                        aria-label="Todas las opciones de cuenta"
                    >
                        {ACCOUNT_SECTIONS.map(([key, title, Icon, desc]) => {
                            const badge = getSectionBadge(key);
                            const isActive = tab === key;
                            return (
                                <button
                                    type="button"
                                    key={key}
                                    className={`dg-account-sheet-item ${isActive ? "is-active" : ""}`}
                                    aria-current={isActive ? "page" : undefined}
                                    onClick={() => selectSection(key)}
                                >
                                    <div className="dg-sheet-item-icon">
                                        <Icon size={20} />
                                    </div>
                                    <div className="dg-sheet-item-text">
                                        <div className="dg-sheet-item-title-row">
                                            <strong>{title}</strong>
                                            {badge && (
                                                <span className="dg-sheet-item-badge">
                                                    {badge}
                                                </span>
                                            )}
                                        </div>
                                        <small>{desc}</small>
                                    </div>
                                    <ChevronRight
                                        size={16}
                                        className="dg-sheet-item-chevron"
                                    />
                                </button>
                            );
                        })}
                    </nav>

                    <div className="dg-account-sheet-quick-actions">
                        <Link
                            href="/carta"
                            className="dg-btn-outline"
                            onClick={() => setNavigationOpen(false)}
                        >
                            <UtensilsCrossed size={14} /> Ver carta digital
                        </Link>
                        <Link
                            href="/reservar"
                            className="dg-btn-outline"
                            onClick={() => setNavigationOpen(false)}
                        >
                            <CalendarDays size={14} /> Reservar mesa
                        </Link>
                    </div>

                    <div className="dg-account-sheet-footer">
                        <span>
                            <ShieldCheck size={14} /> Tu sesión está protegida
                        </span>
                        <button
                            type="button"
                            onClick={() => router.post("/salir")}
                        >
                            <LogOut size={16} /> Cerrar sesión
                        </button>
                    </div>
                </div>
            </dialog>

            {/* ============================================================ */}

            {/* ============================================================ */}

            {/* ============================================================ */}
            {modifyOrderModal && (
                <dialog
                    open
                    aria-modal="true"
                    aria-labelledby="modify-order-title"
                    style={{
                        position: "fixed",
                        inset: 0,
                        zIndex: 1200,
                        display: "grid",
                        placeItems: "center",
                        padding: "18px",
                        width: "100%",
                        maxWidth: "none",
                        height: "100%",
                        maxHeight: "none",
                        margin: 0,
                        border: 0,
                        background: "rgba(2, 26, 56, 0.65)",
                    }}
                >
                    <form
                        className="dg-form dg-account-form"
                        onSubmit={submitModifyOrder}
                        style={{
                            width: "min(100%, 520px)",
                            maxHeight: "90vh",
                            overflow: "auto",
                            background: "#fff",
                            borderRadius: "18px",
                            padding: "22px",
                        }}
                    >
                        <div
                            style={{
                                display: "flex",
                                alignItems: "center",
                                justifyContent: "space-between",
                                gap: "12px",
                            }}
                        >
                            <h2 id="modify-order-title">
                                Editar pedido {modifyOrderModal.order_number}
                            </h2>
                            <button
                                type="button"
                                className="dg-btn-outline"
                                onClick={() => setModifyOrderModal(null)}
                                aria-label="Cerrar edición del pedido"
                            >
                                ×
                            </button>
                        </div>
                        <ErrorList errors={modifyOrderForm.errors} />
                        <label>
                            Notas para cocina
                            <textarea
                                maxLength={300}
                                value={modifyOrderForm.data.notes}
                                onChange={(event) =>
                                    modifyOrderForm.setData(
                                        "notes",
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        {modifyOrderModal.order_type === "Delivery" && (
                            <>
                                <label>
                                    Teléfono de contacto
                                    <input
                                        maxLength={30}
                                        value={
                                            modifyOrderForm.data.recipient_phone
                                        }
                                        onChange={(event) =>
                                            modifyOrderForm.setData(
                                                "recipient_phone",
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label>
                                    Dirección de entrega
                                    <input
                                        minLength={5}
                                        maxLength={255}
                                        value={
                                            modifyOrderForm.data.address_line
                                        }
                                        onChange={(event) =>
                                            modifyOrderForm.setData(
                                                "address_line",
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label>
                                    Distrito
                                    <input
                                        maxLength={100}
                                        value={modifyOrderForm.data.district}
                                        onChange={(event) =>
                                            modifyOrderForm.setData(
                                                "district",
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                            </>
                        )}
                        <button
                            className="dg-button"
                            disabled={modifyOrderForm.processing}
                        >
                            Guardar cambios
                        </button>
                    </form>
                </dialog>
            )}

            {/* MODAL: REPROGRAMAR RESERVA DE MESA                           */}
            {/* ============================================================ */}
            {rescheduleModal && (
                <div
                    style={{
                        position: "fixed",
                        inset: 0,
                        background: "rgba(2, 26, 56, 0.65)",
                        backdropFilter: "blur(8px)",
                        display: "flex",
                        alignItems: "center",
                        justifyContent: "center",
                        zIndex: 9999,
                        padding: "20px",
                    }}
                >
                    <form
                        className="dg-form dg-account-form"
                        style={{
                            maxWidth: "460px",
                            width: "100%",
                            borderRadius: "24px",
                        }}
                        onSubmit={submitReschedule}
                    >
                        <h3>
                            Reprogramar Reserva #
                            {rescheduleModal.reservation_code}
                        </h3>
                        <p
                            style={{
                                fontSize: "13px",
                                color: "#64748b",
                                marginBottom: "14px",
                            }}
                        >
                            Elige la nueva fecha y horario dentro de nuestra
                            jornada de atención (09:00 – 17:00).
                        </p>
                        <ErrorList errors={rescheduleForm.errors} />

                        <div className="dg-form-grid">
                            <label>
                                Nueva fecha
                                <input
                                    type="date"
                                    required
                                    value={rescheduleForm.data.date}
                                    onChange={(e) =>
                                        rescheduleForm.setData(
                                            "date",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label>
                                Nueva hora
                                <input
                                    type="time"
                                    required
                                    min="09:00"
                                    max="16:30"
                                    value={rescheduleForm.data.time}
                                    onChange={(e) =>
                                        rescheduleForm.setData(
                                            "time",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                        </div>

                        <label>
                            Número de comensales
                            <select
                                value={rescheduleForm.data.people}
                                onChange={(e) =>
                                    rescheduleForm.setData(
                                        "people",
                                        Number(e.target.value),
                                    )
                                }
                            >
                                {Array.from(
                                    { length: 12 },
                                    (_, i) => i + 1,
                                ).map((n) => (
                                    <option key={n} value={n}>
                                        {n} {n === 1 ? "persona" : "personas"}
                                    </option>
                                ))}
                            </select>
                        </label>

                        <label>
                            Petición especial (opcional)
                            <textarea
                                rows={2}
                                maxLength={500}
                                value={rescheduleForm.data.notes}
                                onChange={(e) =>
                                    rescheduleForm.setData(
                                        "notes",
                                        e.target.value,
                                    )
                                }
                            />
                        </label>

                        <div
                            style={{
                                display: "flex",
                                gap: "12px",
                                marginTop: "18px",
                            }}
                        >
                            <button
                                className="dg-button"
                                disabled={rescheduleForm.processing}
                                style={{ flex: 1, background: "#004797" }}
                            >
                                Confirmar Nuevo Horario
                            </button>
                            <button
                                type="button"
                                className="dg-btn-outline"
                                onClick={() => setRescheduleModal(null)}
                            >
                                Cancelar
                            </button>
                        </div>
                    </form>
                </div>
            )}

            {modifyOrderModal && (
                <div
                    style={{
                        position: "fixed",
                        inset: 0,
                        background: "rgba(2, 26, 56, 0.65)",
                        backdropFilter: "blur(8px)",
                        display: "flex",
                        alignItems: "center",
                        justifyContent: "center",
                        zIndex: 9999,
                        padding: "20px",
                    }}
                >
                    <form
                        className="dg-form dg-account-form"
                        style={{
                            maxWidth: "460px",
                            width: "100%",
                            borderRadius: "24px",
                        }}
                        onSubmit={submitModifyOrder}
                    >
                        <h3>
                            Editar pedido pendiente #
                            {modifyOrderModal.order_number}
                        </h3>
                        <ErrorList errors={modifyOrderForm.errors} />
                        {modifyOrderModal.order_type === "Delivery" && (
                            <>
                                <label>
                                    Dirección de entrega
                                    <input
                                        required
                                        maxLength={240}
                                        value={
                                            modifyOrderForm.data.address_line
                                        }
                                        onChange={(e) =>
                                            modifyOrderForm.setData(
                                                "address_line",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <div className="dg-form-grid">
                                    <label>
                                        Distrito
                                        <input
                                            required
                                            maxLength={90}
                                            value={
                                                modifyOrderForm.data.district
                                            }
                                            onChange={(e) =>
                                                modifyOrderForm.setData(
                                                    "district",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <label>
                                        Celular de recepción
                                        <input
                                            type="tel"
                                            maxLength={20}
                                            value={
                                                modifyOrderForm.data
                                                    .recipient_phone
                                            }
                                            onChange={(e) =>
                                                modifyOrderForm.setData(
                                                    "recipient_phone",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                </div>
                            </>
                        )}
                        <label>
                            Nota o indicación para cocina / reparto
                            <textarea
                                rows={3}
                                maxLength={300}
                                value={modifyOrderForm.data.notes}
                                onChange={(e) =>
                                    modifyOrderForm.setData(
                                        "notes",
                                        e.target.value,
                                    )
                                }
                            />
                        </label>
                        <div
                            style={{
                                display: "flex",
                                gap: "12px",
                                marginTop: "16px",
                            }}
                        >
                            <button
                                className="dg-button"
                                disabled={modifyOrderForm.processing}
                                style={{ flex: 1, background: "#004797" }}
                            >
                                Guardar cambios
                            </button>
                            <button
                                type="button"
                                className="dg-btn-outline"
                                onClick={() => setModifyOrderModal(null)}
                            >
                                Cancelar
                            </button>
                        </div>
                    </form>
                </div>
            )}

            {/* ============================================================ */}

            {/* ============================================================ */}
        </main>
    );
}
