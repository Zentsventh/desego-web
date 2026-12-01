import React, { useState } from "react";
import { router } from "@inertiajs/react";
import {
    CircleDollarSign,
    Clock3,
    MapPin,
    Navigation,
    Pause,
    Pencil,
    Play,
    Plus,
    ShoppingBag,
    Trash2,
    X,
} from "lucide-react";
import { money } from "../../lib/money";

interface DeliveryZone {
    id: number;
    name: string;
    district: string;
    zone_sector?: string | null;
    center_latitude: number | string;
    center_longitude: number | string;
    radius_km: number | string;
    delivery_fee: number | string;
    fee_confirmed: boolean | number | string;
    min_order_amount: number | string;
    estimated_minutes_min: number | string;
    estimated_minutes_max: number | string;
    is_active: boolean | number | string;
}

interface DeliveryZoneForm {
    id: number | null;
    name: string;
    district: string;
    zone_sector: string;
    center_latitude: number | string;
    center_longitude: number | string;
    radius_km: number | string;
    delivery_fee: string;
    fee_confirmed: boolean;
    min_order_amount: string;
    estimated_minutes_min: number | string;
    estimated_minutes_max: number | string;
    is_active: boolean;
}

const EMPTY_ZONE: DeliveryZoneForm = {
    id: null,
    name: "",
    district: "Ate",
    zone_sector: "Huaycán",
    center_latitude: -12.01685,
    center_longitude: -76.82112,
    radius_km: 1.5,
    delivery_fee: "0.00",
    fee_confirmed: false,
    min_order_amount: "0.00",
    estimated_minutes_min: 25,
    estimated_minutes_max: 45,
    is_active: true,
};

