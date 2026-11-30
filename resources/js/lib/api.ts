export type ApiResponse = {
    ok?: boolean;
    message?: string;
    csrfToken?: string;
    errors?: Record<string, unknown>;
    [key: string]: unknown;
};

export type ApiRequestOptions = {
    method?: NonNullable<RequestInit["method"]>;
    body?: unknown;
    query?: Record<string, string | number | boolean | null | undefined>;
};

export class ApiError extends Error {
    public constructor(
        message: string,
        public readonly status: number,
    ) {
        super(message);
        this.name = "ApiError";
    }
}

let csrfToken =
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content ?? "";

export function setCsrfToken(token: string): void {
    if (token) {
        csrfToken = token;
    }
}

/**
 * DESEGO session and CSRF client; server failures retain their HTTP status in ApiError.
 */
export async function api<ResponseData extends ApiResponse = ApiResponse>(
    path: string,
    { method = "GET", body, query }: ApiRequestOptions = {},
): Promise<ResponseData> {
    const url = new URL(path, window.location.origin);

    Object.entries(query ?? {}).forEach(([key, value]) => {
        if (value !== null && value !== undefined) {
            url.searchParams.set(key, String(value));
        }
    });

    const hasBody = body !== undefined;
    const response = await fetch(url, {
        method,
        credentials: "same-origin",
        headers: {
            Accept: "application/json",
            ...(hasBody ? { "Content-Type": "application/json" } : {}),
            "X-CSRF-TOKEN": csrfToken,
            "X-Requested-With": "XMLHttpRequest",
        },
        body: hasBody ? JSON.stringify(body) : undefined,
    });

    let data: unknown = null;
    try {
        data = await response.json();
    } catch {
        data = null;
    }

    const payload = isApiResponse(data) ? data : null;
    if (payload?.csrfToken) {
        setCsrfToken(payload.csrfToken);
    }

    if (!response.ok || payload?.ok === false) {
        throw new ApiError(
            payload?.message ?? "No se pudo completar la solicitud.",
            response.status,
        );
    }

    return data as ResponseData;
}

function isApiResponse(value: unknown): value is ApiResponse {
    return typeof value === "object" && value !== null && !Array.isArray(value);
}

const money = new Intl.NumberFormat("es-PE", {
    style: "currency",
    currency: "PEN",
});

export function formatMoney(value: number | string | null | undefined): string {
    return money.format(Number(value) || 0);
}

export function formatDateTime(value: string | null | undefined): string {
    if (!value) {
        return "—";
    }

    const date = new Date(value.replace(" ", "T"));

    return Number.isNaN(date.getTime())
        ? value
        : date.toLocaleString("es-PE", {
              dateStyle: "medium",
              timeStyle: "short",
          });
}
