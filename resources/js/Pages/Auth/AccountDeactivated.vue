<script setup>
import { Head, Link } from "@inertiajs/vue3";
import { LogOut, Clock, Building2, Mail } from "lucide-vue-next";

defineProps({
    user: {
        type: Object,
        default: () => ({}),
    },
    unitNama: {
        type: String,
        default: null,
    },
    alasan: {
        type: String,
        default: null,
    },
    dinonaktifkanPada: {
        type: String,
        default: null,
    },
});
</script>

<template>
    <Head title="Akun Dinonaktifkan - SIPEGE" />

    <div
        class="min-h-screen bg-[#f8fafc] flex flex-col justify-center items-center p-4 sm:p-6"
    >
        <div class="relative w-full max-w-[480px]">
            <div
                class="relative z-10 w-full bg-white rounded-2xl shadow-xs border border-rose-200 px-7 py-8 sm:px-9 sm:py-9 text-center"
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
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-rose-100 text-rose-800 border border-rose-200 text-[11px] font-bold uppercase tracking-wider"
                >
                    Akses Ditangguhkan
                </span>

                <p class="text-xs text-slate-600 leading-relaxed mt-2.5">
                    Akses ke sistem operasional <strong>SIPEGE</strong> untuk akun ini sementara dinonaktifkan oleh Administrator.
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
                    <div v-if="dinonaktifkanPada" class="flex items-center gap-1.5 text-slate-600 text-[11px]">
                        <Clock class="h-3.5 w-3.5 text-slate-500 shrink-0" aria-hidden="true" />
                        <span>Dinonaktifkan pada: {{ dinonaktifkanPada }}</span>
                    </div>
                </div>

                <div class="mt-3.5 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-left text-xs text-rose-950">
                    <span class="font-bold block mb-1">Keterangan / Alasan Penonaktifan:</span>
                    <p class="leading-relaxed text-rose-900">
                        {{ alasan || "Akun dinonaktifkan sementara oleh Administrator." }}
                    </p>
                </div>

                <p class="mt-4 text-[11.5px] text-slate-600 leading-relaxed">
                    Jika Anda merasa ini adalah kekeliruan atau ingin mengaktifkan kembali akun Anda, silakan hubungi Administrator platform.
                </p>

                <div class="mt-5 pt-4 border-t border-slate-100">
                    <Link
                        :href="route('logout')"
                        method="post"
                        as="button"
                        class="w-full h-11 px-4 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl transition-colors flex items-center justify-center gap-2 cursor-pointer"
                    >
                        <LogOut class="h-4 w-4" aria-hidden="true" />
                        <span>Keluar dari Akun</span>
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>