export default function AdminDeliveryZones({
    zones = [],
    canManage = false,
}: {
    zones?: DeliveryZone[];
    canManage?: boolean;
}) {
    const [openForm, setOpenForm] = useState(false);
    const [form, setForm] = useState<DeliveryZoneForm>(EMPTY_ZONE);
    const [saving, setSaving] = useState(false);

    const startCreate = () => {
        setForm({ ...EMPTY_ZONE });
        setOpenForm(true);
    };

    const startEdit = (zone: DeliveryZone) => {
        setForm({
            id: zone.id,
            name: zone.name || "",
            district: zone.district || "Ate",
            zone_sector: zone.zone_sector || "",
            center_latitude: zone.center_latitude ?? -12.01685,
            center_longitude: zone.center_longitude ?? -76.82112,
            radius_km: zone.radius_km ?? 1.5,
            delivery_fee: Number(zone.delivery_fee || 0).toFixed(2),
            fee_confirmed: Boolean(zone.fee_confirmed),
            min_order_amount: Number(zone.min_order_amount || 0).toFixed(2),
            estimated_minutes_min: zone.estimated_minutes_min ?? 25,
            estimated_minutes_max: zone.estimated_minutes_max ?? 45,
            is_active: Boolean(zone.is_active),
        });
        setOpenForm(true);
    };

    const submitZone = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setSaving(true);
        router.post(
            "/admin/acciones/operations",
            {
                action: form.id ? "zone.update" : "zone.create",
                ...form,
            },
            {
                preserveScroll: true,
                onSuccess: () => setOpenForm(false),
                onFinish: () => setSaving(false),
            },
        );
    };

    const toggleZone = (zone: DeliveryZone) => {
        router.post(
            "/admin/acciones/operations",
            { action: "zone.toggle", id: zone.id, is_active: !zone.is_active },
            { preserveScroll: true },
        );
    };

    const deleteZone = (zone: DeliveryZone) => {
        if (!window.confirm(`¿Eliminar la zona "${zone.name}"?`)) {
            return;
        }
        router.post(
            "/admin/acciones/operations",
            { action: "zone.delete", id: zone.id },
            { preserveScroll: true },
        );
    };

    return (
        <section
            className="glass-panel glass-panel-pad admin-zones-panel"
            aria-label="Zonas de cobertura de delivery"
        >
            <div className="glass-panel-head">
                <div>
                    <h3 className="glass-section-title">
                        <MapPin size={18} />
                        <span>Zonas de cobertura ({zones.length})</span>
                    </h3>
                    <p className="glass-panel-sub">
                        Define radios en km y coordenadas alrededor de Huaycán /
                        Ate. Activa &ldquo;Tarifa oficial confirmada&rdquo; solo
                        cuando definas el costo comercial de reparto.
                    </p>
                </div>
                {canManage && (
                    <button
                        type="button"
                        onClick={startCreate}
                        className="glass-btn glass-btn-primary glass-btn-sm"
                    >
                        <Plus size={14} /> Nueva zona
                    </button>
                )}
            </div>

            {zones.length === 0 ? (
                <p className="admin-zones-empty">
                    Aún no hay zonas de cobertura registradas.
                </p>
            ) : (
                <div className="admin-zone-grid">
                    {zones.map((z) => (
                        <article
                            key={z.id}
                            className={`admin-zone-card ${z.is_active ? "" : "is-paused"}`}
                        >
                            <header className="admin-zone-head">
                                <div className="admin-zone-title">
                                    <strong>{z.name}</strong>
                                    <span>
                                        {z.zone_sector
                                            ? `${z.zone_sector} · `
                                            : ""}
                                        {z.district}
                                    </span>
                                </div>
                                <span
                                    className={`admin-zone-state ${z.is_active ? "is-active" : ""}`}
                                >
                                    {z.is_active ? "Activa" : "Pausada"}
                                </span>
                            </header>
                            <dl className="admin-zone-facts">
                                <div>
                                    <dt>
                                        <CircleDollarSign size={14} />
                                        Tarifa
                                    </dt>
                                    <dd>
                                        {z.fee_confirmed !== false
                                            ? money(z.delivery_fee)
                                            : "Por coordinar"}
                                    </dd>
                                </div>
                                <div>
                                    <dt>
                                        <Navigation size={14} />
                                        Radio
                                    </dt>
                                    <dd>
                                        {z.radius_km
                                            ? `${z.radius_km} km`
                                            : "—"}
                                    </dd>
                                </div>
                                <div>
                                    <dt>
                                        <Clock3 size={14} />
                                        Tiempo
                                    </dt>
                                    <dd>
                                        {z.estimated_minutes_min &&
                                        z.estimated_minutes_max
                                            ? `${z.estimated_minutes_min}–${z.estimated_minutes_max} min`
                                            : "25–45 min"}
                                    </dd>
                                </div>
                                {Number(z.min_order_amount) > 0 && (
                                    <div>
                                        <dt>
                                            <ShoppingBag size={14} />
                                            Pedido mín.
                                        </dt>
                                        <dd>{money(z.min_order_amount)}</dd>
                                    </div>
                                )}
                            </dl>
                            {canManage && (
                                <footer className="admin-zone-actions">
                                    <button
                                        type="button"
                                        onClick={() => startEdit(z)}
                                        className="glass-btn glass-btn-sm"
                                    >
                                        <Pencil size={13} /> Editar
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => toggleZone(z)}
                                        className="glass-btn glass-btn-sm"
                                    >
                                        {z.is_active ? (
                                            <Pause size={13} />
                                        ) : (
                                            <Play size={13} />
                                        )}
                                        {z.is_active ? "Pausar" : "Activar"}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => deleteZone(z)}
                                        className="glass-icon-btn admin-zone-delete"
                                        aria-label={`Eliminar ${z.name}`}
                                        title="Eliminar zona"
                                    >
                                        <Trash2 size={14} />
                                    </button>
                                </footer>
                            )}
                        </article>
                    ))}
                </div>
            )}

            {openForm && (
                <dialog open className="glass-modal-backdrop" aria-modal="true">
                    <button
                        type="button"
                        className="glass-modal-dismiss"
                        aria-label="Cerrar ventana"
                        onClick={() => setOpenForm(false)}
                    />
                    <form
                        onSubmit={submitZone}
                        className="glass-editor glass-modal-dialog max-w-2xl w-full space-y-4"
                    >
                        <header className="glass-editor-head">
                            <div>
                                <span className="glass-eyebrow">
                                    COBERTURA Y REPARTO
                                </span>
                                <h2>
                                    {form.id
                                        ? "Editar zona de cobertura"
                                        : "Registrar nueva zona de cobertura"}
                                </h2>
                            </div>
                            <button
                                type="button"
                                onClick={() => setOpenForm(false)}
                                className="glass-icon-btn"
                                aria-label="Cerrar"
                            >
                                <X size={18} />
                            </button>
                        </header>
                        <div className="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
                            <label className="glass-field">
                                Nombre de zona
                                <input
                                    required
                                    className="glass-input"
                                    value={form.name}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            name: e.target.value,
                                        })
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Distrito
                                <input
                                    required
                                    className="glass-input"
                                    value={form.district}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            district: e.target.value,
                                        })
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Sector / Referencia
                                <input
                                    className="glass-input"
                                    value={form.zone_sector}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            zone_sector: e.target.value,
                                        })
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Latitud centro
                                <input
                                    type="number"
                                    step="0.0000001"
                                    required
                                    className="glass-input"
                                    value={form.center_latitude}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            center_latitude: e.target.value,
                                        })
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Longitud centro
                                <input
                                    type="number"
                                    step="0.0000001"
                                    required
                                    className="glass-input"
                                    value={form.center_longitude}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            center_longitude: e.target.value,
                                        })
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Radio cobertura (km)
                                <input
                                    type="number"
                                    step="0.1"
                                    min="0.2"
                                    max="50"
                                    required
                                    className="glass-input"
                                    value={form.radius_km}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            radius_km: e.target.value,
                                        })
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Tarifa de envío (S/)
                                <input
                                    type="number"
                                    step="0.50"
                                    min="0"
                                    required
                                    className="glass-input"
                                    value={form.delivery_fee}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            delivery_fee: e.target.value,
                                        })
                                    }
                                />
                            </label>
                            <label className="glass-field">
                                Pedido mínimo (S/)
                                <input
                                    type="number"
                                    step="1"
                                    min="0"
                                    required
                                    className="glass-input"
                                    value={form.min_order_amount}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            min_order_amount: e.target.value,
                                        })
                                    }
                                />
                            </label>
                            <div className="grid grid-cols-2 gap-2">
                                <label className="glass-field">
                                    Min. (min)
                                    <input
                                        type="number"
                                        min="5"
                                        max="180"
                                        required
                                        className="glass-input"
                                        value={form.estimated_minutes_min}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                estimated_minutes_min:
                                                    e.target.value,
                                            })
                                        }
                                    />
                                </label>
                                <label className="glass-field">
                                    Máx. (min)
                                    <input
                                        type="number"
                                        min="5"
                                        max="240"
                                        required
                                        className="glass-input"
                                        value={form.estimated_minutes_max}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                estimated_minutes_max:
                                                    e.target.value,
                                            })
                                        }
                                    />
                                </label>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-4 text-xs">
                            <label className="inline-flex items-center gap-2 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={form.fee_confirmed}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            fee_confirmed: e.target.checked,
                                        })
                                    }
                                />
                                <span>
                                    Tarifa oficial confirmada por administración
                                </span>
                            </label>
                            <label className="inline-flex items-center gap-2 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={form.is_active}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            is_active: e.target.checked,
                                        })
                                    }
                                />
                                <span>Zona activa para pedidos web</span>
                            </label>
                        </div>

                        <div className="glass-editor-actions">
                            <button
                                type="button"
                                onClick={() => setOpenForm(false)}
                                className="glass-btn"
                            >
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                disabled={saving}
                                className="glass-btn glass-btn-primary"
                            >
                                {saving ? "Guardando..." : "Guardar zona"}
                            </button>
                        </div>
                    </form>
                </dialog>
            )}
        </section>
    );
}
