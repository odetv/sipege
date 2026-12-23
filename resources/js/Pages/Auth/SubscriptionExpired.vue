<script setup>
import { Head, Link } from "@inertiajs/vue3";
import { LogOut, Building2, Mail, CreditCard } from "lucide-vue-next";

defineProps({
    user: {
        type: Object,
        default: () => ({}),
    },
    unitNama: {
        type: String,
        default: null,
    },
    paketNama: {
        type: String,
        default: "Standart",
    },
    siklusLabel: {
        type: String,
        default: "Bulanan",
    },
    tglMulai: {
        type: String,
        default: null,
    },
    tglBerakhir: {
        type: String,
        default: null,
    },
    isChildAccount: {
        type: Boolean,
        default: false,
    },
    parentNama: {
        type: String,
        default: null,
    },
});
</script>

<template>
    <Head title="Masa Aktif Langganan Berakhir - SIPEGE" />

    <div
        class="min-h-screen bg-[#f8fafc] flex flex-col justify-center items-center p-4 sm:p-6"
    >
        <div class="relative w-full max-w-[490px]">
            <div
                class="relative z-10 w-full bg-white rounded-2xl shadow-xs border border-amber-200 px-7 py-8 sm:px-9 sm:py-9 text-center"
            >
                <div class="flex justify-center mb-3.5">
                    <img
                        src="/images/logo/BGN_LOGO_MAIN.png"
                        alt="Logo BGN"
                        width="64"
                        height="64"
                        class="h-16 w-16 object-contain"
                    />
                </div>

                <span
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-amber-100 text-amber-900 border border-amber-200 text-[11px] font-bold uppercase tracking-wider"
                >
                    Masa Berlaku Habis
                </span>

                <p class="text-xs text-slate-600 leading-relaxed mt-2.5">
                    Paket langganan <strong>SIPEGE</strong> untuk akun Anda sudah melewati batas masa aktif. Silakan lakukan perpanjangan paket untuk kembali mengakses fitur operasional SPPG.
                </p>

                <div class="mt-4 p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-left space-y-2 text-xs">
                    <div>
                        <span class="text-[11px] text-slate-500 block">Nama Akun</span>
                        <span class="font-bold text-slate-900">{{ user?.nama || "-" }}</span>
                    </div>
                    <div class="flex items-center gap-1.5 text-slate-700">
                        <Mail class="h-3.5 w-3.5 text-slate-500 shrink-0" aria-hidden="true" />
                        <span class="font-mono break-all">{{ user?.email || "-" }}</span>
                    </div>
                    <div v-if="unitNama" class="flex items-center gap-1.5 text-slate-700">
                        <Building2 class="h-3.5 w-3.5 text-slate-500 shrink-0" aria-hidden="true" />
                        <span class="font-medium">{{ unitNama }}</span>
                    </div>
                </div>

                <div class="mt-3.5 p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-left text-xs text-amber-950 space-y-2">
                    <div class="flex items-center gap-1.5 font-bold text-amber-900">
                        <CreditCard class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                        <span>Paket: {{ paketNama }} ({{ siklusLabel }})</span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                        <div class="p-2 rounded-lg bg-white/80 border border-amber-200/80">
                            <span class="block text-[10px] text-slate-500">Tanggal Mulai Aktif</span>
                            <span class="font-bold text-slate-900">{{ tglMulai || "-" }}</span>
                        </div>
                        <div class="p-2 rounded-lg bg-white/80 border border-rose-200">
                            <span class="block text-[10px] text-rose-700">Berakhir Pada</span>
                            <span class="font-bold text-rose-800">{{ tglBerakhir || "-" }}</span>
                        </div>
                    </div>
                </div>

                <div
                    v-if="isChildAccount"
                    class="mt-3.5 p-3 rounded-xl bg-blue-50 border border-blue-200 text-left text-xs text-blue-900 leading-relaxed"
                >
                    Status langganan akun Anda mengikuti akun induk pengelola unit SPPG (<strong class="font-bold">{{ parentNama || "Pengelola Unit" }}</strong>). Silakan hubungi pengelola induk untuk memperpanjang paket langganan.
                </div>

                <div
                    class="mt-5 pt-4 border-t border-slate-100 grid gap-2.5"
                    :class="isChildAccount ? 'grid-cols-1' : 'grid-cols-1 sm:grid-cols-[1fr_auto]'"
                >
                    <Link
                        v-if="!isChildAccount"
                        :href="route('paket-langganan.index')"
                        class="w-full min-h-[44px] px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl transition-colors inline-flex items-center justify-center gap-2 whitespace-nowrap cursor-pointer"
                    >
                        <CreditCard class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>Perpanjang Paket Langganan</span>
                    </Link>
                    <Link
                        :href="route('logout')"
                        method="post"
                        as="button"
                        class="w-full sm:w-auto min-h-[44px] px-5 py-2.5 bg-slate-100 hover:bg-rose-50 hover:text-rose-700 text-slate-700 border border-slate-200 hover:border-rose-200 text-xs font-bold rounded-xl transition-colors inline-flex items-center justify-center gap-2 whitespace-nowrap cursor-pointer"
                    >
                        <LogOut class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>Keluar</span>
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>
