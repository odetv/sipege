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
    Building2,
    Edit3,
    Save,
    X,
    Loader2,
    AlertCircle,
    AlertTriangle,
    MapPin,
    Phone,
    Mail,
    User,
    FileBadge2,
} from "lucide-vue-next";
import {
    getProvinces,
    getRegencies,
    getDistricts,
    getVillages,
    formatWilayahName,
    formatKabupatenName,
} from "@/Services/wilayah";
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

const provincesList = ref([]);
const isProvincesLoading = ref(false);
const isRegLoading = ref(false);
const isDistLoading = ref(false);
const isVillLoading = ref(false);
const selectedProvId = ref("");
const selectedRegId = ref("");
const selectedDistId = ref("");
const regencies = ref([]);
const districts = ref([]);
const villages = ref([]);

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

function handleYayasanPhoneInput(e) {
    const raw = String(e?.target?.value ?? "");
    const norm = normalizePhone62(raw);
    form.yayasan_no_telp = norm;
    clearError("yayasan_no_telp");
}

const form = useForm({
    yayasan_id: props.unitSppg?.yayasan_id || "",
    yayasan_nama: props.unitSppg?.yayasan_nama || props.unitSppg?.nama_yayasan || "",
    yayasan_nama_ketua: props.unitSppg?.yayasan_nama_ketua || "",
    yayasan_npwp: props.unitSppg?.yayasan_npwp || "",
    yayasan_nib: props.unitSppg?.yayasan_nib || "",
    yayasan_provinsi: props.unitSppg?.yayasan_provinsi || "",
    yayasan_kabupaten: props.unitSppg?.yayasan_kabupaten || "",
    yayasan_kecamatan: props.unitSppg?.yayasan_kecamatan || "",
    yayasan_desa_kelurahan: props.unitSppg?.yayasan_desa_kelurahan || "",
    yayasan_alamat_lengkap: props.unitSppg?.yayasan_alamat_lengkap || "",
    yayasan_kode_pos: props.unitSppg?.yayasan_kode_pos || "",
    yayasan_no_telp: normalizePhone62(props.unitSppg?.yayasan_no_telp || ""),
    yayasan_email: props.unitSppg?.yayasan_email || "",
});

watch(
    () => props.unitSppg,
    (u) => {
        if (!u || isEditing.value) return;
        form.yayasan_id = u.yayasan_id || "";
        form.yayasan_nama = u.yayasan_nama || u.nama_yayasan || "";
        form.yayasan_nama_ketua = u.yayasan_nama_ketua || "";
        form.yayasan_npwp = u.yayasan_npwp || "";
        form.yayasan_nib = u.yayasan_nib || "";
        form.yayasan_provinsi = u.yayasan_provinsi || "";
        form.yayasan_kabupaten = u.yayasan_kabupaten || "";
        form.yayasan_kecamatan = u.yayasan_kecamatan || "";
        form.yayasan_desa_kelurahan = u.yayasan_desa_kelurahan || "";
        form.yayasan_alamat_lengkap = u.yayasan_alamat_lengkap || "";
        form.yayasan_kode_pos = u.yayasan_kode_pos || "";
        form.yayasan_no_telp = normalizePhone62(u.yayasan_no_telp || "");
        form.yayasan_email = u.yayasan_email || "";
    },
    { deep: true }
);

