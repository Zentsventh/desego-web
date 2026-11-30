import assert from "node:assert/strict";
import { join } from "node:path";
import { pathToFileURL } from "node:url";

const origin = new URL(process.env.DESEGO_SMOKE_URL ?? "http://127.0.0.1:8000");
const { chromium } = await import(
    pathToFileURL(join(process.env.DESEGO_PLAYWRIGHT_DIR, "index.mjs")).href
);
const browser = await chromium.launch({
    executablePath: process.env.DESEGO_CHROMIUM_PATH,
});

try {
    const page = await browser.newPage();
    const errors = [];
    page.on("pageerror", (error) => errors.push(error.message));
    page.on("response", (response) => {
        const url = new URL(response.url());
        const resource = response.request().resourceType();
        if (
            url.origin !== origin.origin ||
            !url.pathname.startsWith("/build/") ||
            !["script", "stylesheet"].includes(resource)
        ) {
            return;
        }
        const mime = response.headers()["content-type"] ?? "";
        const expected =
            resource === "script" ? /(?:java|ecma)script/i : /^text\/css\b/i;
        if (!response.ok() || !expected.test(mime)) {
            errors.push(`${url.pathname}: HTTP ${response.status()} ${mime}`);
        }
    });

    const pages = [
        [
            "/",
            page
                .locator("#app")
                .getByText("Ordenar ahora", { exact: true })
                .first(),
        ],
        [
            "/carta",
            page
                .locator("#app")
                .getByText("Ordenar ahora", { exact: true })
                .first(),
        ],
        [
            "/ingresar",
            page.getByRole("button", { name: /ingresar a mi cuenta/i }),
        ],
        ["/admin", page.getByRole("button", { name: /ingresar al panel/i })],
    ];
    for (const [route, content] of pages) {
        const response = await page.goto(new URL(route, origin).href);
        assert.equal(response?.status(), 200, route);
        await content.waitFor({ state: "visible" });
        console.log(`Rendered ${route}`);
    }

    if (
        process.env.DESEGO_SMOKE_ADMIN_EMAIL &&
        process.env.DESEGO_SMOKE_ADMIN_PASSWORD
    ) {
        await page
            .locator('input[type="email"]')
            .fill(process.env.DESEGO_SMOKE_ADMIN_EMAIL);
        await page
            .locator('input[type="password"]')
            .fill(process.env.DESEGO_SMOKE_ADMIN_PASSWORD);
        await page.getByRole("button", { name: /ingresar al panel/i }).click();
        await page
            .locator(".enterprise-workspace")
            .waitFor({ state: "visible" });
        console.log("Staff login rendered the administration workspace");
    }

    assert.deepEqual(errors, []);
} finally {
    await browser.close();
}
