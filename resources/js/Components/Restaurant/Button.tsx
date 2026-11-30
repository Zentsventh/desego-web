import type { ButtonHTMLAttributes, ReactNode } from "react";

const SIZES = {
    sm: "px-3 py-1.5 text-xs",
    md: "px-3.5 py-2 text-sm",
    lg: "px-4 py-2.5 text-base",
};

const VARIANTS = {
    primary:
        "bg-[#004797] text-white hover:bg-[#003878] focus-visible:ring-[#004797]",
    secondary:
        "bg-transparent text-slate-600 hover:bg-slate-100 focus-visible:ring-slate-400",
    ghost: "bg-transparent text-[#004797] hover:bg-blue-50 focus-visible:ring-[#004797]",
};

type ButtonProps = Omit<
    ButtonHTMLAttributes<HTMLButtonElement>,
    "children" | "size"
> & {
    children: ReactNode;
    variant?: keyof typeof VARIANTS;
    size?: keyof typeof SIZES;
};

/**
 * Botón reutilizable con variantes `primary`, `secondary` y `ghost`.
 */
export default function Button({
    children,
    variant = "primary",
    size = "md",
    className = "",
    type = "button",
    ...rest
}: ButtonProps) {
    return (
        <button
            type={type}
            className={`inline-flex items-center justify-center gap-1.5 rounded-lg font-semibold transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-50 ${SIZES[size] ?? SIZES.md} ${VARIANTS[variant] ?? VARIANTS.primary} ${className}`}
            {...rest}
        >
            {children}
        </button>
    );
}
