import React, { useEffect, useMemo, useRef, useState } from "react";
import {
    MapPin,
    Navigation,
    Crosshair,
    Check,
    AlertTriangle,
    Search,
    ChevronDown,
    ChevronUp,
} from "lucide-react";
import { money } from "./ShopParts";
import officialDeliveryZones from "../../data/deliveryZones.json";

type LeafletApi = any;
type PolygonPoint =
    | { lat?: number | string; lng?: number | string }
    | [number | string, number | string];

interface DeliveryZone {
    id?: number | string;
    name?: string;
    type?: string;
    zone_type?: string;
    color?: string;
    delivery_fee?: number | string;
    minimum_order?: number | string;
    min_order_amount?: number | string;
    radius_km?: number | string;
    center_latitude?: number | string;
    center_longitude?: number | string;
    polygon_coordinates?: PolygonPoint[] | null;
    shape?: {
        center?: { lat: number | string; lng: number | string };
        radius?: number | string;
        path?: PolygonPoint[];
    } | null;
    distance_km?: number;
}

interface CoverageInfo {
    covered: boolean;
    zone: DeliveryZone | null;
    message: string;
}

interface InteractiveMapProps {
    mode?: "restaurant" | "delivery";
    restaurantLat?: number;
    restaurantLng?: number;
    restaurantName?: string;
    restaurantAddress?: string;
    latitude?: number | null;
    longitude?: number | null;
    deliveryZones?: DeliveryZone[];
    onLocationChange?: (latitude: number, longitude: number) => void;
    onZoneDetected?: (zone: DeliveryZone | null) => void;
    height?: number;
    showLegend?: boolean;
}

declare global {
    interface Window {
        L?: LeafletApi;
    }
}

let leafletPromise: Promise<LeafletApi> | null = null;

function loadLeaflet(): Promise<LeafletApi> {
    if (typeof window === "undefined") {
        return Promise.reject(new Error("SSR"));
    }
    if (window.L) {
        return Promise.resolve(window.L);
    }
    if (leafletPromise) {
        return leafletPromise;
    }

    leafletPromise = new Promise((resolve, reject) => {
        if (!document.querySelector("link[data-leaflet-css]")) {
            const link = document.createElement("link");
            link.rel = "stylesheet";
            link.href = "https://unpkg.com/leaflet@1.9.4/dist/leaflet.css";
            link.setAttribute("data-leaflet-css", "1");
            document.head.appendChild(link);
        }

        const script = document.createElement("script");
        script.src = "https://unpkg.com/leaflet@1.9.4/dist/leaflet.js";
        script.async = true;
        script.onload = () => {
            if (window.L) {
                resolve(window.L);
            } else {
                reject(new Error("Leaflet no disponible"));
            }
        };
        script.onerror = () =>
            reject(new Error("No se pudo cargar el mapa interactivo"));
        document.head.appendChild(script);
    });

    return leafletPromise;
}

function haversineKm(
    lat1: number,
    lon1: number,
    lat2: number,
    lon2: number,
): number {
    const R = 6371;
    const toRad = (d: number) => (d * Math.PI) / 180;
    const dLat = toRad(lat2 - lat1);
    const dLon = toRad(lon2 - lon1);
    const a =
        Math.sin(dLat / 2) ** 2 +
        Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLon / 2) ** 2;
    return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(Math.max(0, 1 - a)));
}

function pointInPolygon(
    latitude: number,
    longitude: number,
    polygon: PolygonPoint[] | null | undefined,
): boolean {
    if (!Array.isArray(polygon) || polygon.length < 3) {
        return false;
    }

    let inside = false;
    for (let i = 0, j = polygon.length - 1; i < polygon.length; j = i++) {
        const current = polygon[i];
        const previous = polygon[j];
        if (!current || !previous) {
            continue;
        }

        const currentLat = Number(
            Array.isArray(current) ? current[0] : current.lat,
        );
        const currentLng = Number(
            Array.isArray(current) ? current[1] : current.lng,
        );
        const previousLat = Number(
            Array.isArray(previous) ? previous[0] : previous.lat,
        );
        const previousLng = Number(
            Array.isArray(previous) ? previous[1] : previous.lng,
        );

        if (
            isNaN(currentLat) ||
            isNaN(currentLng) ||
            isNaN(previousLat) ||
            isNaN(previousLng)
        ) {
            continue;
        }

        const crossesLatitude =
            currentLat > latitude !== previousLat > latitude;
        const crossingLongitude =
            ((previousLng - currentLng) * (latitude - currentLat)) /
                (previousLat - currentLat || Number.EPSILON) +
            currentLng;

        if (crossesLatitude && longitude < crossingLongitude) {
            inside = !inside;
        }
    }

    return inside;
}

