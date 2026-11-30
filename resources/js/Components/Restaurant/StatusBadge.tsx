type StatusBadgeProps = {
    badge: {
        label: string;
        bg: string;
        text: string;
        dot: string;
    };
};

/**
 * Insignia de estado. Recibe `badge` con `label`, `bg`, `text` y `dot`.
 */
export default function StatusBadge({ badge }: StatusBadgeProps) {
    return (
        <span
            className="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-bold"
            style={{ backgroundColor: badge.bg, color: badge.text }}
        >
            <span
                className="inline-block h-1.5 w-1.5 rounded-full"
                style={{ backgroundColor: badge.dot }}
            />
            {badge.label}
        </span>
    );
}
