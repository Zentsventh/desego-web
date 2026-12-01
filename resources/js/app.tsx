import type React from "react";
import "../css/app.css";
import "../css/responsive-extreme.css";

import { createInertiaApp } from "@inertiajs/react";
import { createRoot } from "react-dom/client";
import { initViewportEngine } from "./lib/viewportEngine";

initViewportEngine();

const pages = import.meta.glob<{ default: React.ComponentType }>(
    "./Pages/**/*.{jsx,tsx}",
);

createInertiaApp({
    title: (title) => (title ? `${title} · DESEGO` : "DESEGO Cevichería"),
    resolve: (name) => {
        const page =
            pages[`./Pages/${name}.tsx`] ?? pages[`./Pages/${name}.jsx`];

        if (!page) {
            throw new Error(`Página Inertia no encontrada: ${name}`);
        }

        return page();
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: {
        color: "#004797",
    },
});
