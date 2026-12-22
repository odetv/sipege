const ALLOWED_TAGS = new Set([
    "p", "br", "div", "span", "b", "strong", "i", "em", "u", "s", "strike",
    "sub", "sup", "ul", "ol", "li", "blockquote", "pre", "code",
    "h1", "h2", "h3", "h4", "h5", "h6",
    "table", "thead", "tbody", "tfoot", "tr", "th", "td", "hr", "a", "img",
]);

const DROP_TAGS = new Set([
    "script", "style", "iframe", "frame", "frameset", "object", "embed",
    "applet", "svg", "math", "noscript", "template", "link", "meta", "base",
    "form", "input", "button", "textarea", "select", "option",
]);

const ALLOWED_ATTRS = {
    a: new Set(["href", "title", "target", "rel", "class", "style"]),
    img: new Set(["src", "alt", "title", "width", "height", "class", "style"]),
    td: new Set(["colspan", "rowspan", "align", "valign", "width", "class", "style"]),
    th: new Set(["colspan", "rowspan", "align", "valign", "width", "class", "style"]),
    table: new Set(["border", "cellpadding", "cellspacing", "width", "align", "class", "style"]),
    "*": new Set(["class", "style", "align"]),
};

const ALLOWED_STYLE_PROPS = new Set([
    "text-align", "color", "background-color", "font-size", "font-weight",
    "font-style", "font-family", "text-decoration", "line-height",
    "margin", "margin-top", "margin-bottom", "margin-left", "margin-right",
    "padding", "padding-top", "padding-bottom", "padding-left", "padding-right",
    "border", "border-top", "border-bottom", "border-left", "border-right",
    "border-collapse", "width", "height", "vertical-align", "white-space",
]);

export function escapeHtml(value) {
    return String(value ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#39;");
}

function isSafeUrl(rawUrl, allowDataImage = false) {
    const clean = String(rawUrl || "").trim();
    const compact = clean.replace(/[\s\x00-\x1f]+/g, "").toLowerCase();
    if (!compact || compact.startsWith("javascript:") || compact.startsWith("vbscript:")) {
        return false;
    }
    if (compact.startsWith("#") || (compact.startsWith("/") && !compact.startsWith("//"))) {
        return true;
    }
    if (compact.startsWith("https://") || compact.startsWith("http://") || (!allowDataImage && compact.startsWith("mailto:"))) {
        return true;
    }
    if (allowDataImage && /^data:image\/(png|jpeg|jpg|webp|gif);base64,[a-z0-9+/=]+$/i.test(clean)) {
        return true;
    }
    return false;
}

function sanitizeStyle(rawStyle) {
    const lower = String(rawStyle || "").toLowerCase();
    if (lower.includes("url(") || lower.includes("expression") || lower.includes("behavior") || lower.includes("@import")) {
        return "";
    }
    const safePairs = [];
    for (const decl of String(rawStyle || "").split(";")) {
        const idx = decl.indexOf(":");
        if (idx === -1) continue;
        const prop = decl.slice(0, idx).trim().toLowerCase();
        const val = decl.slice(idx + 1).trim();
        if (ALLOWED_STYLE_PROPS.has(prop) && val && !/[<>"']/.test(val)) {
            safePairs.push(`${prop}: ${val}`);
        }
    }
    return safePairs.join("; ");
}

function sanitizeNodeChildren(parent) {
    const children = Array.from(parent.childNodes);
    for (const child of children) {
        if (child.nodeType !== Node.ELEMENT_NODE) continue;
        const tag = child.tagName.toLowerCase();
        if (DROP_TAGS.has(tag)) {
            child.remove();
            continue;
        }
        sanitizeNodeChildren(child);
        if (!ALLOWED_TAGS.has(tag)) {
            while (child.firstChild) {
                parent.insertBefore(child.firstChild, child);
            }
            child.remove();
            continue;
        }
        const allowed = ALLOWED_ATTRS[tag] || ALLOWED_ATTRS["*"];
        for (const attr of Array.from(child.attributes)) {
            const name = attr.name.toLowerCase();
            if (name.startsWith("on") || (!allowed.has(name) && !ALLOWED_ATTRS["*"].has(name))) {
                child.removeAttribute(attr.name);
                continue;
            }
            if (name === "href" || name === "src") {
                if (!isSafeUrl(attr.value, name === "src")) {
                    child.removeAttribute(attr.name);
                }
            } else if (name === "style") {
                const cleaned = sanitizeStyle(attr.value);
                if (!cleaned) child.removeAttribute(attr.name);
                else child.setAttribute("style", cleaned);
            }
        }
        if (tag === "a" && child.getAttribute("target") === "_blank") {
            child.setAttribute("rel", "noopener noreferrer");
        }
    }
}

export function sanitizeRichHtml(rawHtml) {
    if (!rawHtml) return "";
    if (typeof DOMParser === "undefined") return escapeHtml(rawHtml);
    const parser = new DOMParser();
    const doc = parser.parseFromString(String(rawHtml), "text/html");
    sanitizeNodeChildren(doc.body);
    return doc.body.innerHTML;
}

export function sanitizeCsvCell(value) {
    const clean = String(value ?? "").replace(/[\r\n]+/g, " ");
    const trimmed = clean.trimStart();
    if (trimmed && ["=", "+", "-", "@", "\t", "\r"].includes(trimmed[0])) {
        return "'" + clean;
    }
    return clean;
}

export function clearTenantClientCaches() {
    if (typeof window === "undefined" || !window.localStorage) return;
    try {
        const staticKeys = [
            "sipege_kop_dokumen_config",
            "sipege_unit_logos",
            "sipege_tkpi_source",
        ];
        staticKeys.forEach((k) => window.localStorage.removeItem(k));
        for (let i = window.localStorage.length - 1; i >= 0; i--) {
            const key = window.localStorage.key(i);
            if (!key) continue;
            if (
                key.startsWith("sipege_") ||
                key.startsWith("keamanan_public_")
            ) {
                window.localStorage.removeItem(key);
            }
        }
    } catch {
        // Abaikan bila storage diblokir browser
    }
}
