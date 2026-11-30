import React, { useEffect, useRef, useState } from "react";
import { Link, router } from "@inertiajs/react";
import { adminText, adminModuleTitle } from "../../lib/adminSpanish";
import type { LucideIcon } from "lucide-react";
import {
    Archive,
    ArrowUpRight,
    BookOpen,
    CalendarDays,
    ChartNoAxesCombined,
    ChefHat,
    CircleHelp,
    ClipboardList,
    DatabaseBackup,
    Gift,
    LayoutDashboard,
    LogOut,
    Package,
    PanelsTopLeft,
    Settings2,
    ShieldCheck,
    ShoppingCart,
    Star,
    TicketPercent,
    Truck,
    UsersRound,
    UserRoundCog,
    Wallet,
    X,
    MessagesSquare,
} from "lucide-react";

interface AdminNavigationItem {
    key: string;
    title: string;
}

interface AdminNavigationGroup {
    title: string;
    keys: string[];
}

interface VisibleNavigationGroup {
    title: string;
    items: AdminNavigationItem[];
}

interface AdminNavigationProps {
    navigation: AdminNavigationItem[];
    section: string;
    user?: { name?: string | null; role_name?: string | null } | null;
    open: boolean;
    onClose: () => void;
    desktopHidden?: boolean;
}

const groups: AdminNavigationGroup[] = [
    { title: "Resumen", keys: ["dashboard", "reportes"] },
    {
        title: "Operación",
        keys: [
            "salon",
            "pedidos",
            "cocina",
            "delivery",
            "reservas",
            "caja",
            "conciliacion",
        ],
    },
    {
        title: "Catálogo",
        keys: ["carta", "categorias", "alergenos", "promociones"],
    },
    {
        title: "Clientes y Atención",
        keys: ["clientes", "chatbot"],
    },
    {
        title: "Administración",
        keys: [
            "configuracion",
            "equipo",
            "integraciones",
            "usuarios",
            "roles",
            "auditoria",
        ],
    },
];

const icons: Record<string, LucideIcon> = {
    dashboard: LayoutDashboard,
    reportes: ChartNoAxesCombined,
    pedidos: ClipboardList,
    cocina: ChefHat,
    delivery: Truck,
    reservas: CalendarDays,
    caja: Wallet,
    conciliacion: ShieldCheck,
    carta: BookOpen,
    salon: PanelsTopLeft,
    clientes: UsersRound,
    promociones: TicketPercent,
    configuracion: Settings2,
    equipo: UserRoundCog,
    integraciones: DatabaseBackup,
    roles: ShieldCheck,
    auditoria: Archive,
    usuarios: UsersRound,
    chatbot: MessagesSquare,
    categorias: BookOpen,
    alergenos: ShieldCheck,
};

function groupModules(
    navigation: AdminNavigationItem[],
): VisibleNavigationGroup[] {
    navigation = navigation.filter((item) => item.key !== "inventario");
    const knownKeys = new Set<string>(groups.flatMap((group) => group.keys));
    const remainingItems = navigation.filter(
        (item) => !knownKeys.has(item.key),
    );
    const visibleGroups = groups
        .map((group): VisibleNavigationGroup => ({
            title: group.title,
            items: group.keys.flatMap((key) => {
                const item = navigation.find(
                    (navigationItem) => navigationItem.key === key,
                );

                return item ? [{ ...item, title: adminModuleTitle(item) }] : [];
            }),
        }))
        .filter((group) => group.items.length > 0);

    if (remainingItems.length) {
        visibleGroups.push({ title: "Otros módulos", items: remainingItems });
    }

    return visibleGroups;
}

export function AdminTools({
    navigation,
}: {
    navigation: AdminNavigationItem[];
}) {
    return (
        <div className="glass-tools">
            <div className="glass-page-heading">
                <div>
                    <span className="glass-eyebrow">ADMINISTRACIÓN</span>
                    <h2>Herramientas</h2>
                    <p>Accede a los módulos disponibles para tu rol.</p>
                </div>
            </div>
            {groupModules(navigation).map((group) => (
                <section
                    key={group.title}
                    className="glass-tools-group"
                    aria-label={group.title}
                >
                    <h3>{group.title}</h3>
                    <div className="glass-tools-grid">
                        {group.items.map((item) => {
                            const Icon = icons[item.key] || PanelsTopLeft;
                            return (
                                <Link
                                    key={item.key}
                                    className="glass-panel glass-tool-card"
                                    href={
                                        item.key === "dashboard"
                                            ? "/admin"
                                            : `/admin/seccion/${item.key}`
                                    }
                                >
                                    <span className="glass-metric-icon">
                                        <Icon
                                            size={20}
                                            strokeWidth={1.6}
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <div>
                                        <strong>{item.title}</strong>
                                        <span>Abrir módulo</span>
                                    </div>
                                    <ArrowUpRight
                                        size={17}
                                        aria-hidden="true"
                                    />
                                </Link>
                            );
                        })}
                    </div>
                </section>
            ))}
            {!navigation.length && (
                <p>No hay módulos disponibles para tu rol.</p>
            )}
        </div>
    );
}

