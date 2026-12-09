const ACCENT_PATTERN = /^#[0-9a-fA-F]{6}$/;
const DEFAULT_NAME = "Perysee";

/** Shared with the Inertia title callback, which runs outside any component. */
export const brandState = { name: DEFAULT_NAME };

/**
 * CSS custom properties that recolor the interface with one accent. The value is validated again here,
 * so nothing but a six digit hex color can reach a stylesheet.
 */
export function accentCss(accent) {
    if (typeof accent !== "string" || !ACCENT_PATTERN.test(accent)) {
        return "";
    }
    const hover = `color-mix(in srgb, ${accent} 85%, #1D1D1F)`;

    return (
        `:root{--ui-primary:${accent};--brand-action:${accent};--brand-action-hover:${hover};--brand-subtle:color-mix(in srgb, ${accent} 8%, #FBFBFD);}` +
        `.dark{--ui-primary:color-mix(in srgb, ${accent} 55%, #FFFFFF);--brand-action:${accent};--brand-action-hover:${hover};--brand-subtle:#131E2E;}`
    );
}

export function pageTitle(title, name = DEFAULT_NAME) {
    return title ? `${title} · ${name}` : name;
}

const IMAGE_PATTERN = /^(https:\/\/|\/)[^\s"'<>\\]+$/;

/** The icon of the tab: the brand favicon when it is a safe address, else the Perysee icon. */
export function faviconHref(branding, fallback) {
    const favicon = branding?.favicon;
    return typeof favicon === "string" && IMAGE_PATTERN.test(favicon) ? favicon : fallback;
}

/** Applies a brand to the document: the name of the titles, the accent colour and the tab icon. */
export function applyBrand(branding, defaultIcon) {
    brandState.name = branding?.name ?? DEFAULT_NAME;
    let style = document.getElementById("perysee-accent");
    if (!style) {
        style = document.createElement("style");
        style.id = "perysee-accent";
        document.head.appendChild(style);
    }
    style.textContent = accentCss(branding?.accent);
    const icon = document.querySelector("link[data-brand-icon]");
    if (icon && defaultIcon) {
        const href = faviconHref(branding, defaultIcon);
        if (icon.getAttribute("href") !== href) {
            icon.setAttribute("href", href);
            if (href === defaultIcon) icon.setAttribute("type", "image/svg+xml");
            else icon.removeAttribute("type");
        }
    }
}
