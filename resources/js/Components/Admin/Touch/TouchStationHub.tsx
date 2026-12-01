import React from "react";
import {
    CalendarDays,
    ChefHat,
    CircleDollarSign,
    Sparkles,
    Truck,
    UtensilsCrossed,
} from "lucide-react";
import type { TouchStation, TouchStationMeta } from "../../../lib/touchMode";

interface TouchStationHubProps {
    stations: TouchStationMeta[];
    onSelect: (station: TouchStationMeta) => void;
}

const STATION_ICONS: Record<TouchStation, React.ReactNode> = {
    mozo: <UtensilsCrossed size={26} />,
    cocina: <ChefHat size={26} />,
    limpieza: <Sparkles size={26} />,
    caja: <CircleDollarSign size={26} />,
    delivery: <Truck size={26} />,
    recepcion: <CalendarDays size={26} />,
};

export default function TouchStationHub({
    stations,
    onSelect,
}: TouchStationHubProps) {
    return (
        <section aria-label="Estaciones táctiles disponibles">
            <div className="dg-touch-hub-grid">
                {stations.map((st) => (
                    <button
                        key={st.station}
                        type="button"
                        className="dg-touch-hub-tile"
                        onClick={() => onSelect(st)}
                    >
                        <div className="dg-touch-hub-icon">
                            {STATION_ICONS[st.station]}
                        </div>
                        <strong>{st.label}</strong>
                        <span>{st.subtitle}</span>
                    </button>
                ))}
            </div>
        </section>
    );
}
