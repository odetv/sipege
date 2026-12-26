<script setup>
import { ref, computed, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import CardContent from "@/Components/ui/CardContent.vue";
import Button from "@/Components/ui/Button.vue";
import Input from "@/Components/ui/Input.vue";
import Label from "@/Components/ui/Label.vue";
import Select from "@/Components/ui/Select.vue";
import {
    Handshake,
    Edit3,
    Save,
    X,
    Loader2,
    AlertCircle,
    AlertTriangle,
    UserCheck,
    Phone,
    Mail,
    CreditCard,
} from "lucide-vue-next";
import { useToast } from "@/Services/toast";
import { usePermissions } from "@/Services/permissions";

const toast = useToast();
const { can } = usePermissions();

const props = defineProps({
    unitSppg: {
        type: Object,
        default: null,
    },
    submitUrl: {
        type: String,
        default: "",
    },
});

const isEditing = ref(false);
const clientErrors = ref({});

const jenisMitraOptions = ["Yayasan", "Perseorangan"];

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

function handleMitraPhoneInput(e) {
    const raw = String(e?.target?.value ?? "");
    form.mitra_no_telp = normalizePhone62(raw);
    clearError("mitra_no_telp");
}

const isLegalitasYayasan = computed(
    () => String(props.unitSppg?.jenis_legalitas || "Yayasan").toLowerCase() !== "perseorangan"
);

const missingYayasanFields = computed(() => {
    if (!isLegalitasYayasan.value) return [];
    const u = props.unitSppg || {};
    const checks = [
        ["yayasan_id", "ID Yayasan"],
        ["yayasan_nama", "Nama Mitra/Yayasan"],
        ["yayasan_nama_ketua", "Nama Ketua"],
        ["yayasan_npwp", "NPWP"],
        ["yayasan_nib", "NIB"],
        ["yayasan_provinsi", "Provinsi"],
        ["yayasan_kabupaten", "Kabupaten"],
        ["yayasan_kecamatan", "Kecamatan"],
        ["yayasan_desa_kelurahan", "Kelurahan/Desa"],
        ["yayasan_alamat_lengkap", "Alamat Lengkap"],
        ["yayasan_kode_pos", "Kode Pos"],
        ["yayasan_no_telp", "No. HP/Telepon"],
        ["yayasan_email", "Email"],
    ];
    return checks
        .filter(([key]) => !String(u[key] || "").trim())
        .map(([, label]) => label);
});

const mustCompleteYayasanFirst = computed(
    () => isLegalitasYayasan.value && missingYayasanFields.value.length > 0
);

const form = useForm({
    mitra_jenis_instansi:
        props.unitSppg?.mitra_jenis_instansi === "Perseorangan"
            ? "Perseorangan"
            : props.unitSppg?.jenis_legalitas === "Perseorangan"
              ? "Perseorangan"
              : "Yayasan",
    mitra_nama_instansi: props.unitSppg?.mitra_nama_instansi || props.unitSppg?.yayasan_nama || "",
    mitra_nama_pimpinan: props.unitSppg?.mitra_nama_pimpinan || "",
    mitra_nik: props.unitSppg?.mitra_nik || "",
    mitra_no_telp: normalizePhone62(props.unitSppg?.mitra_no_telp || ""),
    mitra_email: props.unitSppg?.mitra_email || "",
});

watch(
    () => props.unitSppg,
    (u) => {
        if (!u || isEditing.value) return;
        form.mitra_jenis_instansi =
            u.mitra_jenis_instansi === "Perseorangan"
                ? "Perseorangan"
                : u.jenis_legalitas === "Perseorangan"
                  ? "Perseorangan"
                  : "Yayasan";
        form.mitra_nama_instansi = u.mitra_nama_instansi || u.yayasan_nama || "";
        form.mitra_nama_pimpinan = u.mitra_nama_pimpinan || "";
        form.mitra_nik = u.mitra_nik || "";
        form.mitra_no_telp = normalizePhone62(u.mitra_no_telp || "");
        form.mitra_email = u.mitra_email || "";
    },
    { deep: true }
);

watch(
    () => form.mitra_jenis_instansi,
    (jenis) => {
        if (jenis === "Yayasan") {
            form.mitra_nama_instansi = props.unitSppg?.yayasan_nama || "";
        } else if (form.mitra_nama_instansi === (props.unitSppg?.yayasan_nama || "")) {
            form.mitra_nama_instansi = "";
        }
        clearError("mitra_nama_instansi");
    }
);

const missingFields = computed(() => {
    const u = props.unitSppg || {};
    const checks = [
        ["mitra_jenis_instansi", "Jenis Mitra/Instansi"],
        ["mitra_nama_instansi", "Nama Mitra/Instansi"],
        ["mitra_nama_pimpinan", "Nama Pimpinan"],
        ["mitra_nik", "NIK"],
        ["mitra_no_telp", "No. HP/Telepon"],
        ["mitra_email", "Email"],
    ];
    return checks
        .filter(([key]) => !String(u[key] || "").trim())
        .map(([, label]) => label);
});

function getError(field) {
    return form.errors[field] || clientErrors.value[field] || "";
}

function clearError(field) {
    if (clientErrors.value[field]) delete clientErrors.value[field];
    if (form.errors[field]) form.clearErrors(field);
}

function startEdit() {
    if (mustCompleteYayasanFirst.value) {
        toast.warning("Silakan lengkapi Identitas Yayasan terlebih dahulu sebelum mengisi Identitas Mitra.");
        return;
    }
    clientErrors.value = {};
    form.clearErrors();
    isEditing.value = true;
}

function cancelEdit() {
    isEditing.value = false;
    clientErrors.value = {};
    form.clearErrors();
    form.reset();
}

function submitMitra() {
    clientErrors.value = {};
    const required = [
        ["mitra_jenis_instansi", "Jenis Mitra/Instansi wajib dipilih."],
        ["mitra_nama_instansi", "Nama Mitra/Instansi wajib diisi."],
        ["mitra_nama_pimpinan", "Nama Pimpinan wajib diisi."],
        ["mitra_nik", "NIK wajib diisi (16 digit)."],
        ["mitra_no_telp", "No. HP/Telepon wajib diisi."],
        ["mitra_email", "Email wajib diisi."],
    ];
    for (const [k, msg] of required) {
        if (!String(form[k] || "").trim()) {
            clientErrors.value[k] = msg;
        }
    }
    if (form.mitra_nik && !/^\d{16}$/.test(String(form.mitra_nik).trim())) {
        clientErrors.value.mitra_nik = "NIK harus tepat 16 digit angka.";
    }
    if (form.mitra_no_telp && !/^628\d{7,13}$/.test(String(form.mitra_no_telp).trim())) {
        clientErrors.value.mitra_no_telp = "No. HP/Telepon harus diawali +628 (contoh: +6281234567890).";
    }
    if (Object.keys(clientErrors.value).length > 0) {
        toast.error("Mohon lengkapi semua kolom Identitas Mitra SPPG.");
        return;
    }

    const targetUrl = props.submitUrl || route("dashboard.mitra.update");
    form.put(targetUrl, {
        preserveScroll: true,
        onSuccess: () => {
            isEditing.value = false;
        },
        onError: () => {
            toast.error("Periksa kembali isian Identitas Mitra SPPG.");
        },
    });
}
</script>

<template>
    <div class="space-y-4 sm:space-y-6">
        <div
            v-if="mustCompleteYayasanFirst"
            class="rounded-xl border border-rose-300 bg-rose-50 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
        >
            <div class="flex items-start gap-3">
                <AlertTriangle class="h-5 w-5 text-rose-600 shrink-0 mt-0.5" />
                <div>
                    <p class="text-sm font-bold text-rose-900">
                        Lengkapi Data Yayasan Terlebih Dahulu
                    </p>
                    <p class="text-xs text-rose-800 mt-0.5 leading-relaxed">
                        Karena Kerjasama Legalitas unit ini adalah <strong>Yayasan</strong>, Data Yayasan wajib dilengkapi lebih dulu sebelum mengisi Data Mitra.
                    </p>
                </div>
            </div>
        </div>

        <div
            v-else-if="missingFields.length > 0 && !isEditing"
            class="rounded-xl border border-amber-300 bg-amber-50 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
        >
            <div class="flex items-start gap-3">
                <AlertTriangle class="h-5 w-5 text-amber-600 shrink-0 mt-0.5" />
                <div>
                    <p class="text-sm font-bold text-amber-900">
                        Data Mitra SPPG Belum Lengkap ({{ missingFields.length }} kolom wajib)
                    </p>
                    <p class="text-xs text-amber-800 mt-0.5 leading-relaxed">
                        Kolom belum diisi: {{ missingFields.join(", ") }}. Nama Pimpinan Mitra digunakan sebagai penanda tangan Pihak Kesatu pada PKS Supplier.
                    </p>
                </div>
            </div>
            <Button
                v-if="can('dashboard', 'update_unit')"
                type="button"
                size="sm"
                @click="startEdit"
                class="bg-amber-600 hover:bg-amber-700 text-white shrink-0"
            >
                <Edit3 class="h-3.5 w-3.5 mr-1.5" />
                Lengkapi Sekarang
            </Button>
        </div>

        <Card class="border-slate-200 shadow-xs">
            <CardHeader class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div class="flex items-center gap-3">
                    <div class="h-10 w-10 rounded-xl bg-indigo-50 border border-indigo-100 flex items-center justify-center text-indigo-600 shrink-0">
                        <Handshake class="h-5 w-5" />
                    </div>
                    <div>
                        <CardTitle class="text-base sm:text-lg text-slate-900">Data Mitra SPPG</CardTitle>
                        <CardDescription class="text-xs sm:text-sm">
                            Data pimpinan &amp; perwakilan Mitra penerima Bantuan Pemerintah (Pihak Kesatu PKS)
                        </CardDescription>
                    </div>
                </div>
                <div v-if="can('dashboard', 'update_unit')" class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                    <Button
                        v-if="!isEditing"
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="mustCompleteYayasanFirst"
                        @click="startEdit"
                        className="flex items-center gap-1.5 font-medium border-slate-300 text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                        <Edit3 class="h-3.5 w-3.5 text-primary" />
                        <span>Edit Data Mitra</span>
                    </Button>
                    <template v-else>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="cancelEdit"
                            :disabled="form.processing"
                            className="flex items-center gap-1.5 text-slate-600 cursor-pointer"
                        >
                            <X class="h-3.5 w-3.5" />
                            <span>Batal</span>
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            @click="submitMitra"
                            :disabled="form.processing"
                            className="flex items-center gap-1.5 bg-primary text-white cursor-pointer"
                        >
                            <Loader2 v-if="form.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>Simpan Perubahan</span>
                        </Button>
                    </template>
                </div>
            </CardHeader>

            <CardContent class="pt-6">
                <!-- VIEW MODE -->
                <div v-if="!isEditing" class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div class="p-4 rounded-xl bg-slate-50/80 border border-slate-200/70 space-y-3">
                        <div class="text-xs font-bold uppercase tracking-wider text-slate-500">
                            Profil Instansi Mitra
                        </div>
                        <dl class="space-y-2.5 text-sm">
                            <div>
                                <dt class="text-xs text-slate-500">Jenis Mitra/Instansi</dt>
                                <dd class="font-semibold text-slate-900">{{ unitSppg?.mitra_jenis_instansi || "-" }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">Nama Mitra/Instansi</dt>
                                <dd class="font-semibold text-slate-900">{{ unitSppg?.mitra_nama_instansi || "-" }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div class="p-4 rounded-xl bg-slate-50/80 border border-slate-200/70 space-y-3">
                        <div class="text-xs font-bold uppercase tracking-wider text-slate-500">
                            Pimpinan &amp; Kontak Mitra
                        </div>
                        <dl class="space-y-2.5 text-sm">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <dt class="text-xs text-slate-500">Nama Pimpinan</dt>
                                    <dd class="font-semibold text-slate-900 flex items-center gap-1.5">
                                        <UserCheck class="h-3.5 w-3.5 text-indigo-500" />
                                        {{ unitSppg?.mitra_nama_pimpinan || "-" }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500">NIK</dt>
                                    <dd class="font-mono text-xs sm:text-sm font-semibold text-slate-800 flex items-center gap-1.5">
                                        <CreditCard class="h-3.5 w-3.5 text-slate-400" />
                                        {{ unitSppg?.mitra_nik || "-" }}
                                    </dd>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                                <div>
                                    <dt class="text-xs text-slate-500">No. HP/Telepon</dt>
                                    <dd class="font-semibold text-slate-900 flex items-center gap-1.5">
                                        <Phone class="h-3.5 w-3.5 text-slate-400" />
                                        {{ formatPlus62(unitSppg?.mitra_no_telp) || "-" }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500">Email</dt>
                                    <dd class="font-semibold text-slate-900 flex items-center gap-1.5 break-all">
                                        <Mail class="h-3.5 w-3.5 text-slate-400 shrink-0" />
                                        {{ unitSppg?.mitra_email || "-" }}
                                    </dd>
                                </div>
                            </div>
                        </dl>
                    </div>
                </div>

                <!-- EDIT MODE -->
                <form v-else @submit.prevent="submitMitra" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="space-y-1.5">
                        <Label>Jenis Mitra/Instansi <span class="text-rose-500">*</span></Label>
                        <Select v-model="form.mitra_jenis_instansi" @change="clearError('mitra_jenis_instansi')">
                            <option v-for="opt in jenisMitraOptions" :key="opt" :value="opt">{{ opt }}</option>
                        </Select>
                        <p v-if="getError('mitra_jenis_instansi')" class="text-xs text-rose-600 flex items-center gap-1">
                            <AlertCircle class="h-3.5 w-3.5" /> {{ getError('mitra_jenis_instansi') }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <Label>Nama Mitra/Instansi <span class="text-rose-500">*</span></Label>
                        <Select
                            v-if="form.mitra_jenis_instansi === 'Yayasan'"
                            v-model="form.mitra_nama_instansi"
                            @change="clearError('mitra_nama_instansi')"
                        >
                            <option v-if="unitSppg?.yayasan_nama" :value="unitSppg.yayasan_nama">
                                {{ unitSppg.yayasan_nama }}
                            </option>
                            <option v-else value="" disabled>
                                Isi Identitas Yayasan terlebih dahulu
                            </option>
                        </Select>
                        <Input
                            v-else
                            v-model="form.mitra_nama_instansi"
                            @input="clearError('mitra_nama_instansi')"
                            placeholder="Masukkan Nama Mitra / Perseorangan"
                        />
                        <p v-if="getError('mitra_nama_instansi')" class="text-xs text-rose-600 flex items-center gap-1">
                            <AlertCircle class="h-3.5 w-3.5" /> {{ getError('mitra_nama_instansi') }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <Label>Nama Pimpinan <span class="text-rose-500">*</span></Label>
                        <Input v-model="form.mitra_nama_pimpinan" @input="clearError('mitra_nama_pimpinan')" placeholder="Nama Pimpinan Mitra" />
                        <p v-if="getError('mitra_nama_pimpinan')" class="text-xs text-rose-600 flex items-center gap-1">
                            <AlertCircle class="h-3.5 w-3.5" /> {{ getError('mitra_nama_pimpinan') }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <Label>NIK <span class="text-rose-500">*</span></Label>
                        <Input v-model="form.mitra_nik" maxlength="16" @input="clearError('mitra_nik')" placeholder="16 digit NIK Pimpinan" />
                        <p v-if="getError('mitra_nik')" class="text-xs text-rose-600 flex items-center gap-1">
                            <AlertCircle class="h-3.5 w-3.5" /> {{ getError('mitra_nik') }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <Label>No. HP/Telepon <span class="text-rose-500">*</span></Label>
                        <Input
                            :model-value="formatPlus62(form.mitra_no_telp)"
                            @input="handleMitraPhoneInput"
                            placeholder="+6281239277813"
                        />
                        <p class="text-[11px] text-slate-500">Format diawali +628xxxxx (tersimpan sebagai 628xxxxx)</p>
                        <p v-if="getError('mitra_no_telp')" class="text-xs text-rose-600 flex items-center gap-1">
                            <AlertCircle class="h-3.5 w-3.5" /> {{ getError('mitra_no_telp') }}
                        </p>
                    </div>

                    <div class="space-y-1.5">
                        <Label>Email <span class="text-rose-500">*</span></Label>
                        <Input type="email" v-model="form.mitra_email" @input="clearError('mitra_email')" placeholder="pimpinan@contoh.com" />
                        <p v-if="getError('mitra_email')" class="text-xs text-rose-600 flex items-center gap-1">
                            <AlertCircle class="h-3.5 w-3.5" /> {{ getError('mitra_email') }}
                        </p>
                    </div>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
