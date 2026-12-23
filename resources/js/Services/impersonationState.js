import { ref } from "vue";
import { router } from "@inertiajs/vue3";
import { clearTenantClientCaches } from "@/Services/htmlSanitizer";

export const activeImpersonation = ref(null);
export const isLeavingImpersonation = ref(false);

export function syncImpersonationFromPage(pageObj) {
    const info = pageObj?.props?.impersonation || null;
    activeImpersonation.value = info && info.active ? info : null;
}

export function formatImpersonationRole(role) {
    if (!role) return "Guest";
    const key = String(role).toLowerCase().trim();
    if (key === "superadmin") return "Superadmin";
    if (key === "administrator") return "Administrator";
    if (key === "member") return "Member";
    return "Guest";
}

export function leaveImpersonation() {
    if (!activeImpersonation.value || isLeavingImpersonation.value) return;
    isLeavingImpersonation.value = true;
    clearTenantClientCaches();

    router.post(
        route("impersonate.leave", undefined, false),
        {},
        {
            onFinish: () => {
                isLeavingImpersonation.value = false;
            },
        },
    );
}
