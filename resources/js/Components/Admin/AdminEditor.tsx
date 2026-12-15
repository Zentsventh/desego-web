import { useEffect, useState } from "react";
import { router, useForm, usePage } from "@inertiajs/react";
import {
    ClipboardList,
    FileText,
    MessageSquare,
    Paperclip,
    SlidersHorizontal,
    Trash2,
    Upload,
    X,
} from "lucide-react";
import AdminSubTabs from "./AdminSubTabs";
import { ErrorList, money } from "../Restaurant/ShopParts";
import { adminText } from "../../lib/adminSpanish";
import { display } from "./adminDisplay";
import { peruDateTime } from "./AdminDashboardCharts";
import AdminStatusBadge from "./AdminStatusBadge";
import type {
    AdminData,
    AdminEditorData,
    AdminPageProps,
    AdminRow,
} from "./adminTypes";
export default function AdminEditor({
    section,
    data,
    catalog,
    ingredients = [],
    editing,
    close,
}: {
    section: string;
    data: AdminData;
    catalog?: AdminData;
    ingredients?: AdminRow[];
    editing: AdminRow | null;
    close: () => void;
}) {
    const { auth } = usePage<AdminPageProps>().props;
    const kitchenRow =
        section === "cocina"
            ? data.orders?.find((row: AdminRow) => row.id === editing?.id)
            : undefined;
    const kitchenStatus: { value: string; label: string } | null | undefined =
        kitchenRow?.next_status;
    const defaults = {
        categorias: {
            action: editing ? "category.update" : "category.create",
            id: editing?.id || null,
            name: editing?.name || "",
            description: editing?.description || "",
        },
        insumos: {
            action: editing ? "ingredient.update" : "ingredient.create",
            id: editing?.id || null,
            name: editing?.name || "",
            description: editing?.description || "",
            unit: editing?.unit || "kg",
            min_stock: editing?.min_stock || 0,
            cost_per_unit: editing?.cost_per_unit || 0,
            initial_stock: 0,
            allergen_ids: editing?.allergen_ids || [],
        },
        alergenos: {
            action: editing ? "allergen.update" : "allergen.create",
            id: editing?.id || null,
            name: editing?.name || "",
            description: editing?.description || "",
            status: editing?.status || "active",
        },
        dashboard: {
            action: "status",
            id: editing?.id || "",
            status: editing?.status || "Preparando",
            payment_status: editing?.payment_status || "Pendiente",
            payment_method: editing?.payment_method || "Efectivo",
            customer_name: editing?.customer_name || "",
            table_label: editing?.table_label || "",
            notes: editing?.notes || "",
        },
        pedidos: {
            action: editing ? "status" : "create",
            id: editing?.id || "",
            status: editing?.status || "Preparando",
            payment_status: editing?.payment_status || "Pendiente",
            payment_method: editing?.payment_method || "Efectivo",
            customer_id: editing?.customer_id || "",
            customer_name: editing?.customer_name || "",
            order_type: editing?.order_type || "Mesa",
            table_label: editing?.table_label || "Mesa 1",
            recipient_phone: editing?.recipient_phone || "",
            address_line: editing?.address_line || "",
            zone: editing?.zone || "Ate",
            delivery_fee: editing?.delivery_fee ?? "5.00",
            discount: editing?.discount ?? "0.00",
            notes: editing?.notes || "",
            items: [
                { product_id: catalog?.products?.[0]?.id || 1, quantity: 1 },
            ],
        },
        carta: {
            action: editing ? "product.update" : "product.create",
            entity: "product",
            id: editing?.id || 0,
            code: editing?.code || "",
            name: editing?.name || "",
            category_id:
                editing?.category_id || catalog?.categories?.[0]?.id || 1,
            price: editing?.price ?? "25.00",
            emoji: editing?.emoji || "",
            description: editing?.description || "",
            included_items: editing?.included_items || "",
            image_url: editing?.image_url || "",
            gallery: editing?.gallery?.length
                ? editing.gallery.map((g: any) =>
                      typeof g === "string" ? g : g.image_url || "",
                  )
                : [],
            is_featured: Boolean(editing?.is_featured),
            is_popular: Boolean(editing?.is_popular),
            is_new: Boolean(editing?.is_new),
            status: editing?.status || "available",
            ingredients: editing
                ? (editing.ingredients || []).map((item: any) => ({
                      ingredient_id: item.ingredient_id,
                      quantity: item.quantity,
                  }))
                : [],
            option_groups: (editing?.option_groups || []).map((grp: any) => ({
                name: grp.name || "",
                is_required: Boolean(grp.is_required),
                max_selections: grp.max_selections || 1,
                options: (grp.options || []).map((opt: any) => ({
                    id: opt.id,
                    name: opt.name || "",
                    price_delta: opt.price_delta ?? 0,
                    is_available: opt.is_available !== false,
                })),
            })),
        },
        inventario: {
            action: "adjust",
            entity: "ingredient_adjust",
            id: editing?.id || data.ingredients?.[0]?.id || 1,
            movement_type: "entry",
            quantity: "1",
            unit_cost: editing?.cost_per_unit || "5.00",
            reference: "",
            notes: "Ajuste desde panel",
        },
        clientes: {
            action: editing ? "customer.update" : "customer.create",
            id: editing?.id || 0,
            full_name: editing?.full_name || "",
            document_type:
                editing?.document_type &&
                editing.document_type !== "SIN_DOCUMENTO"
                    ? editing.document_type
                    : "DNI",
            document_number: (() => {
                const docType =
                    editing?.document_type &&
                    editing.document_type !== "SIN_DOCUMENTO"
                        ? editing.document_type
                        : "DNI";
                const raw = String(editing?.document_number || "");
                if (docType === "DNI") {
                    return raw.replace(/\D/g, "").slice(0, 8);
                }
                if (docType === "RUC") {
                    return raw.replace(/\D/g, "").slice(0, 11);
                }
                return raw
                    .replace(/[^A-Za-z0-9]/g, "")
                    .toUpperCase()
                    .slice(0, 12);
            })(),
            phone: (() => {
                const digits = String(editing?.phone || "").replace(/\D/g, "");
                return digits.length === 11 && digits.startsWith("51")
                    ? digits.slice(2, 11)
                    : digits.slice(0, 9);
            })(),
            email: editing?.email || "",
            birth_date: editing?.birth_date
                ? String(editing.birth_date).slice(0, 10)
                : "",
            notes: editing?.notes || "",
            status: editing?.status || "active",
        },
        reservas: {
            action: editing ? "reservation.update" : "reservation.create",
            id: editing?.id || "",
            status: ["CONFIRMED", "confirmada"].includes(editing?.status)
                ? "Confirmada"
                : ["CHECKED_IN", "IN_SERVICE", "atendida"].includes(
                        editing?.status,
                    )
                  ? "Sentada"
                  : ["COMPLETED", "finalizada"].includes(editing?.status)
                    ? "Completada"
                    : ["CANCELLED", "cancelada"].includes(editing?.status)
                      ? "Cancelada"
                      : ["NO_SHOW", "expirada"].includes(editing?.status)
                        ? "No asistió"
                        : editing
                          ? "Pendiente"
                          : "Confirmada",
            table_id: editing?.table_id || data.tables?.[0]?.id || "",
            table_ids:
                editing?.tables?.map((table: AdminRow) => table.id) ||
                (editing?.table_id
                    ? [editing.table_id]
                    : data.tables?.[0]
                      ? [data.tables[0].id]
                      : []),
            customer_name: editing?.customer_name || "",
            phone: (() => {
                const digits = String(
                    editing?.customer_phone || editing?.phone || "",
                ).replace(/\D/g, "");
                return digits.length === 11 && digits.startsWith("51")
                    ? digits.slice(2, 11)
                    : digits.slice(0, 9);
            })(),
            email: editing?.customer_email || editing?.email || "",
            guest_count: editing?.guest_count || 2,
            reservation_at: peruDateTime(editing?.reservation_at) || "",
            duration_minutes: editing?.duration_minutes || 120,
            notes: editing?.notes || "",
        },
        caja: {
            action: data.session ? "close" : "open",
            opening_amount: "200.00",
            counted_closing:
                data.session?.expected_closing ??
                data.session?.opening_amount ??
                "200.00",
            movement_type: "expense",
            amount: "20.00",
            reference: "",
            notes: "Operación desde panel",
        },
        cocina: {
            action: "kitchen_status",
            id: editing?.id || "",
        },
        delivery: {
            action: "delivery_status",
            id: editing?.id || "",
            status:
                editing?.delivery_status === "En reparto"
                    ? "Entregado"
                    : "En reparto",
            incident_notes: editing?.incident_notes || "",
            recipient_phone: (() => {
                const digits = String(editing?.recipient_phone || "").replace(
                    /\D/g,
                    "",
                );
                return digits.length === 11 && digits.startsWith("51")
                    ? digits.slice(2, 11)
                    : digits.slice(0, 9);
            })(),
            address_line: editing?.address_line || "",
            zone: editing?.zone || "",
            courier_user_id: editing?.courier_user_id || "",
            estimated_delivery_at:
                editing?.estimated_delivery_at
                    ?.replace(" ", "T")
                    .slice(0, 16) || "",
        },
        compras: {
            action: "supplier.save",
            id: editing?.id || 0,
            name: editing?.name || "",
            tax_id: String(editing?.tax_id || "")
                .replace(/\D/g, "")
                .slice(0, 11),
            contact_name: editing?.contact_name || "",
            phone: (() => {
                const digits = String(editing?.phone || "").replace(/\D/g, "");
                return digits.length === 11 && digits.startsWith("51")
                    ? digits.slice(2, 11)
                    : digits.slice(0, 9);
            })(),
            email: editing?.email || "",
            address: editing?.address || "",
            city: editing?.city || "Lima",
            rating: editing?.rating ?? 5,
            notes: editing?.notes || "",
            status: editing?.status || "active",
            supplier_id: data.suppliers?.[0]?.id || "",
            expected_date: "",
            tax_rate: "18",
            shipping_cost: "0",
            items: [
                {
                    ingredient_id:
                        data.ingredients?.[0]?.id || ingredients[0]?.id || 1,
                    quantity: "5",
                    unit_cost: "10.00",
                },
            ],
        },
        promociones: {
            action: editing ? "update" : "create",
            starts_at:
                peruDateTime(editing?.starts_at) ||
                peruDateTime(new Date().toISOString()),
            ends_at: editing?.ends_at ? peruDateTime(editing.ends_at) : "",
            id: editing?.id || 0,
            code:
                editing?.code ||
                (editing?.promotion_type === "automatic" ? "" : "DESEGO15"),
            name: editing?.name || "",
            description: editing?.description || "",
            promotion_type: editing?.promotion_type || "coupon",
            discount_type: editing?.discount_type || "percentage",
            discount_value: editing?.discount_value || "10",
            max_discount: editing?.max_discount ?? "",
            min_subtotal: editing?.min_subtotal ?? "40",
            usage_limit: editing?.usage_limit ?? "",
            per_customer_limit: editing?.per_customer_limit ?? 1,
            status: editing?.status || "active",
        },
        fidelizacion: {
            action: "reward.save",
            starts_at:
                peruDateTime(editing?.starts_at) ||
                peruDateTime(new Date().toISOString()),
            ends_at: editing?.ends_at ? peruDateTime(editing.ends_at) : "",
            id: editing?.id || null,
            reward_code:
                editing?.reward_code ||
                `PREMIO-${String(Date.now()).slice(-5)}`,
            product_id:
                editing?.product_id || catalog?.products?.[0]?.id || null,
            name: editing?.name || "",
            description: editing?.description || "",
            points_cost: editing?.points_cost || 100,
            reward_type: editing?.reward_type || "discount",
            discount_amount: editing?.discount_amount || "15.00",
            stock_limit: editing?.stock_limit ?? "",
            status: editing?.status || "active",
        },
        equipo: {
            action: "employee.save",
            employee_code:
                editing?.employee_code || `EMP-${String(Date.now()).slice(-4)}`,
            branch_id: editing?.branch_id || data.branches?.[0]?.id || null,
            user_id: editing?.user_id || null,
            hourly_rate: editing?.hourly_rate ?? "",
            id: editing?.id || 0,
            full_name: editing?.full_name || "",
            job_title: editing?.job_title || "Cocina",
            phone: editing?.phone || "",
            email: editing?.email || "",
            employment_type: editing?.employment_type || "full_time",
            hire_date: editing?.hire_date
                ? String(editing.hire_date).slice(0, 10)
                : peruDateTime(new Date().toISOString()).slice(0, 10),
            notes: editing?.notes || "",
            status: editing?.status || "active",
        },
        usuarios: {
            action: editing ? "update" : "create",
            id: editing?.id || 0,
            name: editing?.name || "",
            email: editing?.email || "",
            password: "",
            role_id:
                editing?.role_id ||
                data.roles?.find((role: any) => role.code === "waiter")?.id ||
                data.roles?.find(
                    (role: any) => !["admin", "customer"].includes(role.code),
                )?.id ||
                "",
            status: editing?.status || "active",
        },
        backups: { action: "create_backup" },
        soporte: {
            action: editing ? "support.update" : "support.create",
            id: editing?.id || null,
            ticket_id: editing?.id || null,
            subject: editing?.subject || "",
            category: editing?.category || "orders",
            priority: editing?.priority || "normal",
            status: editing?.status || "open",
            assigned_to: editing?.assigned_to || "",
            message: "",
            is_internal: false,
            attachment_url: "",
        },
    }[section];

    const modules: Record<string, string> = {
        categorias: "catalog",
        insumos: "catalog",
        alergenos: "catalog",
        dashboard: "orders",
        pedidos: "orders",
        carta: "catalog",
        inventario: "inventory",
        clientes: "customers",
        reservas: "reservations",
        caja: "cash",
        cocina: "operations",
        delivery: "operations",
        compras: "purchasing",
        promociones: "promotions",
        fidelizacion: "loyalty",
        equipo: "workforce",
        usuarios: "users",
        backups: "admin-tools",
        soporte: "communications",
    };

    const form = useForm<AdminEditorData>(defaults || {});
    const [cartaTab, setCartaTab] = useState<"general" | "recipe" | "options">(
        "general",
    );
    const [uploadingImg, setUploadingImg] = useState(false);
    useEffect(() => {
        setCartaTab("general");
        form.clearErrors();
        form.setData(defaults || {});
    }, [section, editing?.id]);

    if (!defaults) {
        return null;
    }

    const uploadAdminFile = async (file: any, onUploaded: any) => {
        if (!file) {
            return;
        }
        setUploadingImg(true);
        try {
            const fd = new FormData();
            fd.append("image", file);
            fd.append("file", file);
            fd.append("folder", "products");
            const csrf =
                document.querySelector<HTMLMetaElement>(
                    'meta[name="csrf-token"]',
                )?.content || "";
            const res = await fetch("/admin/subir-imagen", {
                method: "POST",
                headers: {
                    "X-CSRF-TOKEN": csrf,
                    Accept: "application/json",
                },
                body: fd,
            });
            const json = await res.json();
            if (json?.ok && json?.url) {
                onUploaded(json.url);
            }
        } catch {
            // Ignora errores de subida y mantiene el campo editable manualmente
        } finally {
            setUploadingImg(false);
        }
    };

    const submit = (e: any) => {
        e.preventDefault();
        if (section === "cocina" && !kitchenStatus) return;

        form.transform((values) => {
            if (section === "cocina" && kitchenStatus) {
                return { ...values, status: kitchenStatus.value };
            }
            if (section === "inventario") {
                return { ...values, ingredient_id: values.id };
            }
            if (section === "clientes") {
                const cleanNum = String(values.document_number || "").trim();
                if (!cleanNum || values.document_type === "SIN_DOCUMENTO") {
                    return {
                        ...values,
                        document_type: "SIN_DOCUMENTO",
                        document_number: "",
                    };
                }
                return {
                    ...values,
                    document_number: cleanNum,
                };
            }
            if (section === "fidelizacion") {
                const parseLimaIso = (val: any) => {
                    if (!val || typeof val !== "string") return "";
                    const trimmed = val.trim();
                    if (!trimmed) return "";
                    const d = new Date(`${trimmed}-05:00`);
                    return isNaN(d.getTime())
                        ? ""
                        : d.toISOString().slice(0, 16);
                };
                const starts =
                    parseLimaIso(values.starts_at) ||
                    new Date().toISOString().slice(0, 16);
                const ends = values.ends_at ? parseLimaIso(values.ends_at) : "";
                return { ...values, starts_at: starts, ends_at: ends };
            }
            return values;
        });
        form.post("/admin/acciones/" + modules[section], {
            preserveScroll: true,
            onSuccess: close,
        });
    };

    const inputCls = "glass-input";

    return (
        <dialog
            open
            className="glass-modal-backdrop"
            aria-modal="true"
            aria-labelledby="admin-editor-title"
        >
            <button
                type="button"
                className="glass-modal-dismiss"
                aria-label="Cerrar editor"
                onClick={close}
            />
            <form className="glass-editor glass-modal-dialog" onSubmit={submit}>
                <header className="glass-editor-head">
                    <div>
                        <span className="glass-eyebrow">GESTIÓN OPERATIVA</span>
                        <h2 id="admin-editor-title">
                            {editing ? "Actualizar registro" : "Nuevo registro"}
                        </h2>
                    </div>
                    <button
                        type="button"
                        onClick={close}
                        className="glass-icon-btn"
                        aria-label="Cerrar modal"
                    >
                        <X size={16} aria-hidden="true" />
                    </button>
                </header>

                <ErrorList errors={form.errors} />

                {["categorias", "insumos", "alergenos"].includes(section) && (
                    <>
                        <label className="glass-field">
                            Nombre
                            <input
                                className={inputCls}
                                required
                                minLength={2}
                                maxLength={section === "categorias" ? 80 : 100}
                                value={form.data.name}
                                onChange={(event: any) =>
                                    form.setData("name", event.target.value)
                                }
                            />
                        </label>
                        <label className="glass-field">
                            Descripción
                            <textarea
                                className={inputCls}
                                maxLength={255}
                                value={form.data.description}
                                onChange={(event: any) =>
                                    form.setData(
                                        "description",
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        {section === "insumos" && (
                            <>
                                <label className="glass-field">
                                    Unidad
                                    <select
                                        className={inputCls}
                                        value={form.data.unit}
                                        onChange={(event: any) =>
                                            form.setData(
                                                "unit",
                                                event.target.value,
                                            )
                                        }
                                    >
                                        {[
                                            "g",
                                            "kg",
                                            "ml",
                                            "l",
                                            "unidad",
                                            "porción",
                                        ].map((unit) => (
                                            <option key={unit}>{unit}</option>
                                        ))}
                                    </select>
                                </label>
                                <div className="grid grid-cols-2 gap-3">
                                    <label className="glass-field">
                                        Stock mínimo
                                        <input
                                            className={inputCls}
                                            type="number"
                                            min="0"
                                            step="0.001"
                                            value={form.data.min_stock}
                                            onChange={(event: any) =>
                                                form.setData(
                                                    "min_stock",
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <label className="glass-field">
                                        Costo por unidad (S/)
                                        <input
                                            className={inputCls}
                                            type="number"
                                            min="0"
                                            step="0.0001"
                                            value={form.data.cost_per_unit}
                                            onChange={(event: any) =>
                                                form.setData(
                                                    "cost_per_unit",
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                </div>
                                {!editing &&
                                    (auth?.user?.permissions?.includes(
                                        "catalogo.administrar",
                                    ) ||
                                        auth?.user?.permissions?.includes(
                                            "inventory.manage",
                                        )) && (
                                        <label className="glass-field">
                                            Stock inicial
                                            <input
                                                className={inputCls}
                                                type="number"
                                                min="0"
                                                step="0.001"
                                                value={form.data.initial_stock}
                                                onChange={(event: any) =>
                                                    form.setData(
                                                        "initial_stock",
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </label>
                                    )}
                                <fieldset>
                                    <legend className="glass-field">
                                        Alérgenos asociados
                                    </legend>
                                    {data.allergens
                                        ?.filter(
                                            (allergen) =>
                                                allergen.status === "active",
                                        )
                                        .map((allergen) => (
                                            <label
                                                className="glass-field"
                                                key={allergen.id}
                                            >
                                                <span>
                                                    <input
                                                        type="checkbox"
                                                        checked={form.data.allergen_ids.includes(
                                                            allergen.id,
                                                        )}
                                                        onChange={() =>
                                                            form.setData(
                                                                "allergen_ids",
                                                                form.data.allergen_ids.includes(
                                                                    allergen.id,
                                                                )
                                                                    ? form.data.allergen_ids.filter(
                                                                          (
                                                                              id: number,
                                                                          ) =>
                                                                              id !==
                                                                              allergen.id,
                                                                      )
                                                                    : [
                                                                          ...form
                                                                              .data
                                                                              .allergen_ids,
                                                                          allergen.id,
                                                                      ],
                                                            )
                                                        }
                                                    />{" "}
                                                    {allergen.name}
                                                </span>
                                            </label>
                                        ))}
                                </fieldset>
                            </>
                        )}
                        {section === "alergenos" && editing && (
                            <label className="glass-field">
                                Estado
                                <select
                                    className={inputCls}
                                    value={form.data.status}
                                    onChange={(event: any) =>
                                        form.setData(
                                            "status",
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="active">Activo</option>
                                    <option value="inactive">Inactivo</option>
                                </select>
                            </label>
                        )}
                        {editing && (
                            <div className="flex flex-wrap gap-2 pt-2 border-t border-slate-200">
                                {section === "categorias" && (
                                    <>
                                        <button
                                            className="glass-btn glass-btn-sm"
                                            type="button"
                                            onClick={() =>
                                                router.post(
                                                    "/admin/acciones/catalog",
                                                    {
                                                        action: "category.status",
                                                        id: editing.id,
                                                        status:
                                                            editing.status ===
                                                            "active"
                                                                ? "inactive"
                                                                : "active",
                                                    },
                                                    {
                                                        preserveScroll: true,
                                                        onSuccess: close,
                                                        onError: (
                                                            errors: any,
                                                        ) =>
                                                            form.setError(
                                                                errors,
                                                            ),
                                                    },
                                                )
                                            }
                                        >
                                            {editing.status === "active"
                                                ? "Desactivar categoría"
                                                : "Activar categoría"}
                                        </button>
                                        <button
                                            className="glass-btn glass-btn-sm text-red-600"
                                            type="button"
                                            onClick={() =>
                                                router.post(
                                                    "/admin/acciones/catalog",
                                                    {
                                                        action: "category.delete",
                                                        id: editing.id,
                                                    },
                                                    {
                                                        preserveScroll: true,
                                                        onSuccess: close,
                                                        onError: (
                                                            errors: any,
                                                        ) =>
                                                            form.setError(
                                                                errors,
                                                            ),
                                                    },
                                                )
                                            }
                                        >
                                            Eliminar categoría
                                        </button>
                                    </>
                                )}
                                {section === "insumos" && (
                                    <>
                                        <button
                                            className="glass-btn glass-btn-sm"
                                            type="button"
                                            onClick={() =>
                                                router.post(
                                                    "/admin/acciones/catalog",
                                                    {
                                                        action: "ingredient.status",
                                                        id: editing.id,
                                                        status:
                                                            editing.status ===
                                                            "active"
                                                                ? "inactive"
                                                                : "active",
                                                    },
                                                    {
                                                        preserveScroll: true,
                                                        onSuccess: close,
                                                        onError: (
                                                            errors: any,
                                                        ) =>
                                                            form.setError(
                                                                errors,
                                                            ),
                                                    },
                                                )
                                            }
                                        >
                                            {editing.status === "active"
                                                ? "Desactivar insumo"
                                                : "Activar insumo"}
                                        </button>
                                        <button
                                            className="glass-btn glass-btn-sm text-red-600"
                                            type="button"
                                            onClick={() =>
                                                router.post(
                                                    "/admin/acciones/catalog",
                                                    {
                                                        action: "ingredient.delete",
                                                        id: editing.id,
                                                    },
                                                    {
                                                        preserveScroll: true,
                                                        onSuccess: close,
                                                        onError: (
                                                            errors: any,
                                                        ) =>
                                                            form.setError(
                                                                errors,
                                                            ),
                                                    },
                                                )
                                            }
                                        >
                                            Eliminar insumo
                                        </button>
                                    </>
                                )}
                                {section === "alergenos" && (
                                    <button
                                        className="glass-btn glass-btn-sm text-red-600"
                                        type="button"
                                        onClick={() =>
                                            router.post(
                                                "/admin/acciones/catalog",
                                                {
                                                    action: "allergen.delete",
                                                    id: editing.id,
                                                },
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: close,
                                                    onError: (errors: any) =>
                                                        form.setError(errors),
                                                },
                                            )
                                        }
                                    >
                                        Eliminar alérgeno
                                    </button>
                                )}
                            </div>
                        )}
                    </>
                )}

                {section === "pedidos" && !editing && (
                    <>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label className="glass-field">
                                Vincular a cliente CRM (opcional)
                                <select
                                    className={inputCls}
                                    value={form.data.customer_id || ""}
                                    onChange={(e: any) => {
                                        const cid = e.target.value
                                            ? Number(e.target.value)
                                            : "";
                                        const found = (
                                            data.customers || []
                                        ).find(
                                            (c: any) =>
                                                Number(c.id) === Number(cid),
                                        );
                                        form.setData({
                                            ...form.data,
                                            customer_id: cid,
                                            customer_name: found
                                                ? found.full_name
                                                : form.data.customer_name,
                                            recipient_phone:
                                                found?.phone ||
                                                form.data.recipient_phone,
                                        });
                                    }}
                                >
                                    <option value="">
                                        Cliente ocasional / escribir manual
                                    </option>
                                    {(data.customers || []).map((c: any) => (
                                        <option key={c.id} value={c.id}>
                                            {c.full_name}{" "}
                                            {c.phone ? `(${c.phone})` : ""}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="glass-field">
                                Nombre del cliente *
                                <input
                                    required
                                    className={inputCls}
                                    value={form.data.customer_name}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "customer_name",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                        </div>
                        <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <label className="glass-field">
                                Canal
                                <select
                                    className={inputCls}
                                    value={form.data.order_type}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "order_type",
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="Mesa">Salón</option>
                                    <option value="Para llevar">
                                        Para llevar
                                    </option>
                                    <option value="Delivery">Delivery</option>
                                </select>
                            </label>
                            <label className="glass-field">
                                Mesa / Referencia
                                <input
                                    className={inputCls}
                                    value={form.data.table_label}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "table_label",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Estado de pago
                                <select
                                    className={inputCls}
                                    value={form.data.payment_status}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "payment_status",
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="Pendiente">Pendiente</option>
                                    <option value="Pagado">Pagado</option>
                                </select>
                            </label>
                            <label className="glass-field">
                                Medio de pago
                                <select
                                    className={inputCls}
                                    value={form.data.payment_method}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "payment_method",
                                            e.target.value,
                                        )
                                    }
                                >
                                    {[
                                        "Efectivo",
                                        "Yape",
                                        "Plin",
                                        "Tarjeta",
                                        "Transferencia",
                                    ].map((m: any) => (
                                        <option key={m} value={m}>
                                            {m}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </div>

                        {form.data.order_type === "Delivery" && (
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200">
                                <label className="glass-field">
                                    Teléfono de reparto (9 dígitos) *
                                    <input
                                        required
                                        inputMode="numeric"
                                        maxLength={9}
                                        placeholder="9 dígitos"
                                        className={inputCls}
                                        value={form.data.recipient_phone}
                                        onChange={(e: any) =>
                                            form.setData(
                                                "recipient_phone",
                                                e.target.value
                                                    .replace(/\D/g, "")
                                                    .slice(0, 9),
                                            )
                                        }
                                    />
                                </label>
                                <label className="glass-field">
                                    Dirección de entrega *
                                    <input
                                        required
                                        className={inputCls}
                                        value={form.data.address_line}
                                        onChange={(e: any) =>
                                            form.setData(
                                                "address_line",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="glass-field">
                                    Costo envío (S/)
                                    <input
                                        type="number"
                                        step="0.50"
                                        min="0"
                                        className={inputCls}
                                        value={form.data.delivery_fee}
                                        onChange={(e: any) =>
                                            form.setData(
                                                "delivery_fee",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                            </div>
                        )}

                        <div className="glass-field border-t pt-3">
                            <div className="flex items-center justify-between mb-2">
                                <span>
                                    Platos del pedido (
                                    {(form.data.items || []).length})
                                </span>
                                <button
                                    type="button"
                                    className="glass-btn glass-btn-sm text-xs"
                                    onClick={() =>
                                        form.setData("items", [
                                            ...(form.data.items || []),
                                            {
                                                product_id:
                                                    catalog?.products?.[0]
                                                        ?.id || 1,
                                                quantity: 1,
                                            },
                                        ])
                                    }
                                >
                                    + Agregar plato
                                </button>
                            </div>
                            {(form.data.items || []).map(
                                (it: any, idx: number) => (
                                    <div
                                        key={idx}
                                        className="grid grid-cols-12 gap-2 items-center mb-2"
                                    >
                                        <select
                                            className={`${inputCls} col-span-8`}
                                            value={it.product_id}
                                            onChange={(e: any) => {
                                                const copy = [
                                                    ...form.data.items,
                                                ];
                                                copy[idx] = {
                                                    ...copy[idx],
                                                    product_id: Number(
                                                        e.target.value,
                                                    ),
                                                };
                                                form.setData("items", copy);
                                            }}
                                        >
                                            {catalog?.products?.map(
                                                (p: any) => (
                                                    <option
                                                        key={p.id}
                                                        value={p.id}
                                                    >
                                                        {p.name} (
                                                        {money(p.price)})
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                        <input
                                            type="number"
                                            min={1}
                                            max={50}
                                            className={`${inputCls} col-span-3`}
                                            value={it.quantity}
                                            onChange={(e: any) => {
                                                const copy = [
                                                    ...form.data.items,
                                                ];
                                                copy[idx] = {
                                                    ...copy[idx],
                                                    quantity: Number(
                                                        e.target.value,
                                                    ),
                                                };
                                                form.setData("items", copy);
                                            }}
                                        />
                                        {(form.data.items || []).length > 1 && (
                                            <button
                                                type="button"
                                                className="glass-btn glass-btn-sm col-span-1 flex justify-center"
                                                onClick={() =>
                                                    form.setData(
                                                        "items",
                                                        form.data.items.filter(
                                                            (
                                                                _: any,
                                                                i: number,
                                                            ) => i !== idx,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 size={13} />
                                            </button>
                                        )}
                                    </div>
                                ),
                            )}
                        </div>

                        <label className="glass-field">
                            Notas / instrucciones de cocina o entrega
                            <textarea
                                rows={2}
                                className={inputCls}
                                value={form.data.notes}
                                onChange={(e: any) =>
                                    form.setData("notes", e.target.value)
                                }
                            />
                        </label>
                    </>
                )}

                {["pedidos", "dashboard"].includes(section) && editing && (
                    <>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <label className="glass-field">
                                Estado del pedido
                                <select
                                    className={inputCls}
                                    value={form.data.status}
                                    onChange={(e: any) =>
                                        form.setData("status", e.target.value)
                                    }
                                >
                                    {[
                                        "Pendiente",
                                        "Preparando",
                                        "Listo",
                                        "En reparto",
                                        "Entregado",
                                        "Cancelado",
                                    ].map((s: any) => (
                                        <option key={s} value={s}>
                                            {s}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="glass-field">
                                Estado de pago
                                <select
                                    className={inputCls}
                                    value={form.data.payment_status}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "payment_status",
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="Pendiente">Pendiente</option>
                                    <option value="Pagado">Pagado</option>
                                    <option value="Reembolsado">
                                        Reembolsado
                                    </option>
                                </select>
                            </label>
                            <label className="glass-field">
                                Medio de pago
                                <select
                                    className={inputCls}
                                    value={
                                        form.data.payment_method || "Efectivo"
                                    }
                                    onChange={(e: any) =>
                                        form.setData(
                                            "payment_method",
                                            e.target.value,
                                        )
                                    }
                                >
                                    {[
                                        "Efectivo",
                                        "Yape",
                                        "Plin",
                                        "Tarjeta",
                                        "Transferencia",
                                        "Niubiz",
                                    ].map((m: any) => (
                                        <option key={m} value={m}>
                                            {m}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label className="glass-field">
                                Cliente
                                <input
                                    className={inputCls}
                                    value={form.data.customer_name || ""}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "customer_name",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Mesa / Referencia
                                <input
                                    className={inputCls}
                                    value={form.data.table_label || ""}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "table_label",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                        </div>
                        <label className="glass-field">
                            Notas del pedido
                            <textarea
                                rows={2}
                                className={inputCls}
                                value={form.data.notes || ""}
                                onChange={(e: any) =>
                                    form.setData("notes", e.target.value)
                                }
                            />
                        </label>
                    </>
                )}

                {section === "carta" && (
                    <>
                        <AdminSubTabs
                            label="Secciones de configuración del plato"
                            active={cartaTab}
                            onChange={(key) =>
                                setCartaTab(key as typeof cartaTab)
                            }
                            tabs={[
                                {
                                    key: "general",
                                    label: "Datos e imágenes",
                                    icon: FileText,
                                },
                                {
                                    key: "options",
                                    label: "Opciones y extras",
                                    icon: SlidersHorizontal,
                                    count: (form.data.option_groups || [])
                                        .length,
                                },
                            ]}
                        />

                        {cartaTab === "general" && (
                            <>
                                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                    <label className="glass-field">
                                        Código comercial
                                        <input
                                            className={inputCls}
                                            placeholder="Ej. PF001"
                                            maxLength={32}
                                            value={form.data.code}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "code",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <label className="glass-field sm:col-span-2">
                                        Nombre del plato
                                        <input
                                            required
                                            className={inputCls}
                                            value={form.data.name}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "name",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                </div>

                                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                    <label className="glass-field">
                                        Categoría
                                        <select
                                            className={inputCls}
                                            value={form.data.category_id}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "category_id",
                                                    Number(e.target.value),
                                                )
                                            }
                                        >
                                            {(
                                                data.categories ||
                                                catalog?.categories ||
                                                []
                                            ).map((c: any) => (
                                                <option key={c.id} value={c.id}>
                                                    {c.name}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <label className="glass-field">
                                        Precio (S/)
                                        <input
                                            type="number"
                                            step="0.10"
                                            min="0"
                                            required
                                            className={inputCls}
                                            value={form.data.price}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "price",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <label className="glass-field">
                                        Estado
                                        <select
                                            className={inputCls}
                                            value={form.data.status}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "status",
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            <option value="available">
                                                Disponible
                                            </option>
                                            <option value="unavailable">
                                                No disponible
                                            </option>
                                        </select>
                                    </label>
                                </div>

                                <label className="glass-field">
                                    Descripción comercial
                                    <textarea
                                        rows={2}
                                        required
                                        className={inputCls}
                                        value={form.data.description}
                                        onChange={(e: any) =>
                                            form.setData(
                                                "description",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>

                                <label className="glass-field">
                                    Platos incluidos (para Dúos, Tríos o Rondas
                                    marinas)
                                    <input
                                        className={inputCls}
                                        placeholder="Ej. Defina aquí los platos incluidos cuando estén confirmados"
                                        value={form.data.included_items}
                                        onChange={(e: any) =>
                                            form.setData(
                                                "included_items",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>

                                <div className="glass-field">
                                    <span>
                                        Imagen principal del plato (URL o
                                        archivo real)
                                    </span>
                                    <div className="flex flex-wrap gap-2 items-center mt-1">
                                        <input
                                            className={`${inputCls} flex-1 min-w-[200px]`}
                                            placeholder="/uploads/products/... o https://..."
                                            value={form.data.image_url}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "image_url",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <label className="glass-btn cursor-pointer inline-flex items-center gap-1.5 text-xs">
                                            <Upload size={14} />
                                            <span>
                                                {uploadingImg
                                                    ? "Subiendo..."
                                                    : "Subir foto"}
                                            </span>
                                            <input
                                                type="file"
                                                accept="image/jpeg,image/png,image/webp"
                                                className="hidden"
                                                onChange={(e: any) =>
                                                    uploadAdminFile(
                                                        e.target.files?.[0],
                                                        (url: any) =>
                                                            form.setData(
                                                                "image_url",
                                                                url,
                                                            ),
                                                    )
                                                }
                                            />
                                        </label>
                                    </div>
                                </div>

                                <div className="glass-field">
                                    <div className="flex items-center justify-between">
                                        <span>
                                            Galería adicional de imágenes
                                        </span>
                                        <div className="flex gap-2">
                                            <label className="glass-btn glass-btn-sm cursor-pointer inline-flex items-center gap-1 text-xs">
                                                <Upload size={12} />
                                                <span>Subir a galería</span>
                                                <input
                                                    type="file"
                                                    accept="image/jpeg,image/png,image/webp"
                                                    className="hidden"
                                                    onChange={(e: any) =>
                                                        uploadAdminFile(
                                                            e.target.files?.[0],
                                                            (url: any) =>
                                                                form.setData(
                                                                    "gallery",
                                                                    [
                                                                        ...(form
                                                                            .data
                                                                            .gallery ||
                                                                            []),
                                                                        url,
                                                                    ],
                                                                ),
                                                        )
                                                    }
                                                />
                                            </label>
                                            <button
                                                type="button"
                                                className="glass-btn glass-btn-sm text-xs"
                                                onClick={() =>
                                                    form.setData("gallery", [
                                                        ...(form.data.gallery ||
                                                            []),
                                                        "",
                                                    ])
                                                }
                                            >
                                                + URL
                                            </button>
                                        </div>
                                    </div>
                                    {(form.data.gallery || []).map(
                                        (gUrl: any, idx: number) => (
                                            <div
                                                key={idx}
                                                className="flex items-center gap-2 mt-1.5"
                                            >
                                                <input
                                                    className={`${inputCls} flex-1`}
                                                    placeholder="URL de imagen de galería"
                                                    value={gUrl}
                                                    onChange={(e: any) => {
                                                        const copy = [
                                                            ...(form.data
                                                                .gallery || []),
                                                        ];
                                                        copy[idx] =
                                                            e.target.value;
                                                        form.setData(
                                                            "gallery",
                                                            copy,
                                                        );
                                                    }}
                                                />
                                                <button
                                                    type="button"
                                                    className="glass-btn glass-btn-sm"
                                                    onClick={() =>
                                                        form.setData(
                                                            "gallery",
                                                            form.data.gallery.filter(
                                                                (
                                                                    _: any,
                                                                    i: number,
                                                                ) => i !== idx,
                                                            ),
                                                        )
                                                    }
                                                    aria-label="Quitar imagen"
                                                >
                                                    <Trash2 size={13} />
                                                </button>
                                            </div>
                                        ),
                                    )}
                                </div>

                                <div className="flex flex-wrap gap-4 py-1 text-xs">
                                    <label className="inline-flex items-center gap-2 cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={Boolean(
                                                form.data.is_featured,
                                            )}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "is_featured",
                                                    e.target.checked,
                                                )
                                            }
                                        />
                                        <span>Plato destacado</span>
                                    </label>
                                    <label className="inline-flex items-center gap-2 cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={Boolean(
                                                form.data.is_popular,
                                            )}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "is_popular",
                                                    e.target.checked,
                                                )
                                            }
                                        />
                                        <span>Popular en carta</span>
                                    </label>
                                    <label className="inline-flex items-center gap-2 cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={Boolean(form.data.is_new)}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "is_new",
                                                    e.target.checked,
                                                )
                                            }
                                        />
                                        <span>Nuevo ingreso</span>
                                    </label>
                                </div>
                            </>
                        )}

                        {/* RECETA MULTI-INSUMO OPCIONAL */}
                        {cartaTab === "recipe" && (
                            <div className="glass-field pt-1">
                                <div className="flex items-center justify-between mb-2">
                                    <span>
                                        Receta de insumos (opcional · controla
                                        stock y alérgenos)
                                    </span>
                                    {ingredients.length > 0 && (
                                        <button
                                            type="button"
                                            className="glass-btn glass-btn-sm text-xs"
                                            onClick={() =>
                                                form.setData("ingredients", [
                                                    ...(form.data.ingredients ||
                                                        []),
                                                    {
                                                        ingredient_id:
                                                            ingredients[0]
                                                                ?.id || 1,
                                                        quantity: "0.200",
                                                    },
                                                ])
                                            }
                                        >
                                            + Agregar insumo
                                        </button>
                                    )}
                                </div>
                                {(form.data.ingredients || []).length === 0 ? (
                                    <p className="text-xs opacity-70 p-3 rounded-xl bg-slate-50 border border-slate-200">
                                        Sin receta asignada (disponibilidad
                                        controlada manualmente). Agrega insumos
                                        para descontar Kardex automáticamente
                                        por cada plato vendido.
                                    </p>
                                ) : (
                                    (form.data.ingredients || []).map(
                                        (ingRow: any, idx: number) => (
                                            <div
                                                key={idx}
                                                className="grid grid-cols-12 gap-2 items-center mb-1.5"
                                            >
                                                <select
                                                    className={`${inputCls} col-span-7`}
                                                    value={ingRow.ingredient_id}
                                                    onChange={(e: any) => {
                                                        const copy = [
                                                            ...form.data
                                                                .ingredients,
                                                        ];
                                                        copy[idx] = {
                                                            ...copy[idx],
                                                            ingredient_id:
                                                                Number(
                                                                    e.target
                                                                        .value,
                                                                ),
                                                        };
                                                        form.setData(
                                                            "ingredients",
                                                            copy,
                                                        );
                                                    }}
                                                >
                                                    {ingredients.map(
                                                        (i: any) => (
                                                            <option
                                                                key={i.id}
                                                                value={i.id}
                                                            >
                                                                {i.name} (
                                                                {adminText(
                                                                    i.unit,
                                                                    "unit",
                                                                )}
                                                                )
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                                <input
                                                    type="number"
                                                    step="0.001"
                                                    min="0.001"
                                                    required
                                                    className={`${inputCls} col-span-4`}
                                                    value={ingRow.quantity}
                                                    onChange={(e: any) => {
                                                        const copy = [
                                                            ...form.data
                                                                .ingredients,
                                                        ];
                                                        copy[idx] = {
                                                            ...copy[idx],
                                                            quantity:
                                                                e.target.value,
                                                        };
                                                        form.setData(
                                                            "ingredients",
                                                            copy,
                                                        );
                                                    }}
                                                />
                                                <button
                                                    type="button"
                                                    className="glass-btn glass-btn-sm col-span-1 flex justify-center"
                                                    onClick={() =>
                                                        form.setData(
                                                            "ingredients",
                                                            form.data.ingredients.filter(
                                                                (
                                                                    _: any,
                                                                    i: number,
                                                                ) => i !== idx,
                                                            ),
                                                        )
                                                    }
                                                    aria-label="Quitar insumo"
                                                >
                                                    <Trash2 size={13} />
                                                </button>
                                            </div>
                                        ),
                                    )
                                )}
                            </div>
                        )}

                        {/* OPCIONES Y ADICIONALES */}
                        {cartaTab === "options" && (
                            <div className="glass-field pt-1">
                                <div className="flex items-center justify-between mb-2">
                                    <span>
                                        Opciones y adicionales del plato (ej.
                                        Nivel de ají, Guarnición)
                                    </span>
                                    <button
                                        type="button"
                                        className="glass-btn glass-btn-sm text-xs"
                                        onClick={() =>
                                            form.setData("option_groups", [
                                                ...(form.data.option_groups ||
                                                    []),
                                                {
                                                    name: "Nivel de picante",
                                                    is_required: false,
                                                    max_selections: 1,
                                                    options: [
                                                        {
                                                            name: "Sin ají",
                                                            price_delta: 0,
                                                            is_available: true,
                                                        },
                                                    ],
                                                },
                                            ])
                                        }
                                    >
                                        + Grupo de opciones
                                    </button>
                                </div>
                                {(form.data.option_groups || []).length ===
                                0 ? (
                                    <p className="text-xs opacity-70 p-3 rounded-xl bg-slate-50 border border-slate-200">
                                        Este plato aún no tiene grupos de
                                        opciones o adicionales configurados.
                                    </p>
                                ) : (
                                    (form.data.option_groups || []).map(
                                        (grp: any, gIdx: number) => (
                                            <div
                                                key={gIdx}
                                                className="p-3 rounded-xl border border-slate-200 bg-slate-50/70 mb-2 space-y-2"
                                            >
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <input
                                                        className={`${inputCls} flex-1 min-w-[150px]`}
                                                        placeholder="Nombre del grupo (ej. Punto de ají)"
                                                        value={grp.name}
                                                        onChange={(e: any) => {
                                                            const copy = [
                                                                ...form.data
                                                                    .option_groups,
                                                            ];
                                                            copy[gIdx] = {
                                                                ...copy[gIdx],
                                                                name: e.target
                                                                    .value,
                                                            };
                                                            form.setData(
                                                                "option_groups",
                                                                copy,
                                                            );
                                                        }}
                                                    />
                                                    <label className="text-xs inline-flex items-center gap-1">
                                                        <input
                                                            type="checkbox"
                                                            checked={Boolean(
                                                                grp.is_required,
                                                            )}
                                                            onChange={(
                                                                e: any,
                                                            ) => {
                                                                const copy = [
                                                                    ...form.data
                                                                        .option_groups,
                                                                ];
                                                                copy[gIdx] = {
                                                                    ...copy[
                                                                        gIdx
                                                                    ],
                                                                    is_required:
                                                                        e.target
                                                                            .checked,
                                                                };
                                                                form.setData(
                                                                    "option_groups",
                                                                    copy,
                                                                );
                                                            }}
                                                        />
                                                        Obligatorio
                                                    </label>
                                                    <button
                                                        type="button"
                                                        className="glass-btn glass-btn-sm text-xs"
                                                        onClick={() => {
                                                            const copy = [
                                                                ...form.data
                                                                    .option_groups,
                                                            ];
                                                            copy[gIdx] = {
                                                                ...copy[gIdx],
                                                                options: [
                                                                    ...(copy[
                                                                        gIdx
                                                                    ].options ||
                                                                        []),
                                                                    {
                                                                        name: "",
                                                                        price_delta: 0,
                                                                        is_available: true,
                                                                    },
                                                                ],
                                                            };
                                                            form.setData(
                                                                "option_groups",
                                                                copy,
                                                            );
                                                        }}
                                                    >
                                                        + Opción
                                                    </button>
                                                    <button
                                                        type="button"
                                                        className="glass-btn glass-btn-sm"
                                                        onClick={() =>
                                                            form.setData(
                                                                "option_groups",
                                                                form.data.option_groups.filter(
                                                                    (
                                                                        _: any,
                                                                        i: number,
                                                                    ) =>
                                                                        i !==
                                                                        gIdx,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        <Trash2 size={13} />
                                                    </button>
                                                </div>
                                                {(grp.options || []).map(
                                                    (
                                                        opt: any,
                                                        oIdx: number,
                                                    ) => (
                                                        <div
                                                            key={oIdx}
                                                            className="grid grid-cols-12 gap-2 items-center"
                                                        >
                                                            <input
                                                                className={`${inputCls} col-span-7`}
                                                                placeholder="Nombre opción"
                                                                value={opt.name}
                                                                onChange={(
                                                                    e: any,
                                                                ) => {
                                                                    const copy =
                                                                        [
                                                                            ...form
                                                                                .data
                                                                                .option_groups,
                                                                        ];
                                                                    const opts =
                                                                        [
                                                                            ...copy[
                                                                                gIdx
                                                                            ]
                                                                                .options,
                                                                        ];
                                                                    opts[oIdx] =
                                                                        {
                                                                            ...opts[
                                                                                oIdx
                                                                            ],
                                                                            name: e
                                                                                .target
                                                                                .value,
                                                                        };
                                                                    copy[gIdx] =
                                                                        {
                                                                            ...copy[
                                                                                gIdx
                                                                            ],
                                                                            options:
                                                                                opts,
                                                                        };
                                                                    form.setData(
                                                                        "option_groups",
                                                                        copy,
                                                                    );
                                                                }}
                                                            />
                                                            <input
                                                                type="number"
                                                                step="0.50"
                                                                min="0"
                                                                className={`${inputCls} col-span-4`}
                                                                placeholder="+ S/ 0.00"
                                                                value={
                                                                    opt.price_delta
                                                                }
                                                                onChange={(
                                                                    e: any,
                                                                ) => {
                                                                    const copy =
                                                                        [
                                                                            ...form
                                                                                .data
                                                                                .option_groups,
                                                                        ];
                                                                    const opts =
                                                                        [
                                                                            ...copy[
                                                                                gIdx
                                                                            ]
                                                                                .options,
                                                                        ];
                                                                    opts[oIdx] =
                                                                        {
                                                                            ...opts[
                                                                                oIdx
                                                                            ],
                                                                            price_delta:
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                        };
                                                                    copy[gIdx] =
                                                                        {
                                                                            ...copy[
                                                                                gIdx
                                                                            ],
                                                                            options:
                                                                                opts,
                                                                        };
                                                                    form.setData(
                                                                        "option_groups",
                                                                        copy,
                                                                    );
                                                                }}
                                                            />
                                                            <button
                                                                type="button"
                                                                className="glass-btn glass-btn-sm col-span-1 flex justify-center"
                                                                onClick={() => {
                                                                    const copy =
                                                                        [
                                                                            ...form
                                                                                .data
                                                                                .option_groups,
                                                                        ];
                                                                    copy[gIdx] =
                                                                        {
                                                                            ...copy[
                                                                                gIdx
                                                                            ],
                                                                            options:
                                                                                copy[
                                                                                    gIdx
                                                                                ].options.filter(
                                                                                    (
                                                                                        _: any,
                                                                                        i: number,
                                                                                    ) =>
                                                                                        i !==
                                                                                        oIdx,
                                                                                ),
                                                                        };
                                                                    form.setData(
                                                                        "option_groups",
                                                                        copy,
                                                                    );
                                                                }}
                                                            >
                                                                <X size={12} />
                                                            </button>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        ),
                                    )
                                )}
                            </div>
                        )}
                        {editing && (
                            <div className="flex flex-wrap gap-2 pt-2 border-t border-slate-200">
                                <button
                                    type="button"
                                    className="glass-btn glass-btn-sm text-red-600"
                                    onClick={() =>
                                        router.post(
                                            "/admin/acciones/catalog",
                                            {
                                                action: "product.delete",
                                                id: editing.id,
                                            },
                                            {
                                                preserveScroll: true,
                                                onSuccess: close,
                                                onError: (errors: any) =>
                                                    form.setError(errors),
                                            },
                                        )
                                    }
                                >
                                    Eliminar / Archivar plato
                                </button>
                            </div>
                        )}
                    </>
                )}

                {section === "inventario" && (
                    <>
                        <label className="glass-field">
                            Insumo
                            <select
                                className={inputCls}
                                value={form.data.id}
                                onChange={(e: any) =>
                                    form.setData("id", Number(e.target.value))
                                }
                            >
                                {data.ingredients?.map((i: any) => (
                                    <option key={i.id} value={i.id}>
                                        {i.name} ({i.stock_quantity}{" "}
                                        {adminText(i.unit, "unit")})
                                    </option>
                                ))}
                            </select>
                        </label>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <label className="glass-field">
                                Movimiento
                                <select
                                    className={inputCls}
                                    value={form.data.movement_type}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "movement_type",
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="entry">
                                        Ingreso de mercadería
                                    </option>
                                    <option value="exit">
                                        Salida a cocina
                                    </option>
                                    <option value="waste">Merma</option>
                                    <option value="adjustment">
                                        Ajuste de stock físico contado
                                    </option>
                                </select>
                            </label>
                            <label className="glass-field">
                                {form.data.movement_type === "adjustment"
                                    ? "Stock físico real"
                                    : "Cantidad"}
                                <input
                                    type="number"
                                    step="0.001"
                                    required
                                    className={inputCls}
                                    value={form.data.quantity}
                                    onChange={(e: any) =>
                                        form.setData("quantity", e.target.value)
                                    }
                                />
                            </label>
                            {form.data.movement_type === "entry" && (
                                <label className="glass-field">
                                    Costo unitario (S/)
                                    <input
                                        type="number"
                                        step="0.0001"
                                        min="0"
                                        className={inputCls}
                                        value={form.data.unit_cost}
                                        onChange={(e: any) =>
                                            form.setData(
                                                "unit_cost",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                            )}
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label className="glass-field">
                                Guía / Referencia (opcional)
                                <input
                                    className={inputCls}
                                    placeholder="Ej. Guía 001-245"
                                    value={form.data.reference || ""}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "reference",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Motivo / Notas
                                <input
                                    required
                                    className={inputCls}
                                    value={form.data.notes || ""}
                                    onChange={(e: any) =>
                                        form.setData("notes", e.target.value)
                                    }
                                />
                            </label>
                        </div>
                    </>
                )}

                {section === "clientes" && (
                    <>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <label className="glass-field">
                                Tipo de documento
                                <select
                                    className={inputCls}
                                    value={form.data.document_type}
                                    onChange={(e: any) => {
                                        const nextType = e.target.value;
                                        const currentRaw = String(
                                            form.data.document_number || "",
                                        );
                                        const nextNum =
                                            nextType === "SIN_DOCUMENTO"
                                                ? ""
                                                : nextType === "DNI"
                                                  ? currentRaw
                                                        .replace(/\D/g, "")
                                                        .slice(0, 8)
                                                  : nextType === "RUC"
                                                    ? currentRaw
                                                          .replace(/\D/g, "")
                                                          .slice(0, 11)
                                                    : currentRaw
                                                          .replace(
                                                              /[^A-Za-z0-9]/g,
                                                              "",
                                                          )
                                                          .toUpperCase()
                                                          .slice(0, 12);
                                        form.setData({
                                            ...form.data,
                                            document_type: nextType,
                                            document_number: nextNum,
                                        });
                                    }}
                                >
                                    <option value="DNI">DNI (8 dígitos)</option>
                                    <option value="RUC">
                                        RUC (11 dígitos)
                                    </option>
                                    <option value="CE">
                                        Carné extranjería
                                    </option>
                                    <option value="PASAPORTE">Pasaporte</option>
                                    <option value="SIN_DOCUMENTO">
                                        Sin documento
                                    </option>
                                </select>
                            </label>
                            <label className="glass-field">
                                N.° de documento
                                <div className="flex items-center gap-1.5">
                                    <input
                                        className={inputCls}
                                        disabled={
                                            form.data.document_type ===
                                            "SIN_DOCUMENTO"
                                        }
                                        inputMode={
                                            ["DNI", "RUC"].includes(
                                                form.data.document_type,
                                            )
                                                ? "numeric"
                                                : "text"
                                        }
                                        maxLength={
                                            form.data.document_type === "DNI"
                                                ? 8
                                                : form.data.document_type ===
                                                    "RUC"
                                                  ? 11
                                                  : 12
                                        }
                                        placeholder={
                                            form.data.document_type === "DNI"
                                                ? "8 dígitos numéricos"
                                                : form.data.document_type ===
                                                    "RUC"
                                                  ? "11 dígitos numéricos"
                                                  : form.data.document_type ===
                                                      "SIN_DOCUMENTO"
                                                    ? "Sin documento"
                                                    : "Máx. 12 caracteres"
                                        }
                                        value={form.data.document_number}
                                        onChange={(e: any) => {
                                            const docType =
                                                form.data.document_type;
                                            const raw = e.target.value;
                                            const sanitized =
                                                docType === "DNI"
                                                    ? raw
                                                          .replace(/\D/g, "")
                                                          .slice(0, 8)
                                                    : docType === "RUC"
                                                      ? raw
                                                            .replace(/\D/g, "")
                                                            .slice(0, 11)
                                                      : raw
                                                            .replace(
                                                                /[^A-Za-z0-9]/g,
                                                                "",
                                                            )
                                                            .toUpperCase()
                                                            .slice(0, 12);
                                            form.setData(
                                                "document_number",
                                                sanitized,
                                            );
                                        }}
                                    />
                                </div>
                            </label>
                            <label className="glass-field">
                                Fecha de cumpleaños
                                <input
                                    type="date"
                                    className={inputCls}
                                    value={form.data.birth_date || ""}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "birth_date",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                        </div>
                        <label className="glass-field">
                            {form.data.document_type === "RUC"
                                ? "Razón social *"
                                : "Nombre completo *"}
                            <input
                                required
                                maxLength={120}
                                placeholder={
                                    form.data.document_type === "DNI"
                                        ? "Se autocompleta al ingresar los 8 dígitos del DNI o escríbelo aquí"
                                        : form.data.document_type === "RUC"
                                          ? "Se autocompleta al ingresar los 11 dígitos del RUC"
                                          : "Nombres y apellidos del cliente"
                                }
                                className={inputCls}
                                value={form.data.full_name}
                                onChange={(e: any) =>
                                    form.setData("full_name", e.target.value)
                                }
                            />
                        </label>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label className="glass-field">
                                Celular (9 dígitos)
                                <input
                                    required
                                    inputMode="numeric"
                                    maxLength={9}
                                    placeholder="Ej. 987654321"
                                    className={inputCls}
                                    value={form.data.phone}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "phone",
                                            e.target.value
                                                .replace(/\D/g, "")
                                                .slice(0, 9),
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Correo electrónico
                                <input
                                    type="email"
                                    maxLength={190}
                                    className={inputCls}
                                    value={form.data.email}
                                    onChange={(e: any) =>
                                        form.setData("email", e.target.value)
                                    }
                                />
                            </label>
                        </div>
                        {editing && (
                            <label className="glass-field">
                                Estado del cliente
                                <select
                                    className={inputCls}
                                    value={form.data.status || "active"}
                                    onChange={(e: any) =>
                                        form.setData("status", e.target.value)
                                    }
                                >
                                    <option value="active">Activo</option>
                                    <option value="inactive">Inactivo</option>
                                </select>
                            </label>
                        )}
                        <label className="glass-field">
                            Notas CRM (alergias, preferencias, referencias)
                            <textarea
                                rows={2}
                                className={inputCls}
                                value={form.data.notes || ""}
                                onChange={(e: any) =>
                                    form.setData("notes", e.target.value)
                                }
                            />
                        </label>
                        {editing && (
                            <div className="flex flex-wrap gap-2 pt-2 border-t border-slate-200">
                                <button
                                    type="button"
                                    className="glass-btn glass-btn-sm text-red-600"
                                    onClick={() =>
                                        router.post(
                                            "/admin/acciones/customers",
                                            {
                                                action: "customer.delete",
                                                id: editing.id,
                                            },
                                            {
                                                preserveScroll: true,
                                                onSuccess: close,
                                                onError: (errors: any) =>
                                                    form.setError(errors),
                                            },
                                        )
                                    }
                                >
                                    Eliminar / Archivar cliente
                                </button>
                            </div>
                        )}
                    </>
                )}

                {section === "reservas" && (
                    <>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label className="glass-field">
                                Cliente *
                                <input
                                    required
                                    className={inputCls}
                                    value={form.data.customer_name}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "customer_name",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Correo electrónico (opcional)
                                <input
                                    type="email"
                                    className={inputCls}
                                    value={form.data.email || ""}
                                    onChange={(e: any) =>
                                        form.setData("email", e.target.value)
                                    }
                                />
                            </label>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <label className="glass-field">
                                Celular (9 dígitos) *
                                <input
                                    required
                                    inputMode="numeric"
                                    maxLength={9}
                                    placeholder="Ej. 987654321"
                                    className={inputCls}
                                    value={form.data.phone}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "phone",
                                            e.target.value
                                                .replace(/\D/g, "")
                                                .slice(0, 9),
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Personas *
                                <input
                                    type="number"
                                    min={1}
                                    max={30}
                                    className={inputCls}
                                    value={form.data.guest_count}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "guest_count",
                                            Number(e.target.value),
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Duración (min)
                                <input
                                    type="number"
                                    min={30}
                                    max={360}
                                    step={15}
                                    className={inputCls}
                                    value={form.data.duration_minutes || 120}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "duration_minutes",
                                            Number(e.target.value),
                                        )
                                    }
                                />
                            </label>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label className="glass-field">
                                Fecha y hora *
                                <input
                                    type="datetime-local"
                                    min={
                                        !editing
                                            ? new Intl.DateTimeFormat("sv-SE", {
                                                  timeZone: "America/Lima",
                                                  year: "numeric",
                                                  month: "2-digit",
                                                  day: "2-digit",
                                                  hour: "2-digit",
                                                  minute: "2-digit",
                                                  hour12: false,
                                              })
                                                  .format(new Date())
                                                  .replace(" ", "T")
                                            : undefined
                                    }
                                    required
                                    className={inputCls}
                                    value={form.data.reservation_at}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "reservation_at",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            {editing && (
                                <label className="glass-field">
                                    Estado de la reserva
                                    <select
                                        className={inputCls}
                                        value={form.data.status}
                                        onChange={(e: any) =>
                                            form.setData(
                                                "status",
                                                e.target.value,
                                            )
                                        }
                                    >
                                        {[
                                            {
                                                value: "Pendiente",
                                                label: "Pendiente",
                                            },
                                            {
                                                value: "Confirmada",
                                                label: "Confirmada (Anticipo abonado)",
                                            },
                                            {
                                                value: "Sentada",
                                                label: "Sentada (En mesa / Servicio)",
                                            },
                                            {
                                                value: "Completada",
                                                label: "Completada (Consumo pagado)",
                                            },
                                            {
                                                value: "Cancelada",
                                                label: "Cancelada",
                                            },
                                            {
                                                value: "No asistió",
                                                label: `No asistió (Retener anticipo S/ ${Number((data as any)?.settings?.advance_amount ?? (data as any)?.reservation_settings?.advance_amount ?? 50)})`,
                                            },
                                        ].map((opt: any) => (
                                            <option
                                                key={opt.value}
                                                value={opt.value}
                                            >
                                                {opt.label}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}
                        </div>
                        <div className="glass-field">
                            <span className="block mb-1.5">
                                Mesas asignadas (S/{" "}
                                {Number(
                                    (data as any)?.settings?.advance_amount ??
                                        (data as any)?.reservation_settings
                                            ?.advance_amount ??
                                        50,
                                )}{" "}
                                de anticipo referencial)
                            </span>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                {data.tables
                                    ?.filter(
                                        (table: any) =>
                                            table.is_active &&
                                            table.operational_status !==
                                                "maintenance",
                                    )
                                    .map((table: any) => {
                                        const selected =
                                            form.data.table_ids.includes(
                                                table.id,
                                            );
                                        return (
                                            <button
                                                key={table.id}
                                                type="button"
                                                onClick={() => {
                                                    const nextIds = selected
                                                        ? form.data.table_ids.filter(
                                                              (id: any) =>
                                                                  id !==
                                                                  table.id,
                                                          )
                                                        : [
                                                              ...form.data
                                                                  .table_ids,
                                                              table.id,
                                                          ];
                                                    form.setData({
                                                        ...form.data,
                                                        table_ids: nextIds,
                                                        table_id:
                                                            nextIds[0] ||
                                                            form.data.table_id,
                                                    });
                                                }}
                                                className={`flex items-center justify-between gap-2 px-3 py-2 rounded-xl border text-left text-xs transition-all cursor-pointer ${
                                                    selected
                                                        ? "border-[#004797] bg-[#004797]/10 text-[#004797] font-bold shadow-xs"
                                                        : "border-slate-200 bg-white/80 text-slate-700 hover:border-blue-300"
                                                }`}
                                            >
                                                <span className="truncate">
                                                    {table.label}
                                                    {table.join_group
                                                        ? ` · ${table.join_group}`
                                                        : ""}
                                                </span>
                                                <span className="shrink-0 text-[11px] opacity-80">
                                                    {table.capacity} pax
                                                </span>
                                            </button>
                                        );
                                    })}
                            </div>
                        </div>
                        <label className="glass-field">
                            Notas / ocasión especial
                            <textarea
                                rows={2}
                                className={inputCls}
                                value={form.data.notes || ""}
                                onChange={(e: any) =>
                                    form.setData("notes", e.target.value)
                                }
                            />
                        </label>
                        {editing && (
                            <div className="flex flex-wrap gap-2 pt-2 border-t border-slate-200">
                                <button
                                    type="button"
                                    className="glass-btn glass-btn-sm text-red-600"
                                    onClick={() =>
                                        router.post(
                                            "/admin/acciones/reservations",
                                            {
                                                action: "reservation.delete",
                                                id: editing.id,
                                            },
                                            {
                                                preserveScroll: true,
                                                onSuccess: close,
                                                onError: (errors: any) =>
                                                    form.setError(errors),
                                            },
                                        )
                                    }
                                >
                                    Eliminar reserva
                                </button>
                            </div>
                        )}
                    </>
                )}

                {section === "caja" && (
                    <>
                        {data.session && (
                            <label className="glass-field">
                                Operación de caja
                                <select
                                    className={inputCls}
                                    value={form.data.action}
                                    onChange={(e: any) =>
                                        form.setData("action", e.target.value)
                                    }
                                >
                                    <option value="close">
                                        Cerrar turno de caja (Arqueo)
                                    </option>
                                    <option value="movement">
                                        Registrar ingreso / egreso de caja chica
                                    </option>
                                </select>
                            </label>
                        )}
                        {form.data.action === "movement" ? (
                            <>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <label className="glass-field">
                                        Tipo de movimiento
                                        <select
                                            className={inputCls}
                                            value={
                                                form.data.movement_type ||
                                                "expense"
                                            }
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "movement_type",
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            <option value="income">
                                                Ingreso manual (+)
                                            </option>
                                            <option value="expense">
                                                Egreso / Gasto de caja (-)
                                            </option>
                                        </select>
                                    </label>
                                    <label className="glass-field">
                                        Importe (S/) *
                                        <input
                                            type="number"
                                            step="0.10"
                                            min="0.10"
                                            required
                                            className={inputCls}
                                            value={form.data.amount}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "amount",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                </div>
                                <label className="glass-field">
                                    Comprobante / Referencia
                                    <input
                                        className={inputCls}
                                        value={form.data.reference || ""}
                                        onChange={(e: any) =>
                                            form.setData(
                                                "reference",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="glass-field">
                                    Concepto / Motivo *
                                    <input
                                        required
                                        className={inputCls}
                                        value={form.data.notes || ""}
                                        onChange={(e: any) =>
                                            form.setData(
                                                "notes",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                            </>
                        ) : (
                            <>
                                <label className="glass-field">
                                    {data.session
                                        ? "Efectivo contado al cierre (S/)"
                                        : "Monto inicial de apertura (S/)"}
                                    <input
                                        type="number"
                                        step="0.10"
                                        required
                                        className={inputCls}
                                        value={
                                            data.session
                                                ? form.data.counted_closing
                                                : form.data.opening_amount
                                        }
                                        onChange={(e: any) =>
                                            form.setData(
                                                data.session
                                                    ? "counted_closing"
                                                    : "opening_amount",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="glass-field">
                                    Observaciones de caja
                                    <input
                                        className={inputCls}
                                        value={form.data.notes || ""}
                                        onChange={(e: any) =>
                                            form.setData(
                                                "notes",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                            </>
                        )}
                    </>
                )}

                {section === "cocina" &&
                    (kitchenStatus ? (
                        <div className="glass-field">
                            <span>Estado actual: {kitchenRow.status}</span>
                            <span>Siguiente paso: {kitchenStatus.label}</span>
                        </div>
                    ) : (
                        <p>Esta preparación ya no tiene cambios disponibles.</p>
                    ))}

                {section === "delivery" && (
                    <label className="glass-field">
                        Nuevo estado operativo
                        <select
                            className={inputCls}
                            value={form.data.status}
                            onChange={(e: any) =>
                                form.setData("status", e.target.value)
                            }
                        >
                            {["En reparto", "Entregado", "Incidencia"].map(
                                (s) => (
                                    <option key={s} value={s}>
                                        {s}
                                    </option>
                                ),
                            )}
                        </select>
                    </label>
                )}

                {section === "delivery" && (
                    <>
                        <label className="glass-field">
                            Notas de incidencia
                            <textarea
                                className={inputCls}
                                required={form.data.status === "Incidencia"}
                                maxLength={500}
                                value={form.data.incident_notes}
                                onChange={(event: any) =>
                                    form.setData(
                                        "incident_notes",
                                        event.target.value,
                                    )
                                }
                            />
                        </label>
                        {(auth?.user?.permissions?.includes(
                            "despacho.actualizar",
                        ) ||
                            auth?.user?.permissions?.includes(
                                "delivery.manage",
                            )) && (
                            <>
                                <label className="glass-field">
                                    Repartidor asignado
                                    <select
                                        className={inputCls}
                                        value={form.data.courier_user_id}
                                        onChange={(event: any) =>
                                            form.setData(
                                                "courier_user_id",
                                                event.target.value
                                                    ? Number(event.target.value)
                                                    : "",
                                            )
                                        }
                                    >
                                        <option value="">Sin asignar</option>
                                        {data.couriers?.map((courier) => (
                                            <option
                                                key={courier.id}
                                                value={courier.id}
                                            >
                                                {courier.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="glass-field">
                                    Teléfono del destinatario (9 dígitos)
                                    <input
                                        className={inputCls}
                                        inputMode="numeric"
                                        maxLength={9}
                                        placeholder="9 dígitos"
                                        value={form.data.recipient_phone}
                                        onChange={(event: any) =>
                                            form.setData(
                                                "recipient_phone",
                                                event.target.value
                                                    .replace(/\D/g, "")
                                                    .slice(0, 9),
                                            )
                                        }
                                    />
                                </label>
                                <label className="glass-field">
                                    Dirección de entrega
                                    <input
                                        className={inputCls}
                                        maxLength={255}
                                        value={form.data.address_line}
                                        onChange={(event: any) =>
                                            form.setData(
                                                "address_line",
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <label className="glass-field">
                                    Hora estimada de entrega
                                    <input
                                        type="datetime-local"
                                        className={inputCls}
                                        value={form.data.estimated_delivery_at}
                                        onChange={(event: any) =>
                                            form.setData(
                                                "estimated_delivery_at",
                                                event.target.value,
                                            )
                                        }
                                    />
                                </label>
                                <button
                                    className="glass-btn"
                                    type="button"
                                    onClick={() =>
                                        router.post(
                                            "/admin/acciones/operations",
                                            {
                                                ...form.data,
                                                action: "save_delivery",
                                            },
                                            {
                                                preserveScroll: true,
                                                onSuccess: close,
                                                onError: (errors: any) =>
                                                    form.setError(errors),
                                            },
                                        )
                                    }
                                >
                                    Guardar asignación y dirección
                                </button>
                            </>
                        )}
                    </>
                )}

                {section === "compras" && (
                    <>
                        {!editing && (
                            <label className="glass-field">
                                Tipo de registro en Compras
                                <select
                                    className={inputCls}
                                    value={form.data.action}
                                    onChange={(e: any) =>
                                        form.setData("action", e.target.value)
                                    }
                                >
                                    <option value="supplier.save">
                                        Ficha de Proveedor
                                    </option>
                                    <option value="order.create">
                                        Emitir Orden de Compra de Insumos
                                    </option>
                                </select>
                            </label>
                        )}

                        {form.data.action === "order.create" ? (
                            <>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <label className="glass-field">
                                        Proveedor *
                                        <select
                                            className={inputCls}
                                            value={form.data.supplier_id}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "supplier_id",
                                                    Number(e.target.value),
                                                )
                                            }
                                        >
                                            {(data.suppliers || []).map(
                                                (s: any) => (
                                                    <option
                                                        key={s.id}
                                                        value={s.id}
                                                    >
                                                        {s.name}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </label>
                                    <label className="glass-field">
                                        Fecha esperada
                                        <input
                                            type="date"
                                            className={inputCls}
                                            value={
                                                form.data.expected_date || ""
                                            }
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "expected_date",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                </div>
                                <div className="glass-field border-t pt-2">
                                    <div className="flex items-center justify-between mb-1.5">
                                        <span>Insumos a comprar</span>
                                        <button
                                            type="button"
                                            className="glass-btn glass-btn-sm text-xs"
                                            onClick={() =>
                                                form.setData("items", [
                                                    ...(form.data.items || []),
                                                    {
                                                        ingredient_id:
                                                            data
                                                                .ingredients?.[0]
                                                                ?.id || 1,
                                                        quantity: "5",
                                                        unit_cost: "10.00",
                                                    },
                                                ])
                                            }
                                        >
                                            + Insumo
                                        </button>
                                    </div>
                                    {(form.data.items || []).map(
                                        (it: any, idx: number) => (
                                            <div
                                                key={idx}
                                                className="grid grid-cols-12 gap-2 items-center mb-1.5"
                                            >
                                                <select
                                                    className={`${inputCls} col-span-6`}
                                                    value={it.ingredient_id}
                                                    onChange={(e: any) => {
                                                        const copy = [
                                                            ...form.data.items,
                                                        ];
                                                        copy[idx] = {
                                                            ...copy[idx],
                                                            ingredient_id:
                                                                Number(
                                                                    e.target
                                                                        .value,
                                                                ),
                                                        };
                                                        form.setData(
                                                            "items",
                                                            copy,
                                                        );
                                                    }}
                                                >
                                                    {(
                                                        data.ingredients ||
                                                        ingredients ||
                                                        []
                                                    ).map((ing: any) => (
                                                        <option
                                                            key={ing.id}
                                                            value={ing.id}
                                                        >
                                                            {ing.name} (
                                                            {ing.unit})
                                                        </option>
                                                    ))}
                                                </select>
                                                <input
                                                    type="number"
                                                    step="0.1"
                                                    min="0.1"
                                                    className={`${inputCls} col-span-3`}
                                                    placeholder="Cant."
                                                    value={it.quantity}
                                                    onChange={(e: any) => {
                                                        const copy = [
                                                            ...form.data.items,
                                                        ];
                                                        copy[idx] = {
                                                            ...copy[idx],
                                                            quantity:
                                                                e.target.value,
                                                        };
                                                        form.setData(
                                                            "items",
                                                            copy,
                                                        );
                                                    }}
                                                />
                                                <input
                                                    type="number"
                                                    step="0.1"
                                                    min="0.01"
                                                    className={`${inputCls} col-span-3`}
                                                    placeholder="Costo unit."
                                                    value={it.unit_cost}
                                                    onChange={(e: any) => {
                                                        const copy = [
                                                            ...form.data.items,
                                                        ];
                                                        copy[idx] = {
                                                            ...copy[idx],
                                                            unit_cost:
                                                                e.target.value,
                                                        };
                                                        form.setData(
                                                            "items",
                                                            copy,
                                                        );
                                                    }}
                                                />
                                            </div>
                                        ),
                                    )}
                                </div>
                            </>
                        ) : (
                            <>
                                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                    <label className="glass-field">
                                        RUC (11 dígitos)
                                        <div className="flex items-center gap-1.5">
                                            <input
                                                className={inputCls}
                                                inputMode="numeric"
                                                maxLength={11}
                                                placeholder="11 dígitos numéricos"
                                                value={form.data.tax_id}
                                                onChange={(e: any) => {
                                                    form.setData(
                                                        "tax_id",
                                                        e.target.value
                                                            .replace(/\D/g, "")
                                                            .slice(0, 11),
                                                    );
                                                }}
                                            />
                                        </div>
                                    </label>
                                    <label className="glass-field">
                                        Teléfono / Celular (9 dígitos)
                                        <input
                                            className={inputCls}
                                            inputMode="numeric"
                                            maxLength={9}
                                            placeholder="9 dígitos"
                                            value={form.data.phone}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "phone",
                                                    e.target.value
                                                        .replace(/\D/g, "")
                                                        .slice(0, 9),
                                                )
                                            }
                                        />
                                    </label>
                                    <label className="glass-field">
                                        Correo electrónico
                                        <input
                                            type="email"
                                            maxLength={190}
                                            className={inputCls}
                                            value={form.data.email || ""}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "email",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                </div>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <label className="glass-field">
                                        Razón social del proveedor *
                                        <input
                                            required
                                            maxLength={160}
                                            placeholder="Se autocompleta con el RUC o escríbelo aquí"
                                            className={inputCls}
                                            value={form.data.name}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "name",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <label className="glass-field">
                                        Persona de contacto
                                        <input
                                            maxLength={120}
                                            className={inputCls}
                                            value={form.data.contact_name || ""}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "contact_name",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                </div>
                                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                    <label className="glass-field sm:col-span-2">
                                        Dirección
                                        <input
                                            className={inputCls}
                                            value={form.data.address || ""}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "address",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                    <label className="glass-field">
                                        Ciudad / Distrito
                                        <input
                                            className={inputCls}
                                            value={form.data.city || ""}
                                            onChange={(e: any) =>
                                                form.setData(
                                                    "city",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </label>
                                </div>
                                {editing && (
                                    <div className="flex flex-wrap gap-2 pt-2 border-t border-slate-200">
                                        <button
                                            type="button"
                                            className="glass-btn glass-btn-sm"
                                            onClick={() =>
                                                router.post(
                                                    "/admin/acciones/purchasing",
                                                    {
                                                        action: "supplier.status",
                                                        id: editing.id,
                                                        status:
                                                            editing.status ===
                                                            "active"
                                                                ? "inactive"
                                                                : "active",
                                                    },
                                                    {
                                                        preserveScroll: true,
                                                        onSuccess: close,
                                                    },
                                                )
                                            }
                                        >
                                            {editing.status === "active"
                                                ? "Desactivar proveedor"
                                                : "Activar proveedor"}
                                        </button>
                                        <button
                                            type="button"
                                            className="glass-btn glass-btn-sm text-red-600"
                                            onClick={() =>
                                                router.post(
                                                    "/admin/acciones/purchasing",
                                                    {
                                                        action: "supplier.delete",
                                                        id: editing.id,
                                                    },
                                                    {
                                                        preserveScroll: true,
                                                        onSuccess: close,
                                                    },
                                                )
                                            }
                                        >
                                            Eliminar proveedor
                                        </button>
                                    </div>
                                )}
                            </>
                        )}
                    </>
                )}

                {section === "promociones" && (
                    <>
                        <div className="grid grid-cols-2 gap-3">
                            <label className="glass-field">
                                Tipo de promoción
                                <select
                                    className={inputCls}
                                    value={form.data.promotion_type}
                                    onChange={(e: any) => {
                                        const promotionType = e.target.value;
                                        form.setData({
                                            ...form.data,
                                            promotion_type: promotionType,
                                            code:
                                                promotionType === "automatic"
                                                    ? ""
                                                    : form.data.code ||
                                                      "DESEGO15",
                                        });
                                    }}
                                >
                                    <option value="coupon">
                                        Cupón con código
                                    </option>
                                    <option value="automatic">
                                        Automática
                                    </option>
                                </select>
                            </label>
                            {form.data.promotion_type === "coupon" && (
                                <label className="glass-field">
                                    Código del cupón
                                    <input
                                        required
                                        className={inputCls}
                                        value={form.data.code}
                                        onChange={(e: any) =>
                                            form.setData("code", e.target.value)
                                        }
                                    />
                                </label>
                            )}
                            <label className="glass-field">
                                Tipo de descuento
                                <select
                                    className={inputCls}
                                    value={form.data.discount_type}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "discount_type",
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="percentage">
                                        Porcentaje (%)
                                    </option>
                                    <option value="fixed">
                                        Monto fijo (S/)
                                    </option>
                                </select>
                            </label>
                            <label className="glass-field">
                                {form.data.discount_type === "percentage"
                                    ? "Descuento (%)"
                                    : "Descuento (S/)"}
                                <input
                                    type="number"
                                    required
                                    min="0.01"
                                    max={
                                        form.data.discount_type === "percentage"
                                            ? 100
                                            : 1000000
                                    }
                                    step="0.01"
                                    className={inputCls}
                                    value={form.data.discount_value}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "discount_value",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Límite de usos por cliente
                                <select
                                    className={inputCls}
                                    value={form.data.per_customer_limit}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "per_customer_limit",
                                            Number(e.target.value),
                                        )
                                    }
                                >
                                    <option value={1}>
                                        Una vez por cliente
                                    </option>
                                    <option value={0}>
                                        Sin límite de usos
                                    </option>
                                    {Number(form.data.per_customer_limit) >
                                        1 && (
                                        <option
                                            value={form.data.per_customer_limit}
                                        >
                                            Mantener límite actual:{" "}
                                            {form.data.per_customer_limit}
                                        </option>
                                    )}
                                </select>
                                <small>
                                    El uso ilimitado por cliente no elimina la
                                    fecha de vigencia ni el límite total.
                                </small>
                            </label>
                            <label className="glass-field">
                                Compra mínima (S/)
                                <input
                                    type="number"
                                    min="0"
                                    max="1000000"
                                    step="0.01"
                                    className={inputCls}
                                    value={form.data.min_subtotal}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "min_subtotal",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Límite total de usos
                                <input
                                    type="number"
                                    min="1"
                                    max="100000000"
                                    step="1"
                                    placeholder="Sin límite"
                                    className={inputCls}
                                    value={form.data.usage_limit}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "usage_limit",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Descuento máximo (S/)
                                <input
                                    type="number"
                                    min="0.01"
                                    max="1000000"
                                    step="0.01"
                                    placeholder="Sin tope"
                                    className={inputCls}
                                    value={form.data.max_discount}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "max_discount",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Válida desde
                                <input
                                    type="datetime-local"
                                    required
                                    className={inputCls}
                                    value={form.data.starts_at}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "starts_at",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Válida hasta
                                <input
                                    type="datetime-local"
                                    className={inputCls}
                                    value={form.data.ends_at}
                                    onChange={(e: any) =>
                                        form.setData("ends_at", e.target.value)
                                    }
                                />
                            </label>
                        </div>
                        <label className="glass-field">
                            Nombre de la promoción
                            <input
                                required
                                className={inputCls}
                                value={form.data.name}
                                onChange={(e: any) =>
                                    form.setData("name", e.target.value)
                                }
                            />
                        </label>
                        <label className="glass-field">
                            Descripción (opcional)
                            <textarea
                                maxLength={255}
                                className={inputCls}
                                value={form.data.description}
                                onChange={(e: any) =>
                                    form.setData("description", e.target.value)
                                }
                            />
                        </label>
                        {editing && (
                            <div className="flex flex-wrap gap-2 pt-2 border-t border-slate-200">
                                <button
                                    type="button"
                                    className="glass-btn glass-btn-sm"
                                    onClick={() =>
                                        router.post(
                                            "/admin/acciones/promotions",
                                            {
                                                action: "toggle",
                                                id: editing.id,
                                                status:
                                                    editing.status === "active"
                                                        ? "inactive"
                                                        : "active",
                                            },
                                            {
                                                preserveScroll: true,
                                                onSuccess: close,
                                            },
                                        )
                                    }
                                >
                                    {editing.status === "active"
                                        ? "Desactivar promoción"
                                        : "Activar promoción"}
                                </button>
                                <button
                                    type="button"
                                    className="glass-btn glass-btn-sm text-red-600"
                                    onClick={() =>
                                        router.post(
                                            "/admin/acciones/promotions",
                                            {
                                                action: "delete",
                                                id: editing.id,
                                            },
                                            {
                                                preserveScroll: true,
                                                onSuccess: close,
                                            },
                                        )
                                    }
                                >
                                    Eliminar promoción
                                </button>
                            </div>
                        )}
                    </>
                )}

                {section === "fidelizacion" && (
                    <>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <label className="glass-field">
                                Código del beneficio *
                                <input
                                    required
                                    className={inputCls}
                                    value={form.data.reward_code || ""}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "reward_code",
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field sm:col-span-2">
                                Nombre del beneficio *
                                <input
                                    required
                                    className={inputCls}
                                    value={form.data.name}
                                    onChange={(e: any) =>
                                        form.setData("name", e.target.value)
                                    }
                                />
                            </label>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <label className="glass-field">
                                Tipo de beneficio
                                <select
                                    className={inputCls}
                                    value={form.data.reward_type || "discount"}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "reward_type",
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="discount">
                                        Descuento en soles
                                    </option>
                                    <option value="free_product">
                                        Plato gratis de carta
                                    </option>
                                </select>
                            </label>
                            <label className="glass-field">
                                Puntos requeridos *
                                <input
                                    type="number"
                                    required
                                    min={1}
                                    className={inputCls}
                                    value={form.data.points_cost}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "points_cost",
                                            Number(e.target.value),
                                        )
                                    }
                                />
                            </label>
                            {form.data.reward_type === "free_product" ? (
                                <label className="glass-field">
                                    Plato a entregar *
                                    <select
                                        className={inputCls}
                                        value={
                                            form.data.product_id ||
                                            catalog?.products?.[0]?.id ||
                                            ""
                                        }
                                        onChange={(e: any) =>
                                            form.setData(
                                                "product_id",
                                                Number(e.target.value),
                                            )
                                        }
                                    >
                                        {(
                                            data.products ||
                                            catalog?.products ||
                                            []
                                        ).map((p: any) => (
                                            <option key={p.id} value={p.id}>
                                                {p.name}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            ) : (
                                <label className="glass-field">
                                    Valor descuento (S/) *
                                    <input
                                        type="number"
                                        step="0.10"
                                        required
                                        className={inputCls}
                                        value={form.data.discount_amount}
                                        onChange={(e: any) =>
                                            form.setData(
                                                "discount_amount",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                            )}
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label className="glass-field">
                                Límite de stock / canjes (opcional)
                                <input
                                    type="number"
                                    min={1}
                                    placeholder="Sin límite"
                                    className={inputCls}
                                    value={form.data.stock_limit ?? ""}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "stock_limit",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Descripción
                                <input
                                    className={inputCls}
                                    value={form.data.description || ""}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "description",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label className="glass-field">
                                Inicio de vigencia (Perú)
                                <input
                                    type="datetime-local"
                                    className={inputCls}
                                    required
                                    value={form.data.starts_at}
                                    onChange={(event: any) =>
                                        form.setData(
                                            "starts_at",
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Fin de vigencia (opcional)
                                <input
                                    type="datetime-local"
                                    className={inputCls}
                                    min={form.data.starts_at}
                                    value={form.data.ends_at}
                                    onChange={(event: any) =>
                                        form.setData(
                                            "ends_at",
                                            event.target.value,
                                        )
                                    }
                                />
                            </label>
                        </div>
                        {editing && (
                            <div className="flex flex-wrap gap-2 pt-2 border-t border-slate-200">
                                <button
                                    type="button"
                                    className="glass-btn glass-btn-sm"
                                    onClick={() =>
                                        router.post(
                                            "/admin/acciones/loyalty",
                                            {
                                                action: "reward.toggle",
                                                id: editing.id,
                                                status:
                                                    editing.status === "active"
                                                        ? "inactive"
                                                        : "active",
                                            },
                                            {
                                                preserveScroll: true,
                                                onSuccess: close,
                                            },
                                        )
                                    }
                                >
                                    {editing.status === "active"
                                        ? "Desactivar beneficio"
                                        : "Activar beneficio"}
                                </button>
                                <button
                                    type="button"
                                    className="glass-btn glass-btn-sm text-red-600"
                                    onClick={() =>
                                        router.post(
                                            "/admin/acciones/loyalty",
                                            {
                                                action: "reward.delete",
                                                id: editing.id,
                                            },
                                            {
                                                preserveScroll: true,
                                                onSuccess: close,
                                            },
                                        )
                                    }
                                >
                                    Eliminar beneficio
                                </button>
                            </div>
                        )}
                    </>
                )}

                {section === "equipo" && (
                    <>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <label className="glass-field">
                                Código colaborador *
                                <input
                                    required
                                    className={inputCls}
                                    value={form.data.employee_code || ""}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "employee_code",
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field sm:col-span-2">
                                Nombre completo *
                                <input
                                    required
                                    className={inputCls}
                                    value={form.data.full_name}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "full_name",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <label className="glass-field">
                                Puesto *
                                <input
                                    required
                                    className={inputCls}
                                    value={form.data.job_title}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "job_title",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Celular (9 dígitos)
                                <input
                                    className={inputCls}
                                    inputMode="numeric"
                                    maxLength={9}
                                    placeholder="9 dígitos"
                                    value={form.data.phone}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "phone",
                                            e.target.value
                                                .replace(/\D/g, "")
                                                .slice(0, 9),
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Correo electrónico
                                <input
                                    type="email"
                                    className={inputCls}
                                    value={form.data.email || ""}
                                    onChange={(e: any) =>
                                        form.setData("email", e.target.value)
                                    }
                                />
                            </label>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <label className="glass-field">
                                Tipo de contrato
                                <select
                                    className={inputCls}
                                    value={
                                        form.data.employment_type || "full_time"
                                    }
                                    onChange={(e: any) =>
                                        form.setData(
                                            "employment_type",
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="full_time">
                                        Tiempo completo
                                    </option>
                                    <option value="part_time">
                                        Medio tiempo
                                    </option>
                                    <option value="temporary">Temporal</option>
                                    <option value="contractor">
                                        Locación / Externo
                                    </option>
                                </select>
                            </label>
                            <label className="glass-field">
                                Fecha de ingreso
                                <input
                                    type="date"
                                    className={inputCls}
                                    value={form.data.hire_date || ""}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "hire_date",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Tarifa / hora (S/)
                                <input
                                    type="number"
                                    step="0.50"
                                    min="0"
                                    className={inputCls}
                                    value={form.data.hourly_rate ?? ""}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "hourly_rate",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <label className="glass-field">
                                Cuenta vinculada
                                <select
                                    className={inputCls}
                                    value={form.data.user_id || ""}
                                    onChange={(event: any) =>
                                        form.setData(
                                            "user_id",
                                            event.target.value
                                                ? Number(event.target.value)
                                                : null,
                                        )
                                    }
                                >
                                    <option value="">
                                        Sin cuenta vinculada
                                    </option>
                                    {data.users?.map((user: any) => (
                                        <option key={user.id} value={user.id}>
                                            {user.name} · {user.role_name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="glass-field">
                                Sucursal
                                <select
                                    className={inputCls}
                                    value={form.data.branch_id || ""}
                                    onChange={(event: any) =>
                                        form.setData(
                                            "branch_id",
                                            event.target.value
                                                ? Number(event.target.value)
                                                : null,
                                        )
                                    }
                                >
                                    <option value="">Sin sucursal</option>
                                    {data.branches?.map((branch: any) => (
                                        <option
                                            key={branch.id}
                                            value={branch.id}
                                        >
                                            {branch.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="glass-field">
                                Estado
                                <select
                                    className={inputCls}
                                    value={form.data.status || "active"}
                                    onChange={(e: any) =>
                                        form.setData("status", e.target.value)
                                    }
                                >
                                    <option value="active">Activo</option>
                                    <option value="inactive">Inactivo</option>
                                </select>
                            </label>
                        </div>
                        {editing && (
                            <div className="flex flex-wrap gap-2 pt-2 border-t border-slate-200">
                                <button
                                    type="button"
                                    className="glass-btn glass-btn-sm text-red-600"
                                    onClick={() =>
                                        router.post(
                                            "/admin/acciones/workforce",
                                            {
                                                action: "employee.delete",
                                                id: editing.id,
                                            },
                                            {
                                                preserveScroll: true,
                                                onSuccess: close,
                                            },
                                        )
                                    }
                                >
                                    Eliminar / Archivar colaborador
                                </button>
                            </div>
                        )}
                    </>
                )}

                {section === "usuarios" && (
                    <>
                        <label className="glass-field">
                            Nombre *
                            <input
                                required
                                className={inputCls}
                                value={form.data.name}
                                onChange={(e: any) =>
                                    form.setData("name", e.target.value)
                                }
                            />
                        </label>
                        <label className="glass-field">
                            Correo corporativo *
                            <input
                                type="email"
                                required
                                className={inputCls}
                                value={form.data.email}
                                onChange={(e: any) =>
                                    form.setData("email", e.target.value)
                                }
                            />
                        </label>
                        <label className="glass-field">
                            {editing
                                ? "Nueva contraseña (opcional · mínimo 10 caracteres)"
                                : "Contraseña inicial *"}
                            <input
                                type="password"
                                required={!editing}
                                minLength={10}
                                placeholder={
                                    editing
                                        ? "Dejar en blanco para mantener la actual"
                                        : "Mínimo 10 caracteres"
                                }
                                className={inputCls}
                                value={form.data.password}
                                onChange={(e: any) =>
                                    form.setData("password", e.target.value)
                                }
                            />
                        </label>
                        <label className="glass-field">
                            Rol asignado
                            <select
                                className={inputCls}
                                value={form.data.role_id}
                                onChange={(e: any) =>
                                    form.setData(
                                        "role_id",
                                        Number(e.target.value),
                                    )
                                }
                            >
                                {data.roles
                                    ?.filter(
                                        (r: any) =>
                                            (r.code !== "admin" &&
                                                r.code !== "administrador") ||
                                            auth?.user?.role_code === "admin" ||
                                            auth?.user?.role_code ===
                                                "administrador",
                                    )
                                    .map((r: any) => (
                                        <option key={r.id} value={r.id}>
                                            {adminText(r.name, "role_name")}
                                        </option>
                                    ))}
                            </select>
                        </label>
                        {editing &&
                            !editing.is_self &&
                            (auth?.user?.permissions?.includes(
                                "roles.administrar",
                            ) ||
                                auth?.user?.permissions?.includes(
                                    "users.deactivate",
                                )) && (
                                <div className="flex flex-wrap gap-2 pt-2 border-t border-slate-200">
                                    <button
                                        type="button"
                                        className="glass-btn glass-btn-sm"
                                        onClick={() =>
                                            router.post(
                                                "/admin/acciones/users",
                                                {
                                                    action: "status",
                                                    id: editing.id,
                                                    status:
                                                        editing.status ===
                                                        "active"
                                                            ? "inactive"
                                                            : "active",
                                                },
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: close,
                                                },
                                            )
                                        }
                                    >
                                        {editing.status === "active"
                                            ? "Desactivar cuenta"
                                            : "Activar cuenta"}
                                    </button>
                                    <button
                                        type="button"
                                        className="glass-btn glass-btn-sm text-red-600"
                                        onClick={() =>
                                            router.post(
                                                "/admin/acciones/users",
                                                {
                                                    action: "delete",
                                                    id: editing.id,
                                                },
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: close,
                                                },
                                            )
                                        }
                                    >
                                        Eliminar / Archivar cuenta
                                    </button>
                                </div>
                            )}
                    </>
                )}

                {section === "backups" && (
                    <p className="glass-muted-text">
                        Se generará una copia cifrada instantánea de la base de
                        datos MySQL con firma de integridad SHA-256.
                    </p>
                )}

                {section === "soporte" && editing && (
                    <>
                        <div className="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2 text-xs mb-3">
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2">
                                <div className="flex items-center gap-2">
                                    <span className="font-bold text-sm tracking-wide text-[#004797]">
                                        #
                                        {editing.ticket_number ||
                                            `TCK-${String(editing.id).padStart(6, "0")}`}
                                    </span>
                                    <span className="px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 font-medium text-[11px]">
                                        {adminText(
                                            editing.category,
                                            "category",
                                            "soporte",
                                        )}
                                    </span>
                                </div>
                                <AdminStatusBadge
                                    value={form.data.status || editing.status}
                                    field="status"
                                    section="soporte"
                                />
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-slate-600">
                                <div>
                                    <strong className="text-slate-800">
                                        Cliente:
                                    </strong>{" "}
                                    {editing.creator_name ||
                                        "Cliente registrado"}
                                    {editing.creator_email && (
                                        <span className="block text-[11px] text-slate-500">
                                            {editing.creator_email}
                                        </span>
                                    )}
                                </div>
                                <div>
                                    <strong className="text-slate-800">
                                        Registrado:
                                    </strong>{" "}
                                    {display(editing.created_at, "created_at")}
                                </div>
                            </div>

                            <div className="pt-1">
                                <strong className="text-slate-800">
                                    Asunto:
                                </strong>{" "}
                                <span className="text-slate-900 font-semibold">
                                    {editing.subject}
                                </span>
                            </div>
                        </div>

                        <label className="glass-field">
                            Estado *
                            <select
                                className={inputCls}
                                value={
                                    form.data.status === "closed"
                                        ? "resolved"
                                        : form.data.status
                                }
                                onChange={(e: any) =>
                                    form.setData("status", e.target.value)
                                }
                                required
                            >
                                <option value="open">Pendiente</option>
                                <option value="in_progress">En atención</option>
                                <option value="waiting_user">
                                    Esperando cliente
                                </option>
                                <option value="resolved">Resuelto</option>
                            </select>
                        </label>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label className="glass-field">
                                Prioridad
                                <select
                                    className={inputCls}
                                    value={form.data.priority}
                                    onChange={(e: any) =>
                                        form.setData("priority", e.target.value)
                                    }
                                >
                                    <option value="low">Baja</option>
                                    <option value="normal">Normal</option>
                                    <option value="high">Alta</option>
                                    <option value="urgent">Urgente</option>
                                </select>
                            </label>

                            <label className="glass-field">
                                Asignado a
                                <select
                                    className={inputCls}
                                    value={form.data.assigned_to || ""}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "assigned_to",
                                            e.target.value
                                                ? Number(e.target.value)
                                                : "",
                                        )
                                    }
                                >
                                    <option value="">
                                        Sin asignar (Todo el equipo)
                                    </option>
                                    {(data.users || []).map((u: any) => (
                                        <option key={u.id} value={u.id}>
                                            {u.name}{" "}
                                            {u.email ? `(${u.email})` : ""}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </div>

                        <div className="glass-field">
                            <p className="text-xs font-semibold text-slate-700 flex items-center gap-1.5 mb-1.5">
                                <Paperclip
                                    size={14}
                                    className="text-[#004797]"
                                />
                                Archivos, imágenes y documentos adjuntos del
                                cliente
                            </p>
                            {(() => {
                                const attachments: AdminRow[] = [];
                                if (editing.attachment_url) {
                                    attachments.push({
                                        url: editing.attachment_url,
                                        title: "Archivo adjunto inicial",
                                        author:
                                            editing.creator_name || "Cliente",
                                    });
                                }
                                (editing.messages || []).forEach(
                                    (m: any, idx: number) => {
                                        if (
                                            m.attachment_url &&
                                            !attachments.some(
                                                (item: any) =>
                                                    item.url ===
                                                    m.attachment_url,
                                            )
                                        ) {
                                            attachments.push({
                                                url: m.attachment_url,
                                                title: `Adjunto en respuesta #${idx + 1}`,
                                                author:
                                                    m.author_name || "Cliente",
                                            });
                                        }
                                    },
                                );

                                if (attachments.length === 0) {
                                    return (
                                        <div className="p-3 bg-slate-50 rounded-xl border border-dashed border-slate-200 text-xs text-slate-500 text-center">
                                            El cliente no adjuntó archivos ni
                                            documentos en este ticket.
                                        </div>
                                    );
                                }

                                return (
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3 bg-slate-50 rounded-xl border border-slate-200">
                                        {attachments.map(
                                            (att: any, i: number) => {
                                                const isImage =
                                                    /\.(jpg|jpeg|png|webp|gif)($|\?)/i.test(
                                                        att.url,
                                                    );
                                                return (
                                                    <div
                                                        key={i}
                                                        className="flex items-center gap-3 p-2 bg-white rounded-lg border border-slate-200 shadow-xs"
                                                    >
                                                        {isImage ? (
                                                            <a
                                                                href={att.url}
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                className="block w-14 h-14 rounded overflow-hidden flex-shrink-0 border border-slate-200 relative group"
                                                                title="Clic para ver imagen en tamaño real"
                                                            >
                                                                <img
                                                                    src={
                                                                        att.url
                                                                    }
                                                                    alt={
                                                                        att.title
                                                                    }
                                                                    className="w-full h-full object-cover group-hover:scale-110 transition-transform"
                                                                />
                                                            </a>
                                                        ) : (
                                                            <div className="w-14 h-14 rounded bg-red-50 text-red-600 flex items-center justify-center font-bold text-xs flex-shrink-0 border border-red-200">
                                                                PDF
                                                            </div>
                                                        )}
                                                        <div className="min-w-0 flex-1">
                                                            <span
                                                                className="block text-xs font-semibold text-slate-800 truncate"
                                                                title={
                                                                    att.title
                                                                }
                                                            >
                                                                {att.title}
                                                            </span>
                                                            <small className="block text-[10px] text-slate-500">
                                                                Por:{" "}
                                                                {att.author}
                                                            </small>
                                                            <a
                                                                href={att.url}
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                className="inline-flex items-center gap-1 mt-1 text-[11px] font-semibold text-[#004797] hover:underline"
                                                            >
                                                                {isImage
                                                                    ? "Ver imagen completa"
                                                                    : "Abrir documento PDF"}{" "}
                                                                &rarr;
                                                            </a>
                                                        </div>
                                                    </div>
                                                );
                                            },
                                        )}
                                    </div>
                                );
                            })()}
                        </div>

                        {editing.messages && editing.messages.length > 0 && (
                            <div className="glass-field">
                                <label className="text-xs font-semibold text-slate-700 flex items-center gap-1.5 mb-1.5">
                                    <MessageSquare
                                        size={14}
                                        className="text-[#004797]"
                                    />
                                    Historial de mensajes (
                                    {editing.messages.length})
                                </label>
                                <div className="max-h-48 overflow-y-auto space-y-2 p-3 bg-slate-50 rounded-xl border border-slate-200 text-xs">
                                    {editing.messages.map((m: any) => {
                                        const isInternal = Boolean(
                                            m.is_internal,
                                        );
                                        const isStaff =
                                            !isInternal &&
                                            (m.author_name ===
                                                auth?.user?.name ||
                                                m.author_id === auth?.user?.id);
                                        return (
                                            <div
                                                key={m.id}
                                                className={`p-2.5 rounded-lg border ${
                                                    isInternal
                                                        ? "bg-amber-50 border-amber-200 text-amber-950"
                                                        : isStaff
                                                          ? "bg-blue-50 border-blue-200 text-blue-950"
                                                          : "bg-white border-slate-200 text-slate-800"
                                                }`}
                                            >
                                                <div className="flex items-center justify-between gap-2 mb-1">
                                                    <strong className="text-xs">
                                                        {m.author_name}
                                                        {isInternal && (
                                                            <span className="ml-1.5 text-[10px] px-1.5 py-0.2 rounded bg-amber-200 text-amber-800 font-normal">
                                                                Nota interna
                                                            </span>
                                                        )}
                                                    </strong>
                                                    <small className="text-[10px] text-slate-500">
                                                        {display(
                                                            m.created_at,
                                                            "created_at",
                                                        )}
                                                    </small>
                                                </div>
                                                <p className="whitespace-pre-wrap leading-relaxed m-0 text-xs">
                                                    {m.message}
                                                </p>
                                                {m.attachment_url && (
                                                    <a
                                                        href={m.attachment_url}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="inline-flex items-center gap-1 mt-1.5 text-[11px] font-semibold text-[#004797] hover:underline"
                                                    >
                                                        <Paperclip size={11} />{" "}
                                                        Ver adjunto del mensaje
                                                    </a>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>
                        )}

                        <label className="glass-field">
                            Responder al cliente o agregar nota de seguimiento
                            (opcional)
                            <textarea
                                rows={3}
                                className={inputCls}
                                placeholder="Escribe la respuesta para el cliente o notas de la resolución del caso..."
                                value={form.data.message}
                                onChange={(e: any) =>
                                    form.setData("message", e.target.value)
                                }
                            />
                            <label className="flex items-center gap-2 mt-2 text-xs text-slate-700 cursor-pointer select-none">
                                <input
                                    type="checkbox"
                                    checked={Boolean(form.data.is_internal)}
                                    onChange={(e: any) =>
                                        form.setData(
                                            "is_internal",
                                            e.target.checked,
                                        )
                                    }
                                    className="rounded text-[#004797] focus:ring-[#004797]"
                                />
                                <span>
                                    Nota interna (solo visible para el equipo,
                                    no se notifica al cliente)
                                </span>
                            </label>
                        </label>
                    </>
                )}

                {section === "soporte" && !editing && (
                    <>
                        <label className="glass-field">
                            Asunto del ticket *
                            <input
                                required
                                className={inputCls}
                                value={form.data.subject}
                                onChange={(e: any) =>
                                    form.setData("subject", e.target.value)
                                }
                                placeholder="Ej. Consulta sobre pedido o incidencia..."
                            />
                        </label>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label className="glass-field">
                                Categoría *
                                <select
                                    className={inputCls}
                                    value={form.data.category}
                                    onChange={(e: any) =>
                                        form.setData("category", e.target.value)
                                    }
                                >
                                    <option value="orders">
                                        Pedidos y ventas
                                    </option>
                                    <option value="technical">
                                        Problema técnico
                                    </option>
                                    <option value="reservations">
                                        Reservas
                                    </option>
                                    <option value="loyalty">
                                        Puntos y Club DeSego
                                    </option>
                                    <option value="inventory">
                                        Insumos e inventario
                                    </option>
                                    <option value="billing">
                                        Pagos y comprobantes
                                    </option>
                                    <option value="access">
                                        Accesos y usuarios
                                    </option>
                                    <option value="other">Otro</option>
                                </select>
                            </label>
                            <label className="glass-field">
                                Prioridad *
                                <select
                                    className={inputCls}
                                    value={form.data.priority}
                                    onChange={(e: any) =>
                                        form.setData("priority", e.target.value)
                                    }
                                >
                                    <option value="low">Baja</option>
                                    <option value="normal">Normal</option>
                                    <option value="high">Alta</option>
                                    <option value="urgent">Urgente</option>
                                </select>
                            </label>
                        </div>
                        <label className="glass-field">
                            Detalle / Descripción del caso *
                            <textarea
                                rows={4}
                                required
                                className={inputCls}
                                value={form.data.message}
                                onChange={(e: any) =>
                                    form.setData("message", e.target.value)
                                }
                                placeholder="Describe el caso o solicitud detalladamente..."
                            />
                        </label>
                    </>
                )}

                <div className="glass-editor-actions">
                    <button type="button" onClick={close} className="glass-btn">
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        disabled={
                            form.processing ||
                            (section === "cocina" && !kitchenStatus)
                        }
                        className="glass-btn glass-btn-primary"
                    >
                        {form.processing
                            ? "Guardando..."
                            : section === "cocina"
                              ? (kitchenStatus?.label ?? "Guardar")
                              : editing && section === "soporte"
                                ? "Actualizar estado y ticket"
                                : "Guardar en base de datos"}
                    </button>
                </div>
            </form>
        </dialog>
    );
}
