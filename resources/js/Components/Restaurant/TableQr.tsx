import { useMemo } from "react";
import { qrMatrix, type QrMatrix } from "../../lib/dining";

type TableQrProps = {
    value: string;
    label: string;
};

type QrResult =
    { matrix: QrMatrix; error?: never } | { error: string; matrix?: never };

export default function TableQr({ value, label }: TableQrProps) {
    const result = useMemo<QrResult>(() => {
        try {
            return { matrix: qrMatrix(value) };
        } catch (error: unknown) {
            return {
                error:
                    error instanceof Error
                        ? error.message
                        : "No se pudo generar el código QR.",
            };
        }
    }, [value]);

    if ("error" in result) {
        return <p role="alert">{result.error}</p>;
    }

    const path = result.matrix
        .flatMap((row, y) =>
            row.map((dark, x) => (dark ? `M${x + 4} ${y + 4}h1v1h-1z` : "")),
        )
        .join("");

    return (
        <svg
            viewBox="0 0 45 45"
            role="img"
            aria-label={`Código QR de ${label}`}
            className="dining-qr"
            shapeRendering="crispEdges"
        >
            <rect width="45" height="45" fill="white" />
            <path d={path} fill="#111827" />
        </svg>
    );
}
