import { usePage } from "@inertiajs/vue3";

export function usePermissions() {
    const page = usePage();

    function isSuperAdmin() {
        return Boolean(
            page.props.auth?.isSuperAdmin ||
            page.props.auth?.user?.role === "superadmin",
        );
    }

    function can(moduleKey, actionKey = null) {
        if (isSuperAdmin()) return true;
        const mod = page.props.auth?.permissions?.[moduleKey];
        if (!mod || !mod.access) return false;
        if (!actionKey) return true;
        return Boolean(mod.actions?.[actionKey]);
    }

    function firstAllowedTab(moduleKey, candidates = [], fallback = null) {
        for (const item of candidates) {
            if (can(moduleKey, item.action)) {
                return item.tab;
            }
        }
        return fallback;
    }

    return { can, firstAllowedTab, isSuperAdmin };
}
