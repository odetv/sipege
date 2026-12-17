<script setup>
defineProps({
    variant: {
        type: String,
        default: "auth-card",
        // 'welcome' | 'auth-card' | 'paket-langganan' | 'onboarding'
        // | 'keamanan-public-form' | 'keamanan-public-monitoring' | 'penerimaan-public-form' | 'link-berubah'
    },
});
</script>

<template>
    <div class="animate-pulse" aria-busy="true" aria-label="Memuat Halaman">
        <!-- WELCOME -->
        <template v-if="variant === 'welcome'">
            <div class="min-h-screen bg-slate-50 flex flex-col justify-between p-4 sm:p-8">
                <div class="max-w-6xl mx-auto w-full flex items-center justify-between py-3">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-slate-200"></div>
                        <div class="h-5 w-32 rounded bg-slate-200"></div>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="h-9 w-24 rounded-xl bg-slate-200"></div>
                        <div class="h-9 w-24 rounded-xl bg-slate-300"></div>
                    </div>
                </div>
                <div class="max-w-4xl mx-auto w-full text-center space-y-5 my-10">
                    <div class="h-6 w-48 rounded-full bg-slate-200 mx-auto"></div>
                    <div class="h-12 w-full max-w-2xl rounded-2xl bg-slate-200 mx-auto"></div>
                    <div class="h-5 w-3/4 rounded bg-slate-200/70 mx-auto"></div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-6">
                        <div v-for="i in 3" :key="i" class="h-36 rounded-2xl bg-white border border-slate-200"></div>
                    </div>
                </div>
                <div class="h-10 w-64 rounded bg-slate-200/60 mx-auto"></div>
            </div>
        </template>

        <!-- AUTH CARD (Login / Register / ForgotPassword / ResetPassword / ConfirmPassword / VerifyEmail) -->
        <template v-else-if="variant === 'auth-card'">
            <div class="min-h-screen bg-slate-50 flex items-center justify-center p-4">
                <div class="w-full max-w-[440px] rounded-2xl bg-white border border-slate-200 shadow-sm p-6 sm:p-8 space-y-5">
                    <div class="flex flex-col items-center space-y-3">
                        <div class="w-14 h-14 rounded-2xl bg-slate-200/90"></div>
                        <div class="h-6 w-44 rounded-lg bg-slate-200/90"></div>
                        <div class="h-3.5 w-60 rounded bg-slate-100"></div>
                    </div>
                    <div class="space-y-4 pt-2">
                        <div v-for="i in 3" :key="i" class="space-y-1.5">
                            <div class="h-3.5 w-24 rounded bg-slate-200/70"></div>
                            <div class="h-11 w-full rounded-xl bg-slate-100"></div>
                        </div>
                        <div class="h-11 w-full rounded-xl bg-slate-200/90"></div>
                    </div>
                </div>
            </div>
        </template>

        <!-- PAKET LANGGANAN / ONBOARDING -->
        <template v-else-if="variant === 'paket-langganan' || variant === 'onboarding'">
            <div class="min-h-screen bg-slate-50 p-4 sm:p-6">
                <div class="max-w-5xl mx-auto space-y-5">
                    <div class="p-4 rounded-2xl bg-white border border-slate-200 flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-slate-200"></div>
                            <div class="h-5 w-44 rounded bg-slate-200"></div>
                        </div>
                        <div class="h-8 w-36 rounded-full bg-slate-100"></div>
                    </div>
                    <div class="p-6 rounded-2xl bg-white border border-slate-200 space-y-4">
                        <div class="h-6 w-64 rounded-lg bg-slate-200/90"></div>
                        <div class="grid grid-cols-3 gap-3">
                            <div v-for="i in 3" :key="i" class="h-10 rounded-xl bg-slate-100"></div>
                        </div>
                    </div>
                    <div :class="['grid gap-4', variant === 'paket-langganan' ? 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4' : 'grid-cols-1']">
                        <div v-for="i in (variant === 'paket-langganan' ? 4 : 1)" :key="i" class="p-5 rounded-2xl bg-white border border-slate-200 space-y-3">
                            <div class="h-5 w-36 rounded bg-slate-200/90"></div>
                            <div class="h-28 rounded-xl bg-slate-50 border border-slate-200/60"></div>
                            <div class="h-10 w-full rounded-xl bg-slate-200/80"></div>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        <!-- PUBLIC MONITORING KEAMANAN -->
        <template v-else-if="variant === 'keamanan-public-monitoring'">
            <div class="min-h-screen bg-slate-100">
                <div class="p-4 sm:p-5 bg-sky-800/90 text-white">
                    <div class="max-w-7xl mx-auto flex flex-wrap items-center justify-between gap-4">
                        <div class="flex items-center gap-3">
                            <div class="w-11 h-11 rounded-xl bg-sky-700"></div>
                            <div class="space-y-1.5">
                                <div class="h-5 w-56 rounded bg-sky-700"></div>
                                <div class="h-3.5 w-40 rounded bg-sky-700/70"></div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2">
                            <div class="h-9 w-28 rounded-xl bg-sky-700"></div>
                            <div class="h-9 w-24 rounded-xl bg-sky-700"></div>
                        </div>
                    </div>
                </div>
                <div class="max-w-7xl mx-auto p-4 sm:p-6 space-y-5">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div v-for="i in 3" :key="i" class="p-4 rounded-2xl bg-white border border-slate-200 space-y-2">
                            <div class="h-3 w-28 rounded bg-slate-200/70"></div>
                            <div class="h-7 w-24 rounded bg-slate-200/90"></div>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                        <div v-for="i in 2" :key="i" class="p-5 rounded-2xl bg-white border border-slate-200 space-y-3">
                            <div class="flex items-center gap-3">
                                <div class="w-12 h-12 rounded-xl bg-slate-200"></div>
                                <div class="space-y-1.5 flex-1">
                                    <div class="h-4 w-44 rounded bg-slate-200"></div>
                                    <div class="h-3 w-32 rounded bg-slate-100"></div>
                                </div>
                            </div>
                            <div class="h-44 rounded-xl bg-slate-100"></div>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        <!-- PUBLIC FORM (Keamanan / Penerimaan) & LINK BERUBAH -->
        <template v-else-if="variant === 'link-berubah'">
            <div class="min-h-screen bg-slate-900 flex items-center justify-center p-4">
                <div class="max-w-lg w-full rounded-2xl bg-slate-800 border border-slate-700 p-6 sm:p-8 space-y-4 text-center">
                    <div class="w-14 h-14 rounded-2xl bg-slate-700 mx-auto"></div>
                    <div class="h-6 w-56 rounded bg-slate-700 mx-auto"></div>
                    <div class="h-16 w-full rounded-xl bg-slate-700/70"></div>
                    <div class="h-10 w-40 rounded-xl bg-slate-600 mx-auto"></div>
                </div>
            </div>
        </template>

        <template v-else>
            <div class="min-h-screen bg-slate-50 pb-10">
                <div class="p-5 bg-slate-800">
                    <div class="max-w-3xl mx-auto flex items-center justify-between gap-3">
                        <div class="space-y-2">
                            <div class="h-5 w-48 rounded bg-slate-700"></div>
                            <div class="h-3.5 w-36 rounded bg-slate-700/70"></div>
                        </div>
                        <div class="h-10 w-24 rounded-xl bg-slate-700"></div>
                    </div>
                </div>
                <div class="max-w-3xl mx-auto p-4 sm:p-5 space-y-4">
                    <div v-for="i in 3" :key="i" class="p-5 rounded-2xl bg-white border border-slate-200 space-y-3">
                        <div class="h-5 w-44 rounded bg-slate-200/90"></div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="h-10 rounded-xl bg-slate-100"></div>
                            <div class="h-10 rounded-xl bg-slate-100"></div>
                        </div>
                        <div class="h-28 rounded-xl bg-slate-100/80"></div>
                    </div>
                </div>
            </div>
        </template>
    </div>
</template>