export default function AdminNavigation({
    navigation,
    section,
    user,
    open,
    onClose,
    desktopHidden = false,
}: AdminNavigationProps) {
    const navRef = useRef<HTMLElement>(null);
    const closeRef = useRef<HTMLButtonElement>(null);
    const [isMobile, setIsMobile] = useState(
        () =>
            typeof window !== "undefined" &&
            window.matchMedia("(max-width: 1023px)").matches,
    );
    const visibleGroups = groupModules(navigation);

    useEffect(() => {
        const media = window.matchMedia("(max-width: 1023px)");
        const update = () => setIsMobile(media.matches);
        media.addEventListener("change", update);
        return () => media.removeEventListener("change", update);
    }, []);

    useEffect(() => {
        if (!isMobile || !open) {
            return;
        }
        const workspace = document.querySelector<HTMLElement>(
            ".dg-glass-admin .enterprise-workspace",
        ) as (HTMLElement & { inert: boolean }) | null;
        const previousOverflow = document.body.style.overflow;
        if (workspace) {
            workspace.inert = true;
        }
        document.body.style.overflow = "hidden";
        closeRef.current?.focus();
        const closeOnEscape = (event: KeyboardEvent) => {
            if (event.key === "Escape") {
                onClose();
            }
        };
        document.addEventListener("keydown", closeOnEscape);
        return () => {
            if (workspace) {
                workspace.inert = false;
            }
            document.body.style.overflow = previousOverflow;
            document.removeEventListener("keydown", closeOnEscape);
            document.getElementById("admin-navigation-toggle")?.focus();
        };
    }, [isMobile, open, onClose]);

    useEffect(() => {
        const nav = navRef.current;
        const active = nav?.querySelector('[aria-current="page"]');
        if (!nav || !active || (isMobile && !open)) {
            return;
        }
        const bounds = nav.getBoundingClientRect();
        const itemBounds = active.getBoundingClientRect();
        if (itemBounds.top < bounds.top || itemBounds.bottom > bounds.bottom) {
            nav.scrollTop +=
                itemBounds.top -
                bounds.top -
                bounds.height / 2 +
                itemBounds.height / 2;
        }
    }, [section, isMobile, open]);

    const isHidden = (isMobile && !open) || (!isMobile && desktopHidden);

    return (
        <aside
            id="admin-navigation"
            className="enterprise-sidebar smart-capsule-sidebar glass-navigation"
            aria-label="Navegación administrativa"
            aria-hidden={isHidden ? true : undefined}
            inert={isHidden}
        >
            <div className="glass-navigation-brand">
                <Link
                    href={
                        navigation.some((item) => item.key === "dashboard")
                            ? "/admin"
                            : `/admin/seccion/${section}`
                    }
                    onClick={onClose}
                    className="capsule-brand"
                >
                    <img
                        src="/assets/desego-logo.png"
                        alt="DESEGO Cevichería"
                        width="800"
                        height="300"
                    />
                </Link>
                <button
                    ref={closeRef}
                    type="button"
                    className="glass-sidebar-close"
                    onClick={onClose}
                    aria-label="Cerrar navegación"
                >
                    <X size={18} aria-hidden="true" />
                </button>
            </div>

            <nav
                ref={navRef}
                className="glass-module-navigation"
                aria-label="Módulos disponibles"
            >
                {visibleGroups.map((group) => (
                    <section
                        key={group.title}
                        className="glass-nav-group"
                        aria-label={group.title}
                    >
                        <h2>{group.title}</h2>
                        {group.items.map((item) => {
                            const Icon = icons[item.key] || PanelsTopLeft;
                            return (
                                <Link
                                    key={item.key}
                                    href={
                                        item.key === "dashboard"
                                            ? "/admin"
                                            : `/admin/seccion/${item.key}`
                                    }
                                    onClick={onClose}
                                    className={`glass-module-link ${section === item.key ? "is-active" : ""}`}
                                    aria-current={
                                        section === item.key
                                            ? "page"
                                            : undefined
                                    }
                                >
                                    <Icon
                                        size={18}
                                        strokeWidth={1.6}
                                        aria-hidden="true"
                                    />
                                    <span>{item.title}</span>
                                </Link>
                            );
                        })}
                    </section>
                ))}
            </nav>

            <div className="glass-navigation-bottom">
                <Link
                    href="/admin/herramientas"
                    className={`glass-module-link ${section === "herramientas" ? "is-active" : ""}`}
                    aria-current={
                        section === "herramientas" ? "page" : undefined
                    }
                    onClick={onClose}
                >
                    <Settings2 size={18} strokeWidth={1.6} aria-hidden="true" />
                    <span>Herramientas</span>
                </Link>
                <div className="glass-navigation-user">
                    <div>
                        <strong>{user?.name || "Usuario"}</strong>
                        <span>
                            {user?.role_name
                                ? adminText(user.role_name, "role_name")
                                : "Equipo DESEGO"}
                        </span>
                    </div>
                    <button
                        type="button"
                        onClick={() => router.post("/salir")}
                        aria-label="Cerrar sesión"
                        title="Cerrar sesión"
                    >
                        <LogOut
                            size={18}
                            strokeWidth={1.6}
                            aria-hidden="true"
                        />
                    </button>
                </div>
            </div>
        </aside>
    );
}
