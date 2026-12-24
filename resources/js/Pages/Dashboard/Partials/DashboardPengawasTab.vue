<script setup>
import { ref, computed, watch } from "vue";
import { Link, useForm, router } from "@inertiajs/vue3";
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import CardContent from "@/Components/ui/CardContent.vue";
import {
    User,
    Edit3,
    MapPin,
    AlertCircle,
    ArrowRight,
    UserCheck,
    Save,
    X,
    Loader2,
} from "lucide-vue-next";
import { formatTanggalIndo, formatTanggalWaktuIndo } from "@/lib/utils";
import { useToast } from "@/Services/toast";

const toast = useToast();

const props = defineProps({
    title: {
        type: String,
        required: true,
    },
    role: {
        type: String,
        required: true,
    },
    type: {
        type: String,
        default: "gizi", // 'gizi' | 'keuangan'
    },
    petugas: {
        type: Object,
        default: null,
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    canManageSuperadmin: {
        type: Boolean,
        default: false,
    },
    eligibleUsers: {
        type: Array,
        default: () => [],
    },
    assignUrl: {
        type: String,
        default: "",
    },
});

const selectedAssignUserId = ref("");
const assigningUser = ref(false);
const isEditingPetugas = ref(false);

const formPetugas = useForm({
    action_type: "update_petugas",
    nama: props.petugas?.nama || "",
    nik: props.petugas?.nik || "",
    email: props.petugas?.email || "",
    no_telp: props.petugas?.no_telp || "",
    jenis_kelamin: props.petugas?.jenis_kelamin || "L",
    tempat_lahir: props.petugas?.tempat_lahir || "",
    tanggal_lahir: props.petugas?.tanggal_lahir
        ? String(props.petugas.tanggal_lahir).substring(0, 10)
        : "",
    alamat: props.petugas?.alamat || "",
    jam_kerja: props.petugas?.jam_kerja || "07.00 - 16.00",
    jenis_bank: props.petugas?.jenis_bank || "BNI",
    nomor_rekening: props.petugas?.nomor_rekening || "",
    gaji_harian_bgn: props.petugas?.gaji_harian_bgn ?? 0,
    bonus_harian_mitra: props.petugas?.bonus_harian_mitra ?? 0,
    iuran_bpjs_tk: props.petugas?.iuran_bpjs_tk ?? 0,
    status: props.petugas?.status || "Aktif",
});

function syncFormFromPetugas(p) {
    formPetugas.action_type = "update_petugas";
    formPetugas.nama = p?.nama || "";
    formPetugas.nik = p?.nik || "";
    formPetugas.email = p?.email || "";
    formPetugas.no_telp = p?.no_telp || "";
    formPetugas.jenis_kelamin = p?.jenis_kelamin || "L";
    formPetugas.tempat_lahir = p?.tempat_lahir || "";
    formPetugas.tanggal_lahir = p?.tanggal_lahir
        ? String(p.tanggal_lahir).substring(0, 10)
        : "";
    formPetugas.alamat = p?.alamat || "";
    formPetugas.jam_kerja = p?.jam_kerja || "07.00 - 16.00";
    formPetugas.jenis_bank = p?.jenis_bank || "BNI";
    formPetugas.nomor_rekening = p?.nomor_rekening || "";
    formPetugas.gaji_harian_bgn = p?.gaji_harian_bgn ?? 0;
    formPetugas.bonus_harian_mitra = p?.bonus_harian_mitra ?? 0;
    formPetugas.iuran_bpjs_tk = p?.iuran_bpjs_tk ?? 0;
    formPetugas.status = p?.status || "Aktif";
}

watch(
    () => props.petugas,
    (newPetugas) => {
        if (!isEditingPetugas.value) {
            syncFormFromPetugas(newPetugas);
        }
    },
    { deep: true }
);

function startEditPetugas() {
    syncFormFromPetugas(props.petugas);
    formPetugas.clearErrors();
    isEditingPetugas.value = true;
}

function cancelEditPetugas() {
    isEditingPetugas.value = false;
    formPetugas.clearErrors();
}

function normalizePhone62(raw) {
    const digits = String(raw || "").replace(/\D+/g, "");
    if (!digits) return "";
    if (digits.startsWith("08")) return "62" + digits.slice(1);
    if (digits.startsWith("8")) return "62" + digits;
    if (digits.startsWith("62")) return digits;
    return "62" + digits.replace(/^0+/, "");
}

function formatPlus62(raw) {
    const norm = normalizePhone62(raw);
    return norm ? `+${norm}` : "";
}

function handlePengawasPhoneInput(e) {
    formPetugas.no_telp = normalizePhone62(e?.target?.value ?? "");
}

function submitEditPetugas() {
    if (!props.assignUrl) return;
    formPetugas.no_telp = normalizePhone62(formPetugas.no_telp);
    formPetugas.action_type = "update_petugas";
    formPetugas.put(props.assignUrl, {
        preserveScroll: true,
        onSuccess: () => {
            isEditingPetugas.value = false;
        },
        onError: (errors) => {
            const firstErr = Object.values(errors || {})[0] || "Gagal menyimpan perubahan data Pengawas.";
            toast.error(String(firstErr));
        },
    });
}

function submitAssignUser() {
    if (!props.assignUrl || !selectedAssignUserId.value || assigningUser.value) {
        return;
    }
    assigningUser.value = true;
    router.put(
        props.assignUrl,
        {
            action_type: "assign_user",
            user_id: Number(selectedAssignUserId.value),
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedAssignUserId.value = "";
            },
            onFinish: () => {
                assigningUser.value = false;
            },
        }
    );
}

