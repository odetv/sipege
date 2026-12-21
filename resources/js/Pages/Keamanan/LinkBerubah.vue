<script setup>
import { Head } from '@inertiajs/vue3';
import {
    ShieldAlert,
    RefreshCw,
    Info,
} from 'lucide-vue-next';

const props = defineProps({
    unitSppg: {
        type: Object,
        default: () => ({}),
    },
    isOldToken: {
        type: Boolean,
        default: true,
    },
    title: {
        type: String,
        default: 'Tautan Formulir Telah Berubah',
    },
    message: {
        type: String,
        default: 'Tautan mutasi/laporan keamanan yang Anda buka telah diganti atau diperbarui oleh pengelola SPPG.',
    },
});

function reloadPage() {
    window.location.reload();
}
</script>

<template>
    <div class="min-h-screen bg-slate-50 text-slate-900 font-sans flex items-center justify-center p-4">
        <Head title="Tautan Telah Berubah - Form Keamanan SPPG" />

        <main class="w-full max-w-lg bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 shadow-xs text-center space-y-6">
            <div class="mx-auto w-16 h-16 rounded-2xl bg-amber-50 border border-amber-200 flex items-center justify-center text-amber-700">
                <ShieldAlert class="w-8 h-8" aria-hidden="true" />
            </div>

            <div class="space-y-2">
                <span class="inline-block px-2.5 py-1 rounded-md text-xs font-bold bg-amber-100 text-amber-900 border border-amber-200">
                    Tautan Formulir Tidak Aktif
                </span>
                <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 tracking-tight">
                    {{ title }}
                </h1>
                <p class="text-xs sm:text-sm text-slate-700 leading-relaxed max-w-sm mx-auto">
                    {{ message }}
                </p>
            </div>

            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 text-left space-y-2">
                <div class="flex items-center justify-between text-xs">
                    <span class="text-slate-600 font-medium">Satuan Pelayanan:</span>
                    <span class="font-bold text-slate-900">{{ unitSppg?.nama || 'SPPG' }}</span>
                </div>
                <div v-if="unitSppg?.kode_sppg" class="flex items-center justify-between text-xs">
                    <span class="text-slate-600 font-medium">Kode SPPG:</span>
                    <span class="font-mono font-bold text-slate-800">{{ unitSppg.kode_sppg }}</span>
                </div>
                <p v-if="unitSppg?.alamat_lengkap" class="text-xs text-slate-600 pt-2 border-t border-slate-200">
                    {{ unitSppg.alamat_lengkap }}
                </p>
            </div>

            <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-left space-y-2.5">
                <span class="text-xs font-bold text-amber-950 flex items-center gap-1.5">
                    <Info class="w-4 h-4 text-amber-800" aria-hidden="true" />
                    <span>Petunjuk untuk Petugas Jaga</span>
                </span>
                <ul class="text-xs text-slate-800 space-y-2 leading-relaxed">
                    <li class="flex items-start gap-2">
                        <span class="font-bold text-amber-800 shrink-0">1.</span>
                        <span>Hubungi <strong>Kepala SPPG / Koordinator</strong> untuk meminta tautan formulir input terbaru.</span>
                    </li>
                    <li class="flex items-start gap-2">
                        <span class="font-bold text-amber-800 shrink-0">2.</span>
                        <span>Atau pindai ulang QR Code fisik yang terpasang di Pos Penjagaan SPPG.</span>
                    </li>
                </ul>
            </div>

            <div class="pt-1 flex items-center justify-center">
                <button
                    type="button"
                    @click="reloadPage"
                    class="h-11 px-5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs cursor-pointer transition-colors flex items-center gap-2"
                >
                    <RefreshCw class="w-4 h-4" aria-hidden="true" />
                    <span>Muat Ulang Halaman</span>
                </button>
            </div>
        </main>
    </div>
</template>

