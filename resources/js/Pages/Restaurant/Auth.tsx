import React from "react";
import { Head, Link, useForm, usePage } from "@inertiajs/react";
import { ErrorList } from "../../Components/Restaurant/ErrorList";
import "../../../css/restaurant.css";
import "../../../css/restaurant-account.css";
import "../../../css/restaurant-mobile.css";

interface AuthPageProps {
    [key: string]: unknown;
    flash?: {
        success?: string;
        error?: string;
    };
}

interface AuthProps {
    register?: boolean;
    staff?: boolean;
    forgot?: boolean;
    reset?: boolean;
    token?: string;
}

export default function Auth({
    register = false,
    staff = false,
    forgot = false,
    reset = false,
    token = "",
}: AuthProps) {
    const { flash } = usePage<AuthPageProps>().props;
    const [passwordVisible, setPasswordVisible] = React.useState(false);
    const isLogin = !register && !forgot && !reset;
    const heading = forgot
        ? "Recupera tu cuenta."
        : reset
          ? "Elige una nueva contraseña."
          : register
            ? "Un gusto conocerte."
            : staff
              ? "Todo bajo control."
              : "Qué bueno verte.";
    const description = forgot
        ? "Te enviaremos un enlace para restablecer tu contraseña."
        : reset
          ? "Usa al menos 12 caracteres y confirma tu nueva contraseña."
          : register
            ? "Crea tu cuenta para consultar pedidos, guardar tus direcciones y acumular puntos en cada visita."
            : staff
              ? "Ingresa al panel de control de DESEGO."
              : "Entra a tu cuenta y sigue disfrutando de tus favoritos.";
    const submitLabel = forgot
        ? "Enviar enlace de recuperación"
        : reset
          ? "Guardar nueva contraseña"
          : register
            ? "Crear mi cuenta"
            : staff
              ? "Ingresar al panel →"
              : "Ingresar a mi cuenta →";
    const action = forgot
        ? "/recuperar-contrasena"
        : reset
          ? "/restablecer-contrasena"
          : register
            ? "/registro"
            : staff
              ? "/admin"
              : "/ingresar";
    const form = useForm({
        name: "",
        email: "",
        phone: "",
        password: "",
        password_confirmation: "",
        remember: false,
        token,
    });

    return (
        <main className={staff ? "dg-auth dg-auth-staff" : "dg-auth"}>
            <Head title={heading} />
            <section className="dg-auth-form">
                <Link href="/" className="dg-text-button">
                    ← Volver a la carta
                </Link>
                <div>
                    <div className="dg-auth-logo" aria-hidden="true">
                        <img src="/assets/desego-logo.png" alt="" />
                    </div>
                    <span className="dg-eyebrow">
                        {staff ? "DESEGO · EQUIPO" : "BIENVENIDO A TU MESA"}
                    </span>
                    <h2>{heading}</h2>
                    <p>{description}</p>
                    {flash?.success && (
                        <output
                            className="dg-confirmation"
                            style={{ marginBottom: "16px" }}
                        >
                            {flash.success}
                        </output>
                    )}
                    {flash?.error && (
                        <div
                            className="dg-error-banner"
                            style={{
                                background: "#fdf2f2",
                                border: "1px solid #f8d7da",
                                color: "#842029",
                                padding: "10px 14px",
                                borderRadius: "4px",
                                fontSize: "12px",
                                marginBottom: "16px",
                            }}
                        >
                            {flash.error}
                        </div>
                    )}

                    {!staff && !forgot && !reset && (
                        <div className="dg-google-auth-wrap">
                            <a
                                href="/auth/google/redirect"
                                className="dg-google-btn"
                            >
                                {register
                                    ? "Crear cuenta con Google"
                                    : "Continuar con Google"}
                            </a>
                            <div className="dg-auth-divider">
                                <span>o con correo electrónico</span>
                            </div>
                        </div>
                    )}

                    <form
                        className="dg-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(action, {
                                onFinish: () =>
                                    form.reset(
                                        "password",
                                        "password_confirmation",
                                    ),
                            });
                        }}
                    >
                        <ErrorList errors={form.errors} />
                        {register && (
                            <>
                                <label>
                                    Nombre completo
                                    <input
                                        required
                                        autoComplete="name"
                                        value={form.data.name}
                                        onChange={(e) =>
                                            form.setData("name", e.target.value)
                                        }
                                    />
                                </label>
                                <label>
                                    Celular
                                    <input
                                        type="tel"
                                        autoComplete="tel"
                                        value={form.data.phone}
                                        onChange={(e) =>
                                            form.setData(
                                                "phone",
                                                e.target.value,
                                            )
                                        }
                                    />
                                </label>
                            </>
                        )}
                        {!reset && (
                            <label>
                                Correo electrónico
                                <input
                                    type="email"
                                    required
                                    autoComplete="email"
                                    value={form.data.email}
                                    onChange={(e) =>
                                        form.setData("email", e.target.value)
                                    }
                                />
                            </label>
                        )}
                        {!forgot && (
                            <label>
                                Contraseña
                                <span className="dg-auth-password">
                                    <input
                                        type={
                                            passwordVisible
                                                ? "text"
                                                : "password"
                                        }
                                        required
                                        minLength={
                                            reset ? 12 : register ? 10 : 1
                                        }
                                        autoComplete={
                                            register || reset
                                                ? "new-password"
                                                : "current-password"
                                        }
                                        value={form.data.password}
                                        onChange={(e) =>
                                            form.setData(
                                                "password",
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setPasswordVisible(
                                                (visible) => !visible,
                                            )
                                        }
                                        aria-label={
                                            passwordVisible
                                                ? "Ocultar contraseña"
                                                : "Mostrar contraseña"
                                        }
                                    >
                                        {passwordVisible ? (
                                            <svg
                                                width="17"
                                                height="17"
                                                viewBox="0 0 24 24"
                                                fill="none"
                                                stroke="currentColor"
                                                strokeWidth="1.8"
                                                aria-hidden="true"
                                            >
                                                <path d="m3 3 18 18M10.6 10.6a2 2 0 0 0 2.8 2.8" />
                                                <path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c5.2 0 9 4.5 10 7a11.8 11.8 0 0 1-3.1 4.4M6.2 6.2C3.9 7.7 2.5 10 2 12c.5 1.3 1.7 3.2 3.7 4.7A10.4 10.4 0 0 0 12 19c.8 0 1.5-.1 2.2-.3" />
                                            </svg>
                                        ) : (
                                            <svg
                                                width="17"
                                                height="17"
                                                viewBox="0 0 24 24"
                                                fill="none"
                                                stroke="currentColor"
                                                strokeWidth="1.8"
                                                aria-hidden="true"
                                            >
                                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z" />
                                                <circle cx="12" cy="12" r="3" />
                                            </svg>
                                        )}
                                    </button>
                                </span>
                            </label>
                        )}
                        {register || reset ? (
                            <label>
                                Confirma tu contraseña
                                <input
                                    type="password"
                                    autoComplete="new-password"
                                    required
                                    value={form.data.password_confirmation}
                                    onChange={(e) =>
                                        form.setData(
                                            "password_confirmation",
                                            e.target.value,
                                        )
                                    }
                                />
                            </label>
                        ) : (
                            isLogin &&
                            !staff && (
                                <label className="dg-check">
                                    <input
                                        type="checkbox"
                                        checked={form.data.remember}
                                        onChange={(e) =>
                                            form.setData(
                                                "remember",
                                                e.target.checked,
                                            )
                                        }
                                    />
                                    <span>Recordar mi sesión</span>
                                </label>
                            )
                        )}
                        <button
                            className="dg-button"
                            disabled={form.processing}
                        >
                            {form.processing ? "Un momento..." : submitLabel}
                        </button>
                    </form>

                    {isLogin && !staff && (
                        <p className="dg-auth-switch">
                            <Link href="/recuperar-contrasena">
                                Olvidé mi contraseña
                            </Link>
                        </p>
                    )}
                    {(forgot || reset) && (
                        <p className="dg-auth-switch">
                            <Link href="/ingresar">
                                Volver a iniciar sesión
                            </Link>
                            {reset && (
                                <>
                                    {" "}
                                    ·{" "}
                                    <Link href="/recuperar-contrasena">
                                        Solicitar otro enlace
                                    </Link>
                                </>
                            )}
                        </p>
                    )}

                    {!staff && !forgot && !reset && (
                        <p className="dg-auth-switch">
                            {register
                                ? "¿Ya tienes cuenta?"
                                : "¿Primera vez por aquí?"}{" "}
                            <Link href={register ? "/ingresar" : "/registro"}>
                                {register ? "Ingresa aquí" : "Crea tu cuenta"}
                            </Link>
                        </p>
                    )}
                </div>
                <small>DESEGO · Cevichería & cocina marina</small>
            </section>
        </main>
    );
}
