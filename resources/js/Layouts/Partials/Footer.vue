<script setup>
import { computed } from "vue";
import { usePage } from "@inertiajs/vue3";
import { getResolvedLogoUrl } from "@/Services/unitLogoResolver";

const page = usePage();
const footerLogoSrc = computed(() => {
    const entry = page.props?.resolvedLogos?.web_logo;
    return (entry?.is_filled && entry?.url) ? entry.url : getResolvedLogoUrl("web_logo");
});

defineProps({
    appName: {
        type: String,
        default: "SIPEGE - Sistem Pengelolaan SPPG",
    },
    organization: {
        type: String,
        default: "Badan Gizi Nasional - Satuan Pelayanan Pemenuhan Gizi",
    },
});
</script>

<template>
    <footer
        class="border-t border-slate-200/80 bg-white py-3.5 px-4 sm:px-6 lg:px-8 text-xs text-slate-600 shrink-0 print:hidden"
    >
        <div
            class="flex flex-col sm:flex-row items-center justify-between gap-2 text-center sm:text-left"
        >
            <p>
                &copy; {{ new Date().getFullYear() }} {{ appName }}.
            </p>
            <div class="flex items-center justify-center gap-1.5 text-slate-600 text-[11px] sm:text-xs">
                <img
                    :src="footerLogoSrc"
                    alt="Logo BGN"
                    width="14"
                    height="14"
                    class="h-3.5 w-3.5 object-contain shrink-0"
                    onerror="this.src = '/images/logo/BGN_LOGO_MAIN.png'"
                />
                <span>{{ organization }}</span>
            </div>
        </div>
    </footer>
</template>