function matchZoneClientSide(
    lat: number,
    lng: number,
    zones: DeliveryZone[],
): DeliveryZone | null {
    const candidates: {
        zone: DeliveryZone;
        isPolygon: boolean;
        radiusKm: number;
        fee: number;
    }[] = [];

    for (const z of zones) {
        const isCircle =
            z.type === "circle" ||
            z.zone_type === "circle" ||
            (z.radius_km != null &&
                Number(z.radius_km) > 0 &&
                !Array.isArray(z.shape?.path));

        const centerLat = Number(
            z.shape?.center?.lat ?? z.center_latitude ?? -12.009692,
        );
        const centerLng = Number(
            z.shape?.center?.lng ?? z.center_longitude ?? -76.824166,
        );
        const radiusMeters = Number(
            z.shape?.radius ?? Number(z.radius_km || 0) * 1000,
        );
        const path = z.shape?.path ?? z.polygon_coordinates ?? null;

        if (isCircle && radiusMeters > 0) {
            const distKm = haversineKm(lat, lng, centerLat, centerLng);
            const radiusKm = radiusMeters / 1000;
            if (distKm <= radiusKm + 0.005) {
                candidates.push({
                    zone: { ...z, distance_km: Number(distKm.toFixed(2)) },
                    isPolygon: false,
                    radiusKm,
                    fee: Number(z.delivery_fee ?? 0),
                });
            }
        } else if (Array.isArray(path) && path.length >= 3) {
            if (pointInPolygon(lat, lng, path)) {
                candidates.push({
                    zone: z,
                    isPolygon: true,
                    radiusKm: 999,
                    fee: Number(z.delivery_fee ?? 0),
                });
            }
        }
    }

    if (candidates.length === 0) {
        return null;
    }

    candidates.sort((a, b) => {
        const isCoreA = !a.isPolygon && a.radiusKm <= 0.8;
        const isCoreB = !b.isPolygon && b.radiusKm <= 0.8;
        if (isCoreA !== isCoreB) return isCoreA ? -1 : 1;
        if (a.isPolygon !== b.isPolygon) return a.isPolygon ? -1 : 1;
        if (Math.abs(a.radiusKm - b.radiusKm) > 0.001)
            return a.radiusKm - b.radiusKm;
        return a.fee - b.fee;
    });

    return candidates[0].zone;
}

