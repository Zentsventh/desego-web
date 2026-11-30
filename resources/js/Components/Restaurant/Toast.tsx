type ToastProps = {
    message: string;
    type?: "success" | "error";
};

import { AlertTriangle, Check } from "./Icons";

/**
 * Aviso breve de éxito o error.
 */
export default function Toast({ message, type = "success" }: ToastProps) {
    const isError = type === "error";

    return (
        <output
            className={`mt-3 flex items-center gap-2 rounded-lg border px-3.5 py-2.5 text-sm font-semibold ${
                isError
                    ? "border-red-200 bg-red-50 text-red-800"
                    : "border-green-200 bg-green-50 text-green-800"
            }`}
        >
            {isError ? <AlertTriangle size={15} /> : <Check size={15} />}
            <span>{message}</span>
        </output>
    );
}
