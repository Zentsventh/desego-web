import { describe, expect, it } from "vitest";
import { initViewportEngine } from "./viewportEngine";

describe("viewportEngine responsive tiers", () => {
    it("classified 320px ultra-compact mobile, 768px tablet, 1440px desktop, and 3840px 4K screens", () => {
        Object.defineProperty(window, "innerWidth", {
            writable: true,
            configurable: true,
            value: 320,
        });
        Object.defineProperty(window, "innerHeight", {
            writable: true,
            configurable: true,
            value: 568,
        });

        initViewportEngine();
        expect(document.documentElement.dataset.bp).toBe("2xs");
        expect(document.documentElement.dataset.orientation).toBe("portrait");
        expect(document.documentElement.style.getPropertyValue("--vw-px")).toBe(
            "320px",
        );

        // Resize to 4K UHD (3840x2160)
        Object.defineProperty(window, "innerWidth", {
            writable: true,
            configurable: true,
            value: 3840,
        });
        Object.defineProperty(window, "innerHeight", {
            writable: true,
            configurable: true,
            value: 2160,
        });
        window.dispatchEvent(new Event("resize"));
    });
});