const missingFields = computed(() => {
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

const fullAddressView = computed(() => {
    const u = props.unitSppg || {};
    const wilayah = [
        u.yayasan_desa_kelurahan ? `Kel. ${u.yayasan_desa_kelurahan}` : "",
        u.yayasan_kecamatan ? `Kec. ${u.yayasan_kecamatan}` : "",
        u.yayasan_kabupaten ? formatKabupatenName(u.yayasan_kabupaten) : "",
        u.yayasan_provinsi || "",
    ]
        .filter(Boolean)
        .join(", ");
    const base = [u.yayasan_alamat_lengkap, wilayah].filter(Boolean).join(", ");
    return u.yayasan_kode_pos ? `${base} ${u.yayasan_kode_pos}` : base || "-";
});

function getError(field) {
    return form.errors[field] || clientErrors.value[field] || "";
}

function clearError(field) {
    if (clientErrors.value[field]) delete clientErrors.value[field];
    if (form.errors[field]) form.clearErrors(field);
}

async function ensureProvincesLoaded() {
    if (provincesList.value.length > 0) return;
    isProvincesLoading.value = true;
    provincesList.value = await getProvinces();
    isProvincesLoading.value = false;
}

async function startEdit() {
    clientErrors.value = {};
    form.clearErrors();
    isEditing.value = true;
    await ensureProvincesLoaded();

    if (form.yayasan_provinsi && provincesList.value.length > 0) {
        const matchedProv = provincesList.value.find(
            (p) => p.name.toLowerCase() === form.yayasan_provinsi.toLowerCase()
        );
        if (matchedProv) {
            selectedProvId.value = matchedProv.id;
            isRegLoading.value = true;
            regencies.value = await getRegencies(matchedProv.id);
            isRegLoading.value = false;

            const matchedReg = regencies.value.find(
                (r) =>
                    r.name.toLowerCase() === form.yayasan_kabupaten.toLowerCase() ||
                    formatKabupatenName(r.name).toLowerCase() ===
                        form.yayasan_kabupaten.toLowerCase()
            );
            if (matchedReg) {
                selectedRegId.value = matchedReg.id;
                isDistLoading.value = true;
                districts.value = await getDistricts(matchedReg.id);
                isDistLoading.value = false;

                const matchedDist = districts.value.find(
                    (d) =>
                        d.name.toLowerCase() === form.yayasan_kecamatan.toLowerCase()
                );
                if (matchedDist) {
                    selectedDistId.value = matchedDist.id;
                    isVillLoading.value = true;
                    villages.value = await getVillages(matchedDist.id);
                    isVillLoading.value = false;
                }
            }
        }
    }
}

function cancelEdit() {
    isEditing.value = false;
    clientErrors.value = {};
    form.clearErrors();
    form.reset();
}

async function handleProvChange(e) {
    const provId = e.target.value;
    selectedProvId.value = provId;
    const prov = provincesList.value.find((p) => p.id === provId);
    form.yayasan_provinsi = prov ? formatWilayahName(prov.name) : "";
    form.yayasan_kabupaten = "";
    form.yayasan_kecamatan = "";
    form.yayasan_desa_kelurahan = "";
    selectedRegId.value = "";
    selectedDistId.value = "";
    regencies.value = [];
    districts.value = [];
    villages.value = [];
    clearError("yayasan_provinsi");

    if (provId) {
        isRegLoading.value = true;
        regencies.value = await getRegencies(provId);
        isRegLoading.value = false;
    }
}

async function handleRegChange(e) {
    const regId = e.target.value;
    selectedRegId.value = regId;
    const reg = regencies.value.find((r) => r.id === regId);
    form.yayasan_kabupaten = reg ? formatKabupatenName(reg.name) : "";
    form.yayasan_kecamatan = "";
    form.yayasan_desa_kelurahan = "";
    selectedDistId.value = "";
    districts.value = [];
    villages.value = [];
    clearError("yayasan_kabupaten");

    if (regId) {
        isDistLoading.value = true;
        districts.value = await getDistricts(regId);
        isDistLoading.value = false;
    }
}

async function handleDistChange(e) {
    const distId = e.target.value;
    selectedDistId.value = distId;
    const dist = districts.value.find((d) => d.id === distId);
    form.yayasan_kecamatan = dist ? formatWilayahName(dist.name) : "";
    form.yayasan_desa_kelurahan = "";
    villages.value = [];
    clearError("yayasan_kecamatan");

    if (distId) {
        isVillLoading.value = true;
        villages.value = await getVillages(distId);
        isVillLoading.value = false;
    }
}

function handleVillChange(e) {
    form.yayasan_desa_kelurahan = e.target.value || "";
    clearError("yayasan_desa_kelurahan");
}

function submitYayasan() {
    clientErrors.value = {};
    const required = [
        ["yayasan_id", "ID Yayasan wajib diisi."],
        ["yayasan_nama", "Nama Mitra/Yayasan wajib diisi."],
        ["yayasan_nama_ketua", "Nama Ketua wajib diisi."],
        ["yayasan_npwp", "NPWP wajib diisi."],
        ["yayasan_nib", "NIB wajib diisi."],
        ["yayasan_provinsi", "Provinsi wajib dipilih."],
        ["yayasan_kabupaten", "Kabupaten wajib dipilih."],
        ["yayasan_kecamatan", "Kecamatan wajib dipilih."],
        ["yayasan_desa_kelurahan", "Kelurahan/Desa wajib dipilih."],
        ["yayasan_alamat_lengkap", "Alamat lengkap wajib diisi."],
        ["yayasan_kode_pos", "Kode Pos wajib diisi (5 digit)."],
        ["yayasan_no_telp", "No. HP/Telepon wajib diisi."],
        ["yayasan_email", "Email wajib diisi."],
    ];
    for (const [k, msg] of required) {
        if (!String(form[k] || "").trim()) {
            clientErrors.value[k] = msg;
        }
    }
    if (form.yayasan_kode_pos && !/^\d{5}$/.test(String(form.yayasan_kode_pos).trim())) {
        clientErrors.value.yayasan_kode_pos = "Kode pos harus berupa 5 digit angka.";
    }
    if (Object.keys(clientErrors.value).length > 0) {
        toast.error("Mohon lengkapi semua kolom Identitas Yayasan.");
        return;
    }

    const targetUrl = props.submitUrl || route("dashboard.yayasan.update");
    form.put(targetUrl, {
        preserveScroll: true,
        onSuccess: () => {
            isEditing.value = false;
        },
        onError: () => {
            toast.error("Periksa kembali isian Identitas Yayasan.");
        },
    });
}
</script>

<template>
    <div class="space-y-4 sm:space-y-6">
        <div
            v-if="missingFields.length > 0 && !isEditing"
            class="rounded-xl border border-amber-300 bg-amber-50 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
        >
            <div class="flex items-start gap-3">
                <AlertTriangle class="h-5 w-5 text-amber-600 shrink-0 mt-0.5" />
                <div>
                    <p class="text-sm font-bold text-amber-900">
                        Data Yayasan Belum Lengkap ({{ missingFields.length }} kolom wajib)
                    </p>
                    <p class="text-xs text-amber-800 mt-0.5 leading-relaxed">
                        Kolom belum diisi: {{ missingFields.join(", ") }}. Data ini wajib dilengkapi dan digunakan sebagai Pihak Kesatu pada PKS Supplier.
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
                    <div class="h-10 w-10 rounded-xl bg-blue-50 border border-blue-100 flex items-center justify-center text-blue-600 shrink-0">
                        <Building2 class="h-5 w-5" />
                    </div>
                    <div>
                        <CardTitle class="text-base sm:text-lg text-slate-900">Data Yayasan</CardTitle>
                        <CardDescription class="text-xs sm:text-sm">
                            Data legalitas dan alamat resmi Yayasan pengelola SPPG
                        </CardDescription>
                    </div>
                </div>
                <div v-if="can('dashboard', 'update_unit')" class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                    <Button
                        v-if="!isEditing"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="startEdit"
                        className="flex items-center gap-1.5 font-medium border-slate-300 text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                        <Edit3 class="h-3.5 w-3.5 text-primary" />
                        <span>Edit Data Yayasan</span>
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
                            @click="submitYayasan"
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
                        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-500">
                            <FileBadge2 class="h-3.5 w-3.5 text-blue-600" />
                            Legalitas Yayasan
                        </div>
                        <dl class="space-y-2.5 text-sm">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <dt class="text-xs text-slate-500">ID Yayasan</dt>
                                    <dd class="font-mono text-xs sm:text-sm font-semibold text-slate-900">{{ unitSppg?.yayasan_id || "-" }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500">Nama Mitra/Yayasan</dt>
                                    <dd class="font-semibold text-slate-900">{{ unitSppg?.yayasan_nama || unitSppg?.nama_yayasan || "-" }}</dd>
                                </div>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">Nama Ketua</dt>
                                <dd class="font-semibold text-slate-900 flex items-center gap-1.5">
                                    <User class="h-3.5 w-3.5 text-slate-400" />
                                    {{ unitSppg?.yayasan_nama_ketua || "-" }}
                                </dd>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                                <div>
                                    <dt class="text-xs text-slate-500">NPWP</dt>
                                    <dd class="font-mono text-xs sm:text-sm font-semibold text-slate-800">{{ unitSppg?.yayasan_npwp || "-" }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500">NIB</dt>
                                    <dd class="font-mono text-xs sm:text-sm font-semibold text-slate-800">{{ unitSppg?.yayasan_nib || "-" }}</dd>
                                </div>
                            </div>
                        </dl>
                    </div>

                    <div class="p-4 rounded-xl bg-slate-50/80 border border-slate-200/70 space-y-3">
                        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-500">
                            <MapPin class="h-3.5 w-3.5 text-emerald-600" />
                            Kontak &amp; Alamat Yayasan
                        </div>
                        <dl class="space-y-2.5 text-sm">
                            <div>
                                <dt class="text-xs text-slate-500">Alamat Lengkap</dt>
                                <dd class="font-medium text-slate-800 leading-relaxed">{{ fullAddressView }}</dd>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                                <div>
                                    <dt class="text-xs text-slate-500">No. HP/Telepon</dt>
                                    <dd class="font-semibold text-slate-900 flex items-center gap-1.5">
                                        <Phone class="h-3.5 w-3.5 text-slate-400" />
                                        {{ formatPlus62(unitSppg?.yayasan_no_telp) || "-" }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-slate-500">Email</dt>
                                    <dd class="font-semibold text-slate-900 flex items-center gap-1.5 break-all">
                                        <Mail class="h-3.5 w-3.5 text-slate-400 shrink-0" />
                                        {{ unitSppg?.yayasan_email || "-" }}
                                    </dd>
                                </div>
                            </div>
                        </dl>
                    </div>
                </div>

                <!-- EDIT MODE -->
                <form v-else @submit.prevent="submitYayasan" class="space-y-5">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <Label>ID Yayasan <span class="text-rose-500">*</span></Label>
                            <Input v-model="form.yayasan_id" @input="clearError('yayasan_id')" placeholder="Contoh: IEJ2G3" />
                            <p v-if="getError('yayasan_id')" class="text-xs text-rose-600 flex items-center gap-1">
                                <AlertCircle class="h-3.5 w-3.5" /> {{ getError('yayasan_id') }}
                            </p>
                        </div>

                        <div class="space-y-1.5">
                            <Label>Nama Mitra/Yayasan <span class="text-rose-500">*</span></Label>
                            <Input v-model="form.yayasan_nama" @input="clearError('yayasan_nama')" placeholder="Contoh: Yayasan Pesantren Miftahul Ulum" />
                            <p v-if="getError('yayasan_nama')" class="text-xs text-rose-600 flex items-center gap-1">
                                <AlertCircle class="h-3.5 w-3.5" /> {{ getError('yayasan_nama') }}
                            </p>
                        </div>

                        <div class="space-y-1.5">
                            <Label>Nama Ketua <span class="text-rose-500">*</span></Label>
                            <Input v-model="form.yayasan_nama_ketua" @input="clearError('yayasan_nama_ketua')" placeholder="Nama Ketua Yayasan" />
                            <p v-if="getError('yayasan_nama_ketua')" class="text-xs text-rose-600 flex items-center gap-1">
                                <AlertCircle class="h-3.5 w-3.5" /> {{ getError('yayasan_nama_ketua') }}
                            </p>
                        </div>

                        <div class="space-y-1.5">
                            <Label>NPWP <span class="text-rose-500">*</span></Label>
                            <Input v-model="form.yayasan_npwp" @input="clearError('yayasan_npwp')" placeholder="Contoh: 0991610270908000" />
                            <p v-if="getError('yayasan_npwp')" class="text-xs text-rose-600 flex items-center gap-1">
                                <AlertCircle class="h-3.5 w-3.5" /> {{ getError('yayasan_npwp') }}
                            </p>
                        </div>

                        <div class="space-y-1.5">
                            <Label>NIB <span class="text-rose-500">*</span></Label>
                            <Input v-model="form.yayasan_nib" @input="clearError('yayasan_nib')" placeholder="Contoh: 1109250024982" />
                            <p v-if="getError('yayasan_nib')" class="text-xs text-rose-600 flex items-center gap-1">
                                <AlertCircle class="h-3.5 w-3.5" /> {{ getError('yayasan_nib') }}
                            </p>
                        </div>

                        <div class="space-y-1.5">
                            <Label>Provinsi <span class="text-rose-500">*</span></Label>
                            <Select :model-value="selectedProvId" @change="handleProvChange" :disabled="isProvincesLoading">
                                <option value="">{{ isProvincesLoading ? "Memuat..." : (form.yayasan_provinsi || "Pilih Provinsi") }}</option>
                                <option v-for="p in provincesList" :key="p.id" :value="p.id">{{ formatWilayahName(p.name) }}</option>
                            </Select>
                            <p v-if="getError('yayasan_provinsi')" class="text-xs text-rose-600">{{ getError('yayasan_provinsi') }}</p>
                        </div>

                        <div class="space-y-1.5">
                            <Label>Kabupaten/Kota <span class="text-rose-500">*</span></Label>
                            <Select :model-value="selectedRegId" @change="handleRegChange" :disabled="isRegLoading || !selectedProvId">
                                <option value="">{{ isRegLoading ? "Memuat..." : (form.yayasan_kabupaten || "Pilih Kabupaten/Kota") }}</option>
                                <option v-for="r in regencies" :key="r.id" :value="r.id">{{ formatKabupatenName(r.name) }}</option>
                            </Select>
                            <p v-if="getError('yayasan_kabupaten')" class="text-xs text-rose-600">{{ getError('yayasan_kabupaten') }}</p>
                        </div>

                        <div class="space-y-1.5">
                            <Label>Kecamatan <span class="text-rose-500">*</span></Label>
                            <Select :model-value="selectedDistId" @change="handleDistChange" :disabled="isDistLoading || !selectedRegId">
                                <option value="">{{ isDistLoading ? "Memuat..." : (form.yayasan_kecamatan || "Pilih Kecamatan") }}</option>
                                <option v-for="d in districts" :key="d.id" :value="d.id">{{ formatWilayahName(d.name) }}</option>
                            </Select>
                            <p v-if="getError('yayasan_kecamatan')" class="text-xs text-rose-600">{{ getError('yayasan_kecamatan') }}</p>
                        </div>

                        <div class="space-y-1.5">
                            <Label>Kelurahan/Desa <span class="text-rose-500">*</span></Label>
                            <Select :model-value="form.yayasan_desa_kelurahan" @change="handleVillChange" :disabled="isVillLoading || !selectedDistId">
                                <option value="">{{ isVillLoading ? "Memuat..." : (form.yayasan_desa_kelurahan || "Pilih Kelurahan/Desa") }}</option>
                                <option v-for="v in villages" :key="v.id" :value="formatWilayahName(v.name)">{{ formatWilayahName(v.name) }}</option>
                            </Select>
                            <p v-if="getError('yayasan_desa_kelurahan')" class="text-xs text-rose-600">{{ getError('yayasan_desa_kelurahan') }}</p>
                        </div>

                        <div class="space-y-1.5 md:col-span-2">
                            <Label>Alamat Lengkap <span class="text-rose-500">*</span></Label>
                            <textarea
                                v-model="form.yayasan_alamat_lengkap"
                                @input="clearError('yayasan_alamat_lengkap')"
                                rows="2"
                                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                                placeholder="Jalan, Dusun/Banjar, Desa, Kecamatan, Kabupaten, Provinsi"
                            ></textarea>
                            <p v-if="getError('yayasan_alamat_lengkap')" class="text-xs text-rose-600">{{ getError('yayasan_alamat_lengkap') }}</p>
                        </div>

                        <div class="space-y-1.5">
                            <Label>Kode Pos <span class="text-rose-500">*</span></Label>
                            <Input v-model="form.yayasan_kode_pos" maxlength="5" @input="clearError('yayasan_kode_pos')" placeholder="Contoh: 82262" />
                            <p v-if="getError('yayasan_kode_pos')" class="text-xs text-rose-600">{{ getError('yayasan_kode_pos') }}</p>
                        </div>

                        <div class="space-y-1.5">
                            <Label>No. HP/Telepon <span class="text-rose-500">*</span></Label>
                            <Input
                                :model-value="formatPlus62(form.yayasan_no_telp)"
                                @input="handleYayasanPhoneInput"
                                placeholder="+6282359395319"
                            />
                            <p class="text-[11px] text-slate-500">Format diawali +628xxxxx (tersimpan sebagai 628xxxxx)</p>
                            <p v-if="getError('yayasan_no_telp')" class="text-xs text-rose-600">{{ getError('yayasan_no_telp') }}</p>
                        </div>

                        <div class="space-y-1.5 md:col-span-2">
                            <Label>Email <span class="text-rose-500">*</span></Label>
                            <Input type="email" v-model="form.yayasan_email" @input="clearError('yayasan_email')" placeholder="yayasan@contoh.com" />
                            <p v-if="getError('yayasan_email')" class="text-xs text-rose-600">{{ getError('yayasan_email') }}</p>
                        </div>
                    </div>
                </form>
            </CardContent>
        </Card>
    </div>
</template>
