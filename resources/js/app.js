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
import PageRouteSkeleton from "@/Components/Skeletons/PageRouteSkeleton.vue";

const appName = import.meta.env.VITE_APP_NAME || "SIPEGE";

initFormNavigationGuard();
initNavigationSkeletonListeners();

router.on("success", (event) => {
    const logos = event.detail?.page?.props?.resolvedLogos;
    if (logos && typeof logos === "object") {
        syncResolvedLogos(logos);
    }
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
        primeInitialPageCache(props?.initialPage);
        return createApp({
            render: () => [
                h(App, props),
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
