<script setup>
import {
    X,
    Building2,
    Users,
    Utensils,
    MapPin,
    Phone,
    Mail,
    Calendar,
    Layers,
} from "lucide-vue-next";

const props = defineProps({
    show: { type: Boolean, default: false },
    item: { type: Object, default: null },
});

const emit = defineEmits(["close"]);

function formatNumber(num) {
    if (num === null || num === undefined || isNaN(num)) return "0";
    return new Intl.NumberFormat("id-ID").format(num);
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show && item"
            role="dialog"
            aria-modal="true"
            aria-label="Detail Penerima Manfaat"
            tabindex="-1"
            @keydown.esc="$emit('close')"
            class="fixed inset-0 z-[99999] min-h-screen w-screen overflow-y-auto bg-slate-950/75 flex items-center justify-center p-3 sm:p-5"
            style="top: 0; left: 0; right: 0; bottom: 0; margin: 0;"
        >
        <div class="relative w-full max-w-xl bg-white rounded-xl shadow-lg border border-slate-200 overflow-hidden">
            <!-- Modal Header -->
            <div class="px-6 py-4 bg-emerald-800 text-white flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="h-10 w-10 shrink-0 rounded-xl bg-white/15 flex items-center justify-center">
                        <Building2 class="h-5 w-5 text-emerald-100" />
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-base font-bold tracking-tight truncate">{{ item.nama_kelompok }}</h3>
                        <p class="text-xs text-emerald-100 truncate">
                            {{ item.tipe_identitas || 'NPSN' }}: {{ item.kode_identitas || '-' }} - {{ item.kategori }}
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    aria-label="Tutup detail penerima manfaat"
                    @click="$emit('close')"
                    class="p-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white shrink-0 transition-colors cursor-pointer"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <!-- Modal Content -->
            <div class="p-6 space-y-5 max-h-[80vh] overflow-y-auto">
                <!-- Grid Stats Sasaran & Porsi -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-center">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-600">Total Sasaran</div>
                        <div class="text-lg font-extrabold text-slate-800 mt-0.5">{{ formatNumber(item.total_penerima) }}</div>
                        <div class="text-[10px] text-slate-600">PM</div>
                    </div>
                    <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-100 text-center">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-700">Porsi Kecil</div>
                        <div class="text-lg font-extrabold text-emerald-900 mt-0.5">{{ formatNumber(item.porsi_kecil_harian) }}</div>
                        <div class="text-[10px] text-emerald-700">porsi/hari</div>
                    </div>
                    <div class="p-3 rounded-xl bg-teal-50 border border-teal-100 text-center">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-teal-700">Porsi Besar</div>
                        <div class="text-lg font-extrabold text-teal-900 mt-0.5">{{ formatNumber(item.porsi_besar_harian) }}</div>
                        <div class="text-[10px] text-teal-700">porsi/hari</div>
                    </div>
                    <div class="p-3 rounded-xl bg-purple-50 border border-purple-100 text-center">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-purple-700">Total Harian</div>
                        <div class="text-lg font-extrabold text-purple-900 mt-0.5">{{ formatNumber(item.total_porsi_harian) }}</div>
                        <div class="text-[10px] text-purple-700">porsi/hari</div>
                    </div>
                </div>

                <!-- Kontak PIC & Kepala -->
                <div class="space-y-3">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-slate-600">Informasi Kontak & PIC</h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50">
                            <div class="text-xs font-bold text-slate-800">PIC Distribusi</div>
                            <div class="text-sm font-semibold text-slate-700 mt-0.5">{{ item.nama_pic || '-' }}</div>
                            <div class="mt-2 flex items-center gap-1.5 text-xs text-slate-600">
                                <Phone class="h-3.5 w-3.5 text-emerald-600" />
                                <span>{{ item.telepon_pic || '-' }}</span>
                            </div>
                        </div>

                        <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50">
                            <div class="text-xs font-bold text-slate-800">Kepala Satuan / Kader</div>
                            <div class="text-sm font-semibold text-slate-700 mt-0.5">{{ item.nama_kepala || '-' }}</div>
                            <div class="mt-2 flex items-center gap-1.5 text-xs text-slate-600">
                                <Phone class="h-3.5 w-3.5 text-blue-600" />
                                <span>{{ item.telepon_kepala || '-' }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Alamat & Lokasi -->
                <div class="space-y-2">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-slate-600">Alamat Lengkap</h4>
                    <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50 flex items-start gap-2.5">
                        <MapPin class="h-4 w-4 text-emerald-600 mt-0.5 shrink-0" />
                        <div class="text-xs text-slate-700 leading-relaxed">
                            {{ item.alamat_lengkap || `${item.desa_kelurahan}, ${item.kecamatan}` }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex justify-end">
                <button
                    type="button"
                    @click="$emit('close')"
                    class="w-full sm:w-auto px-4 py-2 rounded-xl bg-slate-200 text-slate-700 font-bold text-xs hover:bg-slate-300 transition-colors cursor-pointer"
                >
                    Tutup
                </button>
            </div>
        </div>
        </div>
    </Teleport>
</template>
