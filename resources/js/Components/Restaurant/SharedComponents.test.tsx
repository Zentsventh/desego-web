import { fireEvent, render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import Button from "./Button";
import StatusBadge from "./StatusBadge";
import Toast from "./Toast";

describe("shared restaurant components", () => {
    it("renders a typed button and forwards its click event", () => {
        const onClick = vi.fn();

        render(
            <Button onClick={onClick} size="sm" variant="secondary">
                Mesas
            </Button>,
        );

        const button = screen.getByRole("button", { name: "Mesas" });
        expect(button).toHaveAttribute("type", "button");
        expect(button.className).toContain("text-slate-600");
        fireEvent.click(button);
        expect(onClick).toHaveBeenCalledTimes(1);
    });

    it("exposes status feedback through the status role", () => {
        render(<Toast message="No se pudo guardar" type="error" />);

        expect(screen.getByRole("status")).toHaveTextContent(
            "No se pudo guardar",
        );
    });

    it("renders status colors and label from the supplied badge", () => {
        render(
            <StatusBadge
                badge={{
                    label: "Disponible",
                    bg: "#eef",
                    text: "#123",
                    dot: "#456",
                }}
            />,
        );

        expect(screen.getByText("Disponible")).toHaveStyle({
            backgroundColor: "rgb(238, 238, 255)",
            color: "rgb(17, 34, 51)",
        });
    });
});
