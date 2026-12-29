import "../css/app.css";
import "./bootstrap";

import { createInertiaApp, router } from "@inertiajs/vue3";
import { resolvePageComponent } from "laravel-vite-plugin/inertia-helpers";
import { createApp, h } from "vue";
import { ZiggyVue } from "../../vendor/tightenco/ziggy";
import { syncResolvedLogos } from "@/Services/unitLogoResolver";
import {
    initNavigationSkeletonListeners,
    primeInitialPageCache,
    isRouteNavigating,
    navigatingTargetPath,
    navigatingTargetSearch,
    activeAppLayoutCount,
} from "@/Services/navigationSkeletonState";
import { initFormNavigationGuard } from "@/Services/formNavigationGuard";
import {
    activeImpersonation,
    syncImpersonationFromPage,
} from "@/Services/impersonationState";
import PageRouteSkeleton from "@/Components/Skeletons/PageRouteSkeleton.vue";
import GlobalToast from "@/Components/GlobalToast.vue";
import ImpersonationBanner from "@/Components/ImpersonationBanner.vue";
import { toast } from "@/Services/toast";
import { resolvePageMeta } from "@/Services/pageMeta";

const appName = import.meta.env.VITE_APP_NAME || "SIPEGE";

function initSkeletonFadeObserver() {
    if (typeof window === "undefined" || typeof MutationObserver === "undefined") return;
    const observer = new MutationObserver((mutations) => {
        for (const m of mutations) {
            if (!m.removedNodes || m.removedNodes.length === 0) continue;
            let hadSkeleton = false;
            for (const n of m.removedNodes) {
                if (n.nodeType === 1 && (n.getAttribute("aria-busy") === "true" || n.querySelector?.('[aria-busy="true"]'))) {
                    hadSkeleton = true;
                    break;
                }
            }
            if (!hadSkeleton || !m.addedNodes || m.addedNodes.length === 0) continue;
            for (const added of m.addedNodes) {
                if (added.nodeType === 1 && added.getAttribute("aria-busy") !== "true") {
                    added.classList.add("deferred-content-enter");
                    setTimeout(() => added.classList.remove("deferred-content-enter"), 350);
                }
            }
        }
    });
    observer.observe(document.body, { childList: true, subtree: true });
}
initSkeletonFadeObserver();

function syncDocumentLinkMeta(inertiaPage) {
    if (typeof document === "undefined") return;
    const resolved = resolvePageMeta(inertiaPage);
    const unitName = inertiaPage?.props?.unitSppg?.nama;
    const currentUrl = typeof window !== "undefined" ? window.location.href : "";

    const rawTitle = document.title || appName;
    const effectiveTitle =
        resolved?.fullTitle
            ? `${resolved.fullTitle} - ${appName}`
            : rawTitle;
    const effectiveDescription =
        resolved?.description
            ? unitName
                ? `${resolved.description} (${unitName})`
                : resolved.description
            : null;

    const setMetaContent = (selector, value) => {
        if (!value) return;
        const el = document.querySelector(selector);
        if (el) el.setAttribute("content", value);
    };

    setMetaContent('meta[property="og:title"]', effectiveTitle);
    setMetaContent('meta[name="twitter:title"]', effectiveTitle);
    setMetaContent('meta[property="og:url"]', currentUrl);
    if (effectiveDescription) {
        setMetaContent('meta[name="description"]', effectiveDescription);
        setMetaContent('meta[property="og:description"]', effectiveDescription);
        setMetaContent('meta[name="twitter:description"]', effectiveDescription);
    }
}

initFormNavigationGuard();
initNavigationSkeletonListeners();

router.on("success", (event) => {
    const pageObj = event.detail?.page;
    const logos = pageObj?.props?.resolvedLogos;
    if (logos && typeof logos === "object") {
        syncResolvedLogos(logos);
    }
    toast.fromFlash(pageObj?.props?.flash);
    syncImpersonationFromPage(pageObj);
    requestAnimationFrame(() => syncDocumentLinkMeta(pageObj));
});

createInertiaApp({
    title: (title) => {
        if (!title) return appName;
        if (title.includes(appName)) return title;
        return `${title} - ${appName}`;
    },
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob("./Pages/**/*.vue"),
        ),
    setup({ el, App, props, plugin }) {
        if (props?.initialPage?.props?.resolvedLogos) {
            syncResolvedLogos(props.initialPage.props.resolvedLogos);
        }
        toast.fromFlash(props?.initialPage?.props?.flash);
        syncImpersonationFromPage(props?.initialPage);
        primeInitialPageCache(props?.initialPage);
        return createApp({
            render: () => [
                h(App, props),
                h(GlobalToast),
                activeImpersonation.value?.active && activeAppLayoutCount.value === 0
                    ? h(ImpersonationBanner, { variant: "floating" })
                    : null,
                isRouteNavigating.value && activeAppLayoutCount.value === 0
                    ? h(
                          "div",
                          {
                              class: "fixed inset-0 z-[99990] overflow-y-auto bg-slate-50",
                          },
                          [
                              h(PageRouteSkeleton, {
                                  targetPath: navigatingTargetPath.value,
                                  targetSearch: navigatingTargetSearch.value,
                              }),
                          ],
                      )
                    : null,
            ],
        })
            .use(plugin)
            .use(ZiggyVue)
            .mount(el);
    },
    progress: {
        color: "#4B5563",
    },
});
