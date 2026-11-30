import type { ComponentType } from "react";

export type AdminSubTab<T extends string = string> = {
    key: T;
    label: string;
    count?: number | null;
    icon?: ComponentType<{ size?: number; strokeWidth?: number }>;
};

/**
 * Barra de pestañas secundaria del panel: iconografía vectorial de contorno
 * (hereda `currentColor`), sin emojis ni rellenos de color.
 */
export default function AdminSubTabs<T extends string = string>({
    tabs,
    active,
    onChange,
    label = "Vistas del módulo",
}: {
    tabs: AdminSubTab<T>[];
    active: T;
    onChange: (key: T) => void;
    label?: string;
}) {
    return (
        <div className="admin-subtabs" role="tablist" aria-label={label}>
            {tabs.map((tab) => {
                const Icon = tab.icon;
                const selected = tab.key === active;

                return (
                    <button
                        key={tab.key}
                        type="button"
                        role="tab"
                        aria-selected={selected}
                        className={`admin-subtab ${selected ? "is-active" : ""}`}
                        onClick={() => onChange(tab.key)}
                    >
                        {Icon && <Icon size={15} strokeWidth={1.7} />}
                        <span>{tab.label}</span>
                        {typeof tab.count === "number" && (
                            <small className="admin-subtab-count">
                                {tab.count}
                            </small>
                        )}
                    </button>
                );
            })}
        </div>
    );
}
