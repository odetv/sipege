<script setup>
import { ref, computed, watch } from "vue";
import { router, usePage } from "@inertiajs/vue3";
import { ShieldAlert, Users } from "lucide-vue-next";

const page = usePage();
const isOpen = ref(false);
const activeWarning = ref(null);

const isSuperAdmin = computed(() => Boolean(page.props?.auth?.isSuperAdmin));
const flashWarning = computed(() => page.props?.flash?.superadmin_access_warning || null);

watch(
    [isSuperAdmin, flashWarning],
    ([superAdmin, warningData]) => {
        if (superAdmin && warningData && warningData.message) {
            activeWarning.value = warningData;
            isOpen.value = true;
        }
    },
    { immediate: true, deep: true },
);

function closeModal() {
    isOpen.value = false;
}

function goToKelolaPengguna() {
    const targetUrl =
        activeWarning.value?.kelola_pengguna_url ||
        (typeof route === "function" ? route("admin.pengguna.index") : "/admin/kelola-pengguna");
    isOpen.value = false;
    router.visit(targetUrl);
}
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="isOpen && isSuperAdmin && activeWarning"
                class="fixed inset-0 z-[10050] flex items-center justify-center bg-slate-900/55 backdrop-blur-[2px] p-4"
                role="dialog"
                aria-modal="true"
                aria-labelledby="superadmin-access-warning-title"
            >
                <div
                    class="w-full max-w-lg rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden"
                >
                    <div class="px-6 pt-6 pb-5 border-b border-slate-100 bg-gradient-to-br from-amber-50/80 via-white to-white">
                        <div class="flex items-start gap-3.5">
                            <div
                                class="h-11 w-11 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0"
                            >
                                <ShieldAlert class="h-5 w-5" aria-hidden="true" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <span
                                    class="inline-flex items-center rounded-md bg-amber-100/80 px-2 py-0.5 text-[11px] font-semibold text-amber-800 mb-1.5"
                                >
                                    Peringatan Akses Superadmin
                                </span>
                                <h3
                                    id="superadmin-access-warning-title"
                                    class="text-base font-bold text-slate-900 leading-snug"
                                >
                                    {{ activeWarning.title || "Akses Fitur Operasional Dibatasi" }}
                                </h3>
                            </div>
                        </div>
                    </div>

                    <div class="px-6 py-5 space-y-3.5">
                        <p class="text-sm text-slate-600 leading-relaxed">
                            {{ activeWarning.message }}
                        </p>

                        <div
                            v-if="activeWarning.target_url"
                            class="rounded-xl bg-slate-50 border border-slate-200/80 px-3.5 py-2.5 text-xs text-slate-500"
                        >
                            <span class="font-semibold text-slate-700">URL yang diakses:</span>
                            <code class="ml-1.5 font-mono text-slate-700 break-all">{{ activeWarning.target_url }}</code>
                        </div>
                    </div>

                    <div
                        class="px-6 py-4 bg-slate-50/80 border-t border-slate-100 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5"
                    >
                        <button
                            type="button"
                            @click="closeModal"
                            class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer focus:outline-none"
                        >
                            Mengerti
                        </button>
                        <button
                            type="button"
                            @click="goToKelolaPengguna"
                            class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary/90 transition-colors shadow-xs cursor-pointer focus:outline-none"
                        >
                            <Users class="h-4 w-4 shrink-0" aria-hidden="true" />
                            <span>Buka Kelola Pengguna</span>
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