export default function InteractiveMap({
    mode = "restaurant",
    restaurantLat = -12.009536180504373,
    restaurantLng = -76.82422937768825,
    restaurantName = "DeSego Cevichería",
    restaurantAddress = "UCV 19, Lote 13, Zona A, Huaycán, Ate",
    latitude = null,
    longitude = null,
    deliveryZones = [],
    onLocationChange,
    onZoneDetected,
    height = 280,
    showLegend = true,
}: InteractiveMapProps) {
    const containerRef = useRef<HTMLDivElement | null>(null);
    const mapInstanceRef = useRef<LeafletApi | null>(null);
    const markerRef = useRef<LeafletApi | null>(null);
    const [mapReady, setMapReady] = useState(false);
    const [mapFailed, setMapFailed] = useState(false);
    const [coverageInfo, setCoverageInfo] = useState<CoverageInfo | null>(null);
    const [locating, setLocating] = useState(false);
    const [locationError, setLocationError] = useState("");
    const [searchQuery, setSearchQuery] = useState("");
    const [searching, setSearching] = useState(false);
    const [legendOpen, setLegendOpen] = useState(true);
    const coverageRequestRef = useRef<AbortController | null>(null);

    // Merge provided deliveryZones with officialDeliveryZones
    const normalizedZones = useMemo<DeliveryZone[]>(() => {
        const hasOfficialInProps =
            Array.isArray(deliveryZones) &&
            deliveryZones.some(
                (z) => z.color || (z.name && z.name.startsWith("Zone")),
            );
        const officialZones = officialDeliveryZones as DeliveryZone[];
        const baseList: DeliveryZone[] = hasOfficialInProps
            ? deliveryZones
            : officialZones;

        return baseList.map((z) => {
            const official = officialZones.find(
                (oz) => oz.id === z.id || oz.name === z.name,
            );
            const type =
                z.type ||
                z.zone_type ||
                official?.type ||
                (z.radius_km ? "circle" : "polygon");
            const color = z.color || official?.color || "#004797";
            const delivery_fee = Number(
                z.delivery_fee ?? official?.delivery_fee ?? 0,
            );
            const minimum_order = Number(
                z.minimum_order ??
                    z.min_order_amount ??
                    official?.minimum_order ??
                    0,
            );
            const shape: DeliveryZone["shape"] =
                z.shape ||
                official?.shape ||
                (type === "circle"
                    ? {
                          center: {
                              lat: Number(z.center_latitude ?? -12.009692),
                              lng: Number(z.center_longitude ?? -76.824166),
                          },
                          radius: Number(z.radius_km || 1) * 1000,
                      }
                    : {
                          path: z.polygon_coordinates || [],
                      });

            return {
                ...z,
                id: z.id ?? official?.id,
                name: z.name || official?.name,
                type,
                color,
                delivery_fee,
                minimum_order,
                min_order_amount: minimum_order,
                fee_confirmed: true,
                shape,
            };
        });
    }, [deliveryZones]);

    const activeLat =
        mode === "delivery"
            ? Number(latitude ?? restaurantLat)
            : Number(restaurantLat);
    const activeLng =
        mode === "delivery"
            ? Number(longitude ?? restaurantLng)
            : Number(restaurantLng);

    const verifyCoverage = async (lat: number, lng: number): Promise<void> => {
        if (mode !== "delivery") {
            return;
        }

        coverageRequestRef.current?.abort();
        const controller = new AbortController();
        coverageRequestRef.current = controller;

        try {
            const res = await fetch(
                `/api/storefront?view=coverage&lat=${encodeURIComponent(lat)}&lng=${encodeURIComponent(lng)}`,
                {
                    headers: { Accept: "application/json" },
                    signal: controller.signal,
                    cache: "no-store",
                },
            );
            if (res.ok) {
                const json = await res.json();
                if (json?.ok && typeof json.covered === "boolean") {
                    const zone = json.zone || json.matched_zone || null;
                    const covered = Boolean(json.covered && zone);
                    setCoverageInfo({
                        covered,
                        zone: covered ? zone : null,
                        message: json.message || "",
                    });
                    onZoneDetected?.(covered ? zone : null);
                    return;
                }
            }
        } catch (error) {
            if (error instanceof Error && error.name === "AbortError") {
                return;
            }
        }

        // Client-side fallback matching
        const matched = matchZoneClientSide(lat, lng, normalizedZones);
        setCoverageInfo({
            covered: Boolean(matched),
            zone: matched,
            message: matched
                ? `Dentro de cobertura: ${matched.name}`
                : "Ubicación fuera de nuestras 10 zonas oficiales de reparto.",
        });
        onZoneDetected?.(matched);
    };

    useEffect(() => {
        let cancelled = false;
        let resizeTimer: ReturnType<typeof setTimeout> | undefined;

        loadLeaflet()
            .then((L) => {
                if (cancelled || !containerRef.current) {
                    return;
                }
                if (mapInstanceRef.current) {
                    mapInstanceRef.current.remove();
                    mapInstanceRef.current = null;
                }

                const map = L.map(containerRef.current, {
                    center: [activeLat, activeLng],
                    zoom: mode === "restaurant" ? 14 : 14,
                    scrollWheelZoom: false,
                });

                L.tileLayer(
                    "https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png",
                    {
                        maxZoom: 19,
                        attribution: "&copy; OpenStreetMap",
                    },
                ).addTo(map);

                const restaurantPinIcon = L.divIcon({
                    className: "dg-leaflet-pin-restaurant",
                    html: `<div style="width:34px;height:34px;border-radius:50% 50% 50% 0;background:#d92d20;transform:rotate(-45deg);display:flex;align-items:center;justify-content:center;box-shadow:0 6px 16px rgba(217,45,32,0.5);border:2px solid #fff;"><span style="width:12px;height:12px;border-radius:50%;background:#fff;transform:rotate(45deg);"></span></div>`,
                    iconSize: [34, 34],
                    iconAnchor: [17, 34],
                    popupAnchor: [0, -30],
                });

                const customerPinIcon = L.divIcon({
                    className: "dg-leaflet-pin-customer",
                    html: `<div style="width:32px;height:32px;border-radius:50% 50% 50% 0;background:#004797;transform:rotate(-45deg);display:flex;align-items:center;justify-content:center;box-shadow:0 6px 16px rgba(0,71,151,0.45);border:2px solid #fff;"><span style="width:10px;height:10px;border-radius:50%;background:#fff;transform:rotate(45deg);"></span></div>`,
                    iconSize: [32, 32],
                    iconAnchor: [16, 32],
                    popupAnchor: [0, -28],
                });

                // Render all 10 zones with their official colors and geometries
                normalizedZones.forEach((z) => {
                    const color = z.color || "#004797";
                    const minText =
                        Number(z.minimum_order) > 0
                            ? ` · Pedido mín: ${money(z.minimum_order)}`
                            : " · Sin mínimo";
                    const tooltipHtml = `
                        <div style="font-family:system-ui,-apple-system,sans-serif;font-size:12px;color:#0f172a;line-height:1.4;">
                            <strong style="display:inline-flex;align-items:center;gap:5px;">
                                <span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:${color};"></span>
                                ${z.name}
                            </strong>
                            <div style="font-size:11px;color:#334155;margin-top:2px;">
                                Costo de envío: <strong>${money(z.delivery_fee)}</strong>${minText}
                            </div>
                        </div>
                    `;

                    if (z.type === "circle" && z.shape?.center) {
                        const circle = L.circle(
                            [
                                Number(z.shape.center.lat),
                                Number(z.shape.center.lng),
                            ],
                            {
                                radius: Number(z.shape.radius),
                                color: color,
                                weight: 2,
                                fillColor: color,
                                fillOpacity: 0.25,
                            },
                        ).addTo(map);
                        circle.bindTooltip(tooltipHtml, { sticky: true });
                    } else if (
                        Array.isArray(z.shape?.path) &&
                        z.shape.path.length >= 3
                    ) {
                        const pathCoords: [number, number][] = z.shape.path.map(
                            (point) =>
                                Array.isArray(point)
                                    ? [Number(point[0]), Number(point[1])]
                                    : [Number(point.lat), Number(point.lng)],
                        );
                        const polygon = L.polygon(pathCoords, {
                            color: color,
                            weight: 2,
                            fillColor: color,
                            fillOpacity: 0.28,
                        }).addTo(map);
                        polygon.bindTooltip(tooltipHtml, { sticky: true });
                    }
                });

                // Always add restaurant marker as primary reference
                const restMarker = L.marker([restaurantLat, restaurantLng], {
                    icon: restaurantPinIcon,
                }).addTo(map);
                restMarker.bindPopup(
                    `<div style="font-family:system-ui,sans-serif;min-width:180px;"><strong style="color:#d92d20;font-size:13px;">${restaurantName}</strong><p style="margin:4px 0 0;font-size:12px;color:#334155;">${restaurantAddress}</p></div>`,
                );

                if (mode === "restaurant") {
                    markerRef.current = restMarker;
                } else {
                    const custMarker = L.marker([activeLat, activeLng], {
                        icon: customerPinIcon,
                        draggable: true,
                    }).addTo(map);

                    custMarker.on("dragend", () => {
                        const pos = custMarker.getLatLng();
                        const lat = Number(pos.lat.toFixed(6));
                        const lng = Number(pos.lng.toFixed(6));
                        onLocationChange?.(lat, lng);
                        verifyCoverage(lat, lng);
                    });

                    map.on(
                        "click",
                        (ev: { latlng: { lat: number; lng: number } }) => {
                            const lat = Number(ev.latlng.lat.toFixed(6));
                            const lng = Number(ev.latlng.lng.toFixed(6));
                            custMarker.setLatLng([lat, lng]);
                            onLocationChange?.(lat, lng);
                            verifyCoverage(lat, lng);
                        },
                    );

                    markerRef.current = custMarker;
                    if (latitude != null && longitude != null) {
                        verifyCoverage(Number(latitude), Number(longitude));
                    }
                }

                mapInstanceRef.current = map;
                setMapReady(true);
                resizeTimer = setTimeout(() => {
                    if (!cancelled) {
                        map.invalidateSize();
                    }
                }, 180);
            })
            .catch(() => {
                if (!cancelled) {
                    setMapFailed(true);
                }
            });

        return () => {
            cancelled = true;
            clearTimeout(resizeTimer);
            if (mapInstanceRef.current) {
                mapInstanceRef.current.remove();
                mapInstanceRef.current = null;
            }
            coverageRequestRef.current?.abort();
        };
    }, [mode, restaurantLat, restaurantLng, normalizedZones.length]);

    useEffect(() => {
        if (
            mode === "delivery" &&
            mapReady &&
            markerRef.current &&
            mapInstanceRef.current &&
            latitude != null &&
            longitude != null
        ) {
            const lat = Number(latitude);
            const lng = Number(longitude);
            markerRef.current.setLatLng([lat, lng]);
            mapInstanceRef.current.panTo([lat, lng]);
            verifyCoverage(lat, lng);
        }
    }, [latitude, longitude, mapReady, mode]);

    const handleUseMyLocation = () => {
        if (!navigator.geolocation) {
            setLocationError(
                "Este dispositivo o navegador no permite acceder al GPS.",
            );
            return;
        }
        setLocationError("");
        setLocating(true);
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                setLocating(false);
                const lat = Number(pos.coords.latitude.toFixed(6));
                const lng = Number(pos.coords.longitude.toFixed(6));
                if (markerRef.current && mapInstanceRef.current) {
                    markerRef.current.setLatLng([lat, lng]);
                    mapInstanceRef.current.setView([lat, lng], 16);
                }
                onLocationChange?.(lat, lng);
                verifyCoverage(lat, lng);
            },
            (error) => {
                setLocating(false);
                setLocationError(
                    error.code === error.PERMISSION_DENIED
                        ? "Permite el acceso a tu ubicación en el navegador para usar el GPS."
                        : error.code === error.POSITION_UNAVAILABLE
                          ? "No se pudo determinar tu ubicación. Comprueba que el GPS esté activado."
                          : "La búsqueda de ubicación tardó demasiado. Inténtalo nuevamente.",
                );
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 30000 },
        );
    };

    const handleSearchAddress = async (e: React.FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const q = searchQuery.trim();
        if (!q) return;

        setSearching(true);
        setLocationError("");
        try {
            const url = `https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(
                q + ", Huaycán, Lima, Perú",
            )}&limit=1`;
            const res = await fetch(url, {
                headers: { "Accept-Language": "es" },
            });
            const data = await res.json();
            if (Array.isArray(data) && data.length > 0) {
                const lat = Number(Number(data[0].lat).toFixed(6));
                const lng = Number(Number(data[0].lon).toFixed(6));
                if (markerRef.current && mapInstanceRef.current) {
                    markerRef.current.setLatLng([lat, lng]);
                    mapInstanceRef.current.setView([lat, lng], 16);
                }
                onLocationChange?.(lat, lng);
                verifyCoverage(lat, lng);
            } else {
                setLocationError(
                    "No se encontró la dirección exacta. Puedes hacer clic en el mapa para ubicar tu puerta.",
                );
            }
        } catch {
            setLocationError(
                "No se pudo buscar la dirección. Haz clic en el mapa para colocar el pin.",
            );
        } finally {
            setSearching(false);
        }
    };

    const googleMapsUrl =
        "https://www.google.com/maps/place/DeSego+Cevicher%C3%ADa/@-12.0096506,-76.8241563,19z/data=!4m6!3m5!1s0x9105c7f0a2da78c3:0xfdfca0a32b2a63e8!8m2!3d-12.0096965!4d-76.8241697!16s%2Fg%2F11lsg8mlbn";
    const wazeUrl = `https://waze.com/ul?ll=${restaurantLat},${restaurantLng}&navigate=yes`;

    return (
        <div
            style={{
                borderRadius: "14px",
                overflow: "hidden",
                border: "1px solid #dce3ee",
                background: "#f8fafc",
            }}
        >
            {mode === "delivery" && (
                <div
                    style={{
                        display: "flex",
                        flexDirection: "column",
                        gap: "6px",
                        padding: "8px 12px",
                        background: "#eff4fb",
                        borderBottom: "1px solid #dce3ee",
                        fontSize: "12px",
                    }}
                >
                    <div
                        style={{
                            display: "flex",
                            flexWrap: "wrap",
                            alignItems: "center",
                            justifyContent: "space-between",
                            gap: "8px",
                        }}
                    >
                        <span
                            style={{
                                color: "#1e293b",
                                fontWeight: 600,
                                display: "inline-flex",
                                alignItems: "center",
                                gap: "5px",
                            }}
                        >
                            <MapPin size={14} color="#004797" />
                            Haz clic en el mapa o arrastra el pin a tu puerta
                        </span>
                        <button
                            type="button"
                            onClick={handleUseMyLocation}
                            disabled={locating}
                            style={{
                                display: "inline-flex",
                                alignItems: "center",
                                gap: "5px",
                                padding: "5px 10px",
                                borderRadius: "8px",
                                border: "none",
                                background: "#004797",
                                color: "#fff",
                                fontSize: "11px",
                                fontWeight: 600,
                                cursor: "pointer",
                            }}
                        >
                            <Crosshair size={13} />
                            {locating ? "Ubicando..." : "Usar mi GPS"}
                        </button>
                    </div>

                    <form
                        onSubmit={handleSearchAddress}
                        style={{
                            display: "flex",
                            gap: "6px",
                            marginTop: "2px",
                        }}
                    >
                        <div style={{ position: "relative", flex: 1 }}>
                            <input
                                type="text"
                                placeholder="Escribe tu calle o avenida en Huaycán..."
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                style={{
                                    width: "100%",
                                    padding: "5px 10px 5px 28px",
                                    borderRadius: "6px",
                                    border: "1px solid #cbd5e1",
                                    fontSize: "11px",
                                    background: "#fff",
                                }}
                            />
                            <Search
                                size={13}
                                style={{
                                    position: "absolute",
                                    left: 8,
                                    top: "50%",
                                    transform: "translateY(-50%)",
                                    color: "#94a3b8",
                                }}
                            />
                        </div>
                        <button
                            type="submit"
                            disabled={searching}
                            style={{
                                padding: "5px 10px",
                                borderRadius: "6px",
                                border: "1px solid #cbd5e1",
                                background: "#fff",
                                color: "#1e293b",
                                fontSize: "11px",
                                fontWeight: 600,
                                cursor: "pointer",
                            }}
                        >
                            {searching ? "Buscando..." : "Buscar"}
                        </button>
                    </form>
                </div>
            )}

            {mode === "delivery" && locationError && (
                <p
                    role="alert"
                    style={{
                        margin: 0,
                        padding: "8px 12px",
                        color: "#b42318",
                        background: "#fff1f0",
                        fontSize: "12px",
                    }}
                >
                    {locationError}
                </p>
            )}

            {mapFailed ? (
                <div
                    style={{
                        padding: "18px",
                        fontSize: "12px",
                        color: "#475569",
                    }}
                >
                    <strong>{restaurantName}</strong> · {restaurantAddress}
                    {mode === "delivery" && (
                        <div
                            style={{
                                display: "grid",
                                gridTemplateColumns: "1fr 1fr",
                                gap: "8px",
                                marginTop: "10px",
                            }}
                        >
                            <label style={{ fontSize: "11px" }}>
                                Latitud
                                <input
                                    type="number"
                                    step="0.000001"
                                    value={latitude ?? ""}
                                    onChange={(e) => {
                                        const v = Number(e.target.value);
                                        onLocationChange?.(
                                            v,
                                            Number(longitude || restaurantLng),
                                        );
                                    }}
                                />
                            </label>
                            <label style={{ fontSize: "11px" }}>
                                Longitud
                                <input
                                    type="number"
                                    step="0.000001"
                                    value={longitude ?? ""}
                                    onChange={(e) => {
                                        const v = Number(e.target.value);
                                        onLocationChange?.(
                                            Number(latitude || restaurantLat),
                                            v,
                                        );
                                    }}
                                />
                            </label>
                        </div>
                    )}
                </div>
            ) : (
                <div
                    ref={containerRef}
                    style={{ width: "100%", height: `${height}px`, zIndex: 1 }}
                    aria-label={
                        mode === "restaurant"
                            ? "Mapa oficial de zonas de delivery de DeSego Cevichería en Huaycán y alrededores"
                            : "Mapa interactivo de cobertura de reparto y cálculo automático de tarifas"
                    }
                />
            )}

            {mode === "delivery" && coverageInfo && (
                <div
                    role="status"
                    style={{
                        padding: "10px 14px",
                        fontSize: "12px",
                        display: "flex",
                        flexWrap: "wrap",
                        alignItems: "center",
                        justifyContent: "space-between",
                        gap: "8px",
                        background: coverageInfo.covered
                            ? "#ecfdf5"
                            : "#fffbeb",
                        color: coverageInfo.covered ? "#065f46" : "#92400e",
                        borderTop: "1px solid #dce3ee",
                    }}
                >
                    <span
                        style={{
                            display: "inline-flex",
                            alignItems: "center",
                            gap: "7px",
                            fontWeight: 600,
                        }}
                    >
                        {coverageInfo.covered ? (
                            <Check size={16} />
                        ) : (
                            <AlertTriangle size={16} />
                        )}
                        {coverageInfo.covered
                            ? `Zona detectada: ${coverageInfo.zone?.name || "Tu dirección"}`
                            : "Fuera de cobertura automática — coordina por WhatsApp para entrega especial"}
                    </span>
                    {coverageInfo.covered && coverageInfo.zone && (
                        <div
                            style={{
                                display: "flex",
                                alignItems: "center",
                                gap: "10px",
                                fontSize: "12px",
                                fontWeight: 700,
                            }}
                        >
                            <span
                                style={{
                                    background: "#d1fae5",
                                    color: "#065f46",
                                    padding: "3px 8px",
                                    borderRadius: "6px",
                                }}
                            >
                                Costo de envío:{" "}
                                {money(coverageInfo.zone.delivery_fee)}
                            </span>
                            {Number(
                                coverageInfo.zone.minimum_order ||
                                    coverageInfo.zone.min_order_amount ||
                                    0,
                            ) > 0 && (
                                <span
                                    style={{
                                        background: "#fef3c7",
                                        color: "#92400e",
                                        padding: "3px 8px",
                                        borderRadius: "6px",
                                    }}
                                >
                                    Pedido mínimo:{" "}
                                    {money(
                                        coverageInfo.zone.minimum_order ||
                                            coverageInfo.zone.min_order_amount,
                                    )}
                                </span>
                            )}
                        </div>
                    )}
                </div>
            )}

            {showLegend && (
                <div
                    style={{
                        background: "#ffffff",
                        borderTop: "1px solid #e2e8f0",
                        fontSize: "11px",
                    }}
                >
                    <button
                        type="button"
                        onClick={() => setLegendOpen(!legendOpen)}
                        style={{
                            width: "100%",
                            display: "flex",
                            alignItems: "center",
                            justifyContent: "space-between",
                            padding: "8px 14px",
                            background: "transparent",
                            border: "none",
                            color: "#334155",
                            fontWeight: 700,
                            cursor: "pointer",
                            textAlign: "left",
                        }}
                    >
                        <span
                            style={{
                                display: "inline-flex",
                                alignItems: "center",
                                gap: "6px",
                            }}
                        >
                            <MapPin size={13} color="#004797" />
                            Coste de envío por zona ({
                                normalizedZones.length
                            }{" "}
                            zonas oficiales)
                        </span>
                        {legendOpen ? (
                            <ChevronUp size={14} />
                        ) : (
                            <ChevronDown size={14} />
                        )}
                    </button>

                    {legendOpen && (
                        <div
                            style={{
                                padding: "4px 14px 12px",
                                display: "grid",
                                gridTemplateColumns:
                                    "repeat(auto-fill, minmax(180px, 1fr))",
                                gap: "6px 12px",
                                color: "#475569",
                            }}
                        >
                            {normalizedZones.map((z) => {
                                const min = Number(
                                    z.minimum_order ?? z.min_order_amount ?? 0,
                                );
                                const isSelected =
                                    coverageInfo?.zone?.id === z.id ||
                                    coverageInfo?.zone?.name === z.name;
                                return (
                                    <div
                                        key={z.id || z.name}
                                        style={{
                                            display: "flex",
                                            alignItems: "center",
                                            justifyContent: "space-between",
                                            gap: "6px",
                                            padding: "4px 8px",
                                            borderRadius: "6px",
                                            background: isSelected
                                                ? "#eff6ff"
                                                : "#f8fafc",
                                            border: isSelected
                                                ? `1.5px solid ${z.color}`
                                                : "1px solid #e2e8f0",
                                            transition: "all 0.15s ease",
                                        }}
                                    >
                                        <div
                                            style={{
                                                display: "inline-flex",
                                                alignItems: "center",
                                                gap: "6px",
                                                minWidth: 0,
                                            }}
                                        >
                                            <span
                                                style={{
                                                    display: "inline-block",
                                                    width: "10px",
                                                    height: "10px",
                                                    borderRadius:
                                                        z.type === "circle"
                                                            ? "50%"
                                                            : "2px",
                                                    background: z.color,
                                                    flexShrink: 0,
                                                }}
                                            />
                                            <span
                                                style={{
                                                    fontWeight: 600,
                                                    color: "#1e293b",
                                                    whiteSpace: "nowrap",
                                                }}
                                            >
                                                {z.name}
                                            </span>
                                        </div>
                                        <div
                                            style={{
                                                fontSize: "10.5px",
                                                color: "#64748b",
                                                textAlign: "right",
                                                whiteSpace: "nowrap",
                                            }}
                                        >
                                            <span>Mín: {money(min)}</span> ·{" "}
                                            <strong
                                                style={{ color: "#004797" }}
                                            >
                                                {money(z.delivery_fee)}
                                            </strong>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>
            )}

            {mode === "restaurant" && (
                <div
                    style={{
                        padding: "10px 14px",
                        display: "flex",
                        flexWrap: "wrap",
                        alignItems: "center",
                        gap: "8px",
                        background: "#ffffff",
                        borderTop: "1px solid #e2e8f0",
                        fontSize: "12px",
                    }}
                >
                    <a
                        href={googleMapsUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        style={{
                            display: "inline-flex",
                            alignItems: "center",
                            gap: "6px",
                            padding: "8px 14px",
                            borderRadius: "8px",
                            background: "#004797",
                            color: "#fff",
                            fontWeight: 600,
                            textDecoration: "none",
                            fontSize: "12px",
                            transition: "opacity 0.2s ease",
                        }}
                    >
                        <Navigation size={13} />
                        Cómo llegar (Google Maps)
                    </a>
                    <a
                        href={wazeUrl}
                        target="_blank"
                        rel="noopener noreferrer"
                        style={{
                            display: "inline-flex",
                            alignItems: "center",
                            gap: "6px",
                            padding: "8px 14px",
                            borderRadius: "8px",
                            background: "#eef2f8",
                            color: "#004797",
                            fontWeight: 600,
                            textDecoration: "none",
                            fontSize: "12px",
                            transition: "opacity 0.2s ease",
                        }}
                    >
                        Abrir en Waze
                    </a>
                </div>
            )}
        </div>
    );
}
