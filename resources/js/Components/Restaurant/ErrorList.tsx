interface ErrorListProps {
    errors?: Record<string, string>;
}

export function ErrorList({ errors = {} }: ErrorListProps) {
    const entries = Object.entries(errors);

    if (entries.length === 0) {
        return null;
    }

    return (
        <div className="dg-error" role="alert">
            {entries.map(([key, message]) => (
                <p key={key}>{message}</p>
            ))}
        </div>
    );
}