// User Initials
const initials = computed(() => {
    if (!props.petugas?.nama) return "PG";
    const words = props.petugas.nama.trim().split(" ");
    if (words.length >= 2) {
        return (words[0].charAt(0) + words[1].charAt(0)).toUpperCase();
    }
    return props.petugas.nama.substring(0, 2).toUpperCase();
});

// Currency Formatter
function formatRupiah(val) {
    if (val === null || val === undefined || isNaN(val)) return "Rp 0";
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0,
    }).format(val);
}
</script>

<template>
    <div class="space-y-4">
        <!-- Panel Penetapan Pengguna untuk Superadmin -->
        <div
            v-if="canManageSuperadmin && assignUrl"
            class="bg-white border border-slate-200 rounded-xl p-4 sm:p-5 flex flex-col lg:flex-row lg:items-end justify-between gap-4"
        >
            <div class="space-y-1 flex-1">
                <label
                    :for="`assign_pengawas_${type}`"
                    class="text-xs font-bold text-slate-900 flex items-center gap-1.5"
                >
                    <UserCheck class="h-4 w-4 text-blue-600 shrink-0" aria-hidden="true" />
                    <span>Pilih {{ title }} dari Pengguna Tersedia</span>
                </label>
                <p class="text-xs text-slate-600">
                    Hanya menampilkan akun non-superadmin yang belum tertaut di Unit SPPG lain.
                </p>
                <select
                    :id="`assign_pengawas_${type}`"
                    v-model="selectedAssignUserId"
                    class="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-xs sm:text-sm text-slate-900 mt-1.5"
                >
                    <option value="">-- Pilih Pengguna sebagai {{ role }} --</option>
                    <option
                        v-for="cand in eligibleUsers"
                        :key="cand.id"
                        :value="String(cand.id)"
                    >
                        {{ cand.nama }} ({{ cand.email }}){{ cand.unit_sppg_id ? " - Anggota unit ini" : " - Belum tertaut SPPG" }}
                    </option>
                </select>
            </div>
            <button
                type="button"
                @click="submitAssignUser"
                :disabled="!selectedAssignUserId || assigningUser"
                class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shrink-0 cursor-pointer disabled:opacity-50"
            >
                <Loader2 v-if="assigningUser" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                <UserCheck v-else class="h-3.5 w-3.5" aria-hidden="true" />
                <span>{{ assigningUser ? "Menetapkan..." : `Tetapkan ${title}` }}</span>
            </button>
        </div>

        <!-- ================= KONDISI 1: JIKA PETUGAS BELUM DITENTUKAN ================= -->
        <div v-if="!petugas" class="w-full">
            <Card className="w-full bg-white border-slate-200 overflow-hidden shadow-2xs">
                <div class="p-8 sm:p-12 text-center max-w-2xl mx-auto">
                    <div
                        class="w-16 h-16 rounded-full mx-auto flex items-center justify-center mb-4 shadow-md bg-gradient-to-tr from-slate-400 to-slate-500 text-white"
                    >
                        <User class="h-8 w-8" />
                    </div>

                    <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200 mb-3">
                        <AlertCircle class="h-3.5 w-3.5 text-amber-600" />
                        <span>Belum Ditentukan</span>
                    </div>

                    <h3 class="text-lg font-bold text-slate-900 tracking-tight">
                        Data {{ title }} Belum Ditentukan
                    </h3>
                    <p class="text-xs text-slate-500 mt-2 leading-relaxed">
                        Saat ini belum ada personil yang ditugaskan sebagai
                        <strong class="text-slate-700 font-semibold">{{ role }}</strong>
                        di unit SPPG ini. {{ canManageSuperadmin ? "Gunakan pemilih pengguna di atas untuk menetapkan personil dari daftar pengguna yang belum tertaut ke unit lain." : "Anda dapat menetapkan atau mengubah jabatan personil melalui menu Daftar Petugas." }}
                    </p>

                    <div v-if="!canManageSuperadmin" class="mt-6 flex items-center justify-center">
                        <Link
                            :href="route('petugas.index')"
                            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-xs font-semibold bg-primary hover:bg-primary/90 text-white shadow-xs transition-colors cursor-pointer"
                        >
                            <span>Buka Daftar Petugas</span>
                            <ArrowRight class="h-3.5 w-3.5" />
                        </Link>
                    </div>
                </div>
            </Card>
        </div>

        <!-- ================= KONDISI 2: JIKA PETUGAS SUDAH ADA (FULL WIDTH KIRI KANAN) ================= -->
        <div v-else class="w-full">
            <!-- Detail Lengkap Biodata Pengawas (Full Width) -->
            <Card className="w-full bg-white border-slate-200 flex flex-col justify-between">
                <div>
                    <!-- Card Header: Avatar Bundar, Nama Lengkap, Subtitle, & Tombol Aksi -->
                    <CardHeader className="border-b border-slate-100 pb-4">
                        <div class="flex items-center justify-between gap-3 flex-wrap">
                            <div class="flex items-center gap-4 min-w-0">
                                <div
                                    class="h-16 w-16 rounded-full bg-gradient-to-tr from-blue-600 to-indigo-600 text-white flex items-center justify-center text-xl font-extrabold shadow-md shrink-0"
                                >
                                    {{ initials }}
                                </div>

                                <div class="min-w-0">
                                    <CardTitle className="text-base sm:text-lg font-bold text-slate-900 break-words leading-snug">
                                        {{ petugas.nama }}
                                    </CardTitle>
                                    <CardDescription class="text-xs mt-0.5">
                                        {{ role }} &bull; {{ isEditingPetugas ? "Mode Edit Data" : "Informasi Lengkap" }}
                                    </CardDescription>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                                <template v-if="canManageSuperadmin && assignUrl">
                                    <button
                                        v-if="!isEditingPetugas"
                                        type="button"
                                        @click="startEditPetugas"
                                        class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 font-medium border border-slate-300 text-slate-700 hover:bg-slate-50 px-3 py-1.5 rounded-lg text-xs transition-colors cursor-pointer min-h-[38px]"
                                    >
                                        <Edit3 class="h-3.5 w-3.5 text-primary" />
                                        <span>Edit Data {{ title }}</span>
                                    </button>
                                    <template v-else>
                                        <button
                                            type="button"
                                            @click="cancelEditPetugas"
                                            :disabled="formPetugas.processing"
                                            class="inline-flex items-center gap-1.5 font-medium border border-slate-300 text-slate-700 hover:bg-slate-50 px-3 py-1.5 rounded-lg text-xs transition-colors cursor-pointer min-h-[38px]"
                                        >
                                            <X class="h-3.5 w-3.5" />
                                            <span>Batal</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="submitEditPetugas"
                                            :disabled="formPetugas.processing"
                                            class="inline-flex items-center gap-1.5 font-semibold bg-blue-600 hover:bg-blue-700 text-white px-3.5 py-1.5 rounded-lg text-xs transition-colors cursor-pointer min-h-[38px] disabled:opacity-50"
                                        >
                                            <Loader2 v-if="formPetugas.processing" class="h-3.5 w-3.5 animate-spin" />
                                            <Save v-else class="h-3.5 w-3.5" />
                                            <span>{{ formPetugas.processing ? "Menyimpan..." : "Simpan Perubahan" }}</span>
                                        </button>
                                    </template>
                                </template>
                                <Link
                                    v-else
                                    :href="route('petugas.index')"
                                    class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 font-medium border border-slate-300 text-slate-700 hover:bg-slate-50 px-3 py-1.5 rounded-lg text-xs transition-colors cursor-pointer min-h-[38px]"
                                >
                                    <Edit3 class="h-3.5 w-3.5 text-primary" />
                                    <span>Kelola di Daftar Petugas</span>
                                </Link>
                            </div>
                        </div>
                    </CardHeader>

                    <!-- Card Content: Form Edit atau Grid Kotak Identitas -->
                    <CardContent className="p-6">
                        <form v-if="isEditingPetugas" @submit.prevent="submitEditPetugas" class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                            <div class="space-y-1.5">
                                <label :for="`pengawas_nama_${type}`" class="font-semibold text-slate-800 block">Nama Lengkap *</label>
                                <input :id="`pengawas_nama_${type}`" v-model="formPetugas.nama" type="text" required class="w-full h-10 px-3 rounded-lg border border-slate-300 text-slate-900" />
                                <p v-if="formPetugas.errors.nama" class="text-rose-700 font-medium">{{ formPetugas.errors.nama }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <label :for="`pengawas_nik_${type}`" class="font-semibold text-slate-800 block">NIK (16 Digit)</label>
                                <input :id="`pengawas_nik_${type}`" v-model="formPetugas.nik" type="text" maxlength="16" @input="formPetugas.nik = formPetugas.nik.replace(/\D/g, '').slice(0, 16)" class="w-full h-10 px-3 rounded-lg border border-slate-300 font-mono text-slate-900" />
                                <p v-if="formPetugas.errors.nik" class="text-rose-700 font-medium">{{ formPetugas.errors.nik }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <label :for="`pengawas_email_${type}`" class="font-semibold text-slate-800 block">Email</label>
                                <input :id="`pengawas_email_${type}`" v-model="formPetugas.email" type="email" class="w-full h-10 px-3 rounded-lg border border-slate-300 text-slate-900" />
                                <p v-if="formPetugas.errors.email" class="text-rose-700 font-medium">{{ formPetugas.errors.email }}</p>
                            </div>
                            <div class="space-y-1.5">
                                <label :for="`pengawas_telp_${type}`" class="font-semibold text-slate-800 block">Nomor Telepon</label>
                                <input
                                    :id="`pengawas_telp_${type}`"
                                    :value="formatPlus62(formPetugas.no_telp)"
                                    @input="handlePengawasPhoneInput"
                                    type="text"
                                    placeholder="+6281234567890"
                                    class="w-full h-10 px-3 rounded-lg border border-slate-300 text-slate-900"
                                />
                            </div>
                            <div class="space-y-1.5">
                                <label :for="`pengawas_jk_${type}`" class="font-semibold text-slate-800 block">Jenis Kelamin</label>
                                <select :id="`pengawas_jk_${type}`" v-model="formPetugas.jenis_kelamin" class="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-slate-900">
                                    <option value="L">Laki-laki</option>
                                    <option value="P">Perempuan</option>
                                </select>
                            </div>
                            <div class="space-y-1.5">
                                <label :for="`pengawas_status_${type}`" class="font-semibold text-slate-800 block">Status Kepegawaian</label>
                                <select :id="`pengawas_status_${type}`" v-model="formPetugas.status" class="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-slate-900">
                                    <option value="Aktif">Aktif</option>
                                    <option value="Cuti">Cuti</option>
                                    <option value="Resign">Resign</option>
                                    <option value="Nonaktif">Nonaktif</option>
                                </select>
                            </div>
                            <div class="space-y-1.5">
                                <label :for="`pengawas_tpt_lahir_${type}`" class="font-semibold text-slate-800 block">Tempat Lahir</label>
                                <input :id="`pengawas_tpt_lahir_${type}`" v-model="formPetugas.tempat_lahir" type="text" class="w-full h-10 px-3 rounded-lg border border-slate-300 text-slate-900" />
                            </div>
                            <div class="space-y-1.5">
                                <label :for="`pengawas_tgl_lahir_${type}`" class="font-semibold text-slate-800 block">Tanggal Lahir</label>
                                <input :id="`pengawas_tgl_lahir_${type}`" v-model="formPetugas.tanggal_lahir" type="date" class="w-full h-10 px-3 rounded-lg border border-slate-300 text-slate-900" />
                            </div>
                            <div class="space-y-1.5">
                                <label :for="`pengawas_jam_${type}`" class="font-semibold text-slate-800 block">Jam Kerja Operasional</label>
                                <input :id="`pengawas_jam_${type}`" v-model="formPetugas.jam_kerja" type="text" class="w-full h-10 px-3 rounded-lg border border-slate-300 text-slate-900" />
                            </div>
                            <div class="space-y-1.5">
                                <label :for="`pengawas_bank_${type}`" class="font-semibold text-slate-800 block">Bank &amp; No. Rekening</label>
                                <div class="grid grid-cols-3 gap-2">
                                    <input :id="`pengawas_bank_${type}`" v-model="formPetugas.jenis_bank" type="text" placeholder="BNI" class="h-10 px-3 rounded-lg border border-slate-300 text-slate-900" />
                                    <input v-model="formPetugas.nomor_rekening" type="text" placeholder="Nomor Rekening" class="col-span-2 h-10 px-3 rounded-lg border border-slate-300 font-mono text-slate-900" />
                                </div>
                            </div>
                            <div class="space-y-1.5">
                                <label :for="`pengawas_gaji_${type}`" class="font-semibold text-slate-800 block">Gaji Harian BGN (Rp)</label>
                                <input :id="`pengawas_gaji_${type}`" v-model.number="formPetugas.gaji_harian_bgn" type="number" min="0" class="w-full h-10 px-3 rounded-lg border border-slate-300 text-slate-900" />
                            </div>
                            <div class="space-y-1.5">
                                <label :for="`pengawas_bonus_${type}`" class="font-semibold text-slate-800 block">Bonus Harian Mitra (Rp)</label>
                                <input :id="`pengawas_bonus_${type}`" v-model.number="formPetugas.bonus_harian_mitra" type="number" min="0" class="w-full h-10 px-3 rounded-lg border border-slate-300 text-slate-900" />
                            </div>
                            <div class="space-y-1.5 sm:col-span-2">
                                <label :for="`pengawas_bpjs_${type}`" class="font-semibold text-slate-800 block">Iuran BPJS Ketenagakerjaan / Bulan (Rp)</label>
                                <input :id="`pengawas_bpjs_${type}`" v-model.number="formPetugas.iuran_bpjs_tk" type="number" min="0" class="w-full h-10 px-3 rounded-lg border border-slate-300 text-slate-900" />
                            </div>
                            <div class="space-y-1.5 sm:col-span-2">
                                <label :for="`pengawas_alamat_${type}`" class="font-semibold text-slate-800 block">Alamat Domisili</label>
                                <textarea :id="`pengawas_alamat_${type}`" v-model="formPetugas.alamat" rows="2" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-slate-900"></textarea>
                            </div>
                        </form>
                        <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                        <!-- NIK -->
                        <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-100">
                            <span class="text-slate-500 font-medium block">NIK</span>
                            <span class="text-sm font-semibold text-slate-900">
                                {{ petugas.nik || "-" }}
                            </span>
                        </div>

                        <!-- NIP / Jam Kerja -->
                        <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-100">
                            <span class="text-slate-500 font-medium block">Jam Kerja Operasional</span>
                            <span class="text-sm font-semibold text-slate-900">
                                {{ petugas.jam_kerja || "-" }}
                            </span>
                        </div>

                        <!-- Email -->
                        <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-100">
                            <span class="text-slate-500 font-medium block">Email</span>
                            <span class="text-sm font-semibold text-slate-900 truncate block">
                                {{ petugas.email || "-" }}
                            </span>
                        </div>

                        <!-- Nomor Telepon -->
                        <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-100">
                            <span class="text-slate-500 font-medium block">Nomor Telepon</span>
                            <span class="text-sm font-semibold text-slate-900">
                                {{ formatPlus62(petugas.no_telp) || "-" }}
                            </span>
                        </div>

                        <!-- Tempat, Tanggal Lahir -->
                        <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-100">
                            <span class="text-slate-500 font-medium block">Tempat, Tanggal Lahir</span>
                            <span class="text-sm font-semibold text-slate-900">
                                {{ petugas.tempat_lahir ? `${petugas.tempat_lahir}, ` : "" }}{{ formatTanggalIndo(petugas.tanggal_lahir) }}
                            </span>
                        </div>

                        <!-- Usia / Umur -->
                        <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-100">
                            <span class="text-slate-500 font-medium block">Usia / Umur</span>
                            <span class="text-sm font-semibold text-slate-900">
                                {{ petugas.umur ? `${petugas.umur} Tahun` : "-" }}
                            </span>
                        </div>

                        <!-- Jenis Kelamin -->
                        <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-100">
                            <span class="text-slate-500 font-medium block">Jenis Kelamin</span>
                            <span class="text-sm font-semibold text-slate-900">
                                {{ petugas.jenis_kelamin === "L" ? "Laki-laki" : (petugas.jenis_kelamin === "P" ? "Perempuan" : "-") }}
                            </span>
                        </div>

                        <!-- Jabatan / Penugasan -->
                        <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-100">
                            <span class="text-slate-500 font-medium block">Jabatan / Penugasan</span>
                            <span class="text-sm font-semibold text-slate-900">
                                {{ petugas.jabatan || role }}
                            </span>
                        </div>

                        <!-- Status Kepegawaian -->
                        <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-100">
                            <span class="text-slate-500 font-medium block">Status Kepegawaian</span>
                            <span class="text-sm font-semibold text-slate-900">
                                {{ petugas.status || "Aktif" }}
                            </span>
                        </div>

                        <!-- Rekening Bank -->
                        <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-100">
                            <span class="text-slate-500 font-medium block">Rekening Bank</span>
                            <span class="text-sm font-semibold text-slate-900 font-mono">
                                {{ petugas.jenis_bank || "BNI" }} - {{ petugas.nomor_rekening || "-" }}
                            </span>
                        </div>

                        <!-- Gaji Harian BGN & Bonus Mitra -->
                        <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-100">
                            <span class="text-slate-500 font-medium block">Honor Harian</span>
                            <span class="text-sm font-semibold text-slate-900">
                                BGN: {{ formatRupiah(petugas.gaji_harian_bgn) }} • Mitra: {{ formatRupiah(petugas.bonus_harian_mitra) }}
                            </span>
                        </div>

                        <!-- Iuran BPJS Ketenagakerjaan -->
                        <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-100">
                            <span class="text-slate-500 font-medium block">Iuran BPJS Ketenagakerjaan</span>
                            <span class="text-sm font-semibold text-slate-900">
                                {{ formatRupiah(petugas.iuran_bpjs_tk) }} / bulan
                            </span>
                        </div>

                        <!-- Terdaftar Pada -->
                        <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-100">
                            <span class="text-slate-500 font-medium block">Terdaftar Pada</span>
                            <span class="text-sm font-semibold text-slate-900">
                                {{ formatTanggalWaktuIndo(petugas.created_at) }}
                            </span>
                        </div>

                        <!-- Terakhir Diperbarui -->
                        <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-100">
                            <span class="text-slate-500 font-medium block">Terakhir Diperbarui</span>
                            <span class="text-sm font-semibold text-slate-900">
                                {{ formatTanggalWaktuIndo(petugas.updated_at || petugas.created_at) }}
                            </span>
                        </div>
                    </div>

                    <!-- Kotak Alamat Domisili Sama Persis Seperti Kepala SPPG -->
                    <div v-if="!isEditingPetugas" class="mt-4 p-4 rounded-lg bg-slate-50 border border-slate-100 space-y-2">
                        <div class="flex items-center gap-1.5 text-slate-500">
                            <MapPin class="h-3.5 w-3.5 text-primary shrink-0" />
                            <span class="text-xs text-slate-500 font-semibold uppercase tracking-wider text-[11px]">
                                Alamat Domisili
                            </span>
                        </div>
                        <div class="text-xs sm:text-sm font-semibold text-slate-800 leading-relaxed">
                            <span>{{ petugas.alamat || "-" }}</span>
                        </div>
                    </div>
                </CardContent>
            </div>
        </Card>
    </div>
    </div>
</template>
