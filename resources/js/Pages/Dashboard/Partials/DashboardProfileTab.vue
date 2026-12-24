<script setup>
import { ref, computed, watch } from "vue";
import { useForm, router } from "@inertiajs/vue3";
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import CardContent from "@/Components/ui/CardContent.vue";
import Button from "@/Components/ui/Button.vue";
import Input from "@/Components/ui/Input.vue";
import Label from "@/Components/ui/Label.vue";
import Select from "@/Components/ui/Select.vue";
import MapPicker from "@/Components/MapPicker.vue";
import {
    MapPin,
    Edit3,
    Save,
    X,
    Loader2,
    Copy,
    AlertCircle,
    CheckCircle2,
    UserCheck,
} from "lucide-vue-next";

import {
    getProvinces,
    getRegencies,
    getDistricts,
    getVillages,
    formatWilayahName,
    formatKabupatenName,
} from "@/Services/wilayah";
import { formatTanggalIndo, formatTanggalWaktuIndo } from "@/lib/utils";
import { useToast } from "@/Services/toast";
import { useNikChecker } from "@/Services/useNikChecker";

const toast = useToast();

const props = defineProps({
    user: {
        type: Object,
        default: () => ({}),
    },
    fullName: {
        type: String,
        required: true,
    },
    userInitials: {
        type: String,
        required: true,
    },
    domisiliFullAddress: {
        type: String,
        default: "",
    },
    submitUrl: {
        type: String,
        default: "/dashboard/user-profile",
    },
    allowAssignUser: {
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
    roleLabel: {
        type: String,
        default: "Kepala SPPG",
    },
});

const selectedAssignUserId = ref(props.user?.id ? String(props.user.id) : "");
const assigningUser = ref(false);
const profileCardTopRef = ref(null);

function scrollToProfileTop() {
    profileCardTopRef.value?.scrollIntoView({ behavior: "smooth", block: "start" });
}

function syncProfileFormFromUser(u) {
    formProfile.nik = u?.nik || "";
    formProfile.nip = u?.nip || "";
    formProfile.nama = u?.nama || "";
    formProfile.gelar_depan = u?.gelar_depan || "";
    formProfile.gelar_belakang = u?.gelar_belakang || "";
    formProfile.agama = u?.agama || "Islam";
    formProfile.jenis_kelamin = u?.jenis_kelamin || "L";
    formProfile.tempat_lahir = u?.tempat_lahir || "";
    formProfile.tanggal_lahir = u?.tanggal_lahir
        ? String(u.tanggal_lahir).substring(0, 10)
        : "";
    formProfile.jenjang_pendidikan = u?.jenjang_pendidikan || "S-I";
    formProfile.bidang_pendidikan = u?.bidang_pendidikan || "";
    formProfile.status_kawin = u?.status_kawin || "Belum Menikah";
    formProfile.provinsi_ktp = u?.provinsi_ktp || "";
    formProfile.kabupaten_ktp = u?.kabupaten_ktp || "";
    formProfile.kecamatan_ktp = u?.kecamatan_ktp || "";
    formProfile.desa_kelurahan_ktp = u?.desa_kelurahan_ktp || "";
    formProfile.kode_pos_ktp = u?.kode_pos_ktp || "";
    formProfile.alamat_lengkap_ktp = u?.alamat_lengkap_ktp || "";
    formProfile.provinsi_domisili = u?.provinsi_domisili || "";
    formProfile.kabupaten_domisili = u?.kabupaten_domisili || "";
    formProfile.kecamatan_domisili = u?.kecamatan_domisili || "";
    formProfile.desa_kelurahan_domisili = u?.desa_kelurahan_domisili || "";
    formProfile.kode_pos_domisili = u?.kode_pos_domisili || "";
    formProfile.alamat_lengkap_domisili = u?.alamat_lengkap_domisili || "";
    formProfile.latitude_domisili = u?.latitude_domisili
        ? Number(u.latitude_domisili)
        : null;
    formProfile.longitude_domisili = u?.longitude_domisili
        ? Number(u.longitude_domisili)
        : null;
    formProfile.telepon = u?.telepon || "";
}

function submitAssignKepalaUser() {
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
            onFinish: () => {
                assigningUser.value = false;
            },
        }
    );
}

// ================= EDIT STATE =================
const isEditingProfile = ref(false);
const profileClientErrors = ref({});

// Phone raw input without +62
const rawPhone = ref("");

// Wilayah Data State
const provincesList = ref([]);
const isProvincesLoading = ref(false);

// Profile KTP Wilayah State
const isKtpRegLoading = ref(false);
const isKtpDistLoading = ref(false);
const isKtpVillLoading = ref(false);
const selectedKtpProvId = ref("");
const selectedKtpRegId = ref("");
const selectedKtpDistId = ref("");
const ktpRegencies = ref([]);
const ktpDistricts = ref([]);
const ktpVillages = ref([]);

// Profile Domisili Wilayah State
const isDomRegLoading = ref(false);
const isDomDistLoading = ref(false);
const isDomVillLoading = ref(false);
const selectedDomProvId = ref("");
const selectedDomRegId = ref("");
const selectedDomDistId = ref("");
const domRegencies = ref([]);
const domDistricts = ref([]);
const domVillages = ref([]);

const {
    nikCheckStatus,
    nikCheckMessage,
    checkNikRealtime,
    resetNikCheck,
} = useNikChecker({
    getIgnoreUserId: () => props.user?.id || null,
    onDuplicate: (msg) => {
        profileClientErrors.value = {
            ...profileClientErrors.value,
            nik: msg,
        };
    },
    onAvailable: () => {
        clearProfileError("nik");
    },
});

// Form
const formProfile = useForm({
    nik: props.user?.nik || "",
    nip: props.user?.nip || "",
    nama: props.user?.nama || "",
    gelar_depan: props.user?.gelar_depan || "",
    gelar_belakang: props.user?.gelar_belakang || "",
    agama: props.user?.agama || "Islam",
    jenis_kelamin: props.user?.jenis_kelamin || "L",
    tempat_lahir: props.user?.tempat_lahir || "",
    tanggal_lahir: props.user?.tanggal_lahir
        ? String(props.user.tanggal_lahir).substring(0, 10)
        : "",
    jenjang_pendidikan: props.user?.jenjang_pendidikan || "S-I",
    bidang_pendidikan: props.user?.bidang_pendidikan || "",
    status_kawin: props.user?.status_kawin || "Belum Menikah",
    provinsi_ktp: props.user?.provinsi_ktp || "",
    kabupaten_ktp: props.user?.kabupaten_ktp || "",
    kecamatan_ktp: props.user?.kecamatan_ktp || "",
    desa_kelurahan_ktp: props.user?.desa_kelurahan_ktp || "",
    kode_pos_ktp: props.user?.kode_pos_ktp || "",
    alamat_lengkap_ktp: props.user?.alamat_lengkap_ktp || "",
    provinsi_domisili: props.user?.provinsi_domisili || "",
    kabupaten_domisili: props.user?.kabupaten_domisili || "",
    kecamatan_domisili: props.user?.kecamatan_domisili || "",
    desa_kelurahan_domisili: props.user?.desa_kelurahan_domisili || "",
    kode_pos_domisili: props.user?.kode_pos_domisili || "",
    alamat_lengkap_domisili: props.user?.alamat_lengkap_domisili || "",
    latitude_domisili: props.user?.latitude_domisili
        ? Number(props.user.latitude_domisili)
        : null,
    longitude_domisili: props.user?.longitude_domisili
        ? Number(props.user.longitude_domisili)
        : null,
    telepon: props.user?.telepon || "",
});

watch(
    () => props.user,
    (newUser) => {
        selectedAssignUserId.value = newUser?.id ? String(newUser.id) : "";
        if (!isEditingProfile.value && newUser) {
            syncProfileFormFromUser(newUser);
        }
    },
    { deep: true }
);

// Helper Errors
function getProfileError(fieldName) {
    return (
        formProfile.errors[fieldName] ||
        profileClientErrors.value[fieldName] ||
        ""
    );
}

function clearProfileError(fieldName) {
    if (profileClientErrors.value[fieldName]) {
        delete profileClientErrors.value[fieldName];
    }
    if (formProfile.errors[fieldName]) {
        formProfile.clearErrors(fieldName);
    }
}

// Format and sync phone
watch(rawPhone, (newVal) => {
    let cleaned = newVal.replace(/\D/g, "");
    if (cleaned.startsWith("0")) {
        cleaned = cleaned.substring(1);
    }
    if (cleaned.startsWith("62")) {
        cleaned = cleaned.substring(2);
    }
    rawPhone.value = cleaned;
    formProfile.telepon = cleaned ? `62${cleaned}` : "";
    clearProfileError("telepon");
});

// Live Preview of KTP Address during edit
const liveKtpAddress = computed(() => {
    const pos = formProfile.kode_pos_ktp;
    return (
        [
            formProfile.desa_kelurahan_ktp
                ? `Desa/Kelurahan ${formProfile.desa_kelurahan_ktp}`
                : "",
            formProfile.kecamatan_ktp
                ? `Kecamatan ${formProfile.kecamatan_ktp}`
                : "",
            formProfile.kabupaten_ktp
                ? `Kabupaten/Kota ${formProfile.kabupaten_ktp}`
                : "",
            formProfile.provinsi_ktp
                ? `Provinsi ${formProfile.provinsi_ktp}${pos ? ` (${pos})` : ""}`
                : pos
                  ? `(${pos})`
                  : "",
        ]
            .filter(Boolean)
            .join(", ") || "-"
    );
});

// Live Preview of Domisili Address during edit
const liveDomisiliAddress = computed(() => {
    const pos = formProfile.kode_pos_domisili;
    return (
        [
            formProfile.desa_kelurahan_domisili
                ? `Desa/Kelurahan ${formProfile.desa_kelurahan_domisili}`
                : "",
            formProfile.kecamatan_domisili
                ? `Kecamatan ${formProfile.kecamatan_domisili}`
                : "",
            formProfile.kabupaten_domisili
                ? `Kabupaten/Kota ${formProfile.kabupaten_domisili}`
                : "",
            formProfile.provinsi_domisili
                ? `Provinsi ${formProfile.provinsi_domisili}${pos ? ` (${pos})` : ""}`
                : pos
                  ? `(${pos})`
                  : "",
        ]
            .filter(Boolean)
            .join(", ") || "-"
    );
});

// ================= WILAYAH LOAD & EDIT LOGIC =================
async function loadProvinces() {
    if (provincesList.value.length === 0) {
        isProvincesLoading.value = true;
        provincesList.value = await getProvinces();
        isProvincesLoading.value = false;
    }
}

// ----------------- KEPALA SPPG EDIT & VALIDATION -----------------
async function startEditProfile() {
    isEditingProfile.value = true;
    profileClientErrors.value = {};
    resetNikCheck();
    formProfile.clearErrors();
    formProfile.reset();
    formProfile.nik = props.user.nik || "";
    formProfile.nip = props.user.nip || "";
    formProfile.nama = props.user.nama || "";
    formProfile.gelar_depan = props.user.gelar_depan || "";
    formProfile.gelar_belakang = props.user.gelar_belakang || "";
    formProfile.agama = props.user.agama || "Islam";
    formProfile.jenis_kelamin = props.user.jenis_kelamin || "L";
    formProfile.tempat_lahir = props.user.tempat_lahir || "";
    formProfile.tanggal_lahir = props.user.tanggal_lahir
        ? String(props.user.tanggal_lahir).substring(0, 10)
        : "";
    formProfile.jenjang_pendidikan = props.user.jenjang_pendidikan || "S-I";
    formProfile.bidang_pendidikan = props.user.bidang_pendidikan || "";
    formProfile.status_kawin = props.user.status_kawin || "Belum Menikah";
    formProfile.provinsi_ktp = props.user.provinsi_ktp || "";
    formProfile.kabupaten_ktp = props.user.kabupaten_ktp || "";
    formProfile.kecamatan_ktp = props.user.kecamatan_ktp || "";
    formProfile.desa_kelurahan_ktp = props.user.desa_kelurahan_ktp || "";
    formProfile.kode_pos_ktp = props.user.kode_pos_ktp || "";
    formProfile.alamat_lengkap_ktp = props.user.alamat_lengkap_ktp || "";
    formProfile.provinsi_domisili = props.user.provinsi_domisili || "";
    formProfile.kabupaten_domisili = props.user.kabupaten_domisili || "";
    formProfile.kecamatan_domisili = props.user.kecamatan_domisili || "";
    formProfile.desa_kelurahan_domisili =
        props.user.desa_kelurahan_domisili || "";
    formProfile.kode_pos_domisili = props.user.kode_pos_domisili || "";
    formProfile.alamat_lengkap_domisili =
        props.user.alamat_lengkap_domisili || "";
    formProfile.latitude_domisili = props.user.latitude_domisili
        ? Number(props.user.latitude_domisili)
        : null;
    formProfile.longitude_domisili = props.user.longitude_domisili
        ? Number(props.user.longitude_domisili)
        : null;
    formProfile.telepon = props.user.telepon || "";

    // Reset cascade wilayah sebelum pre-match agar tidak membawa sisa user sebelumnya
    selectedKtpProvId.value = "";
    selectedKtpRegId.value = "";
    selectedKtpDistId.value = "";
    ktpRegencies.value = [];
    ktpDistricts.value = [];
    ktpVillages.value = [];

    selectedDomProvId.value = "";
    selectedDomRegId.value = "";
    selectedDomDistId.value = "";
    domRegencies.value = [];
    domDistricts.value = [];
    domVillages.value = [];

    // Sync rawPhone without 62
    let p = props.user.telepon || "";
    if (p.startsWith("62")) p = p.substring(2);
    else if (p.startsWith("0")) p = p.substring(1);
    rawPhone.value = p;

    await loadProvinces();

    // Pre-match KTP Wilayah
    if (formProfile.provinsi_ktp) {
        const foundProv = provincesList.value.find(
            (p) =>
                formatWilayahName(p.name).toLowerCase() ===
                    formProfile.provinsi_ktp.toLowerCase() ||
                p.name.toLowerCase() === formProfile.provinsi_ktp.toLowerCase(),
        );
        if (foundProv) {
            selectedKtpProvId.value = foundProv.id;
            isKtpRegLoading.value = true;
            ktpRegencies.value = await getRegencies(foundProv.id);
            isKtpRegLoading.value = false;

            if (formProfile.kabupaten_ktp) {
                const foundReg = ktpRegencies.value.find(
                    (r) =>
                        formatKabupatenName(r.name).toLowerCase() ===
                            formProfile.kabupaten_ktp.toLowerCase() ||
                        formatWilayahName(r.name).toLowerCase() ===
                            formProfile.kabupaten_ktp.toLowerCase() ||
                        r.name.toLowerCase() ===
                            formProfile.kabupaten_ktp.toLowerCase(),
                );
                if (foundReg) {
                    selectedKtpRegId.value = foundReg.id;
                    isKtpDistLoading.value = true;
                    ktpDistricts.value = await getDistricts(foundReg.id);
                    isKtpDistLoading.value = false;

                    if (formProfile.kecamatan_ktp) {
                        const foundDist = ktpDistricts.value.find(
                            (d) =>
                                formatWilayahName(d.name).toLowerCase() ===
                                    formProfile.kecamatan_ktp.toLowerCase() ||
                                d.name.toLowerCase() ===
                                    formProfile.kecamatan_ktp.toLowerCase(),
                        );
                        if (foundDist) {
                            selectedKtpDistId.value = foundDist.id;
                            isKtpVillLoading.value = true;
                            ktpVillages.value = await getVillages(foundDist.id);
                            isKtpVillLoading.value = false;
                        }
                    }
                }
            }
        }
    }

    // Pre-match Domisili Wilayah
    if (formProfile.provinsi_domisili) {
        const foundProv = provincesList.value.find(
            (p) =>
                formatWilayahName(p.name).toLowerCase() ===
                    formProfile.provinsi_domisili.toLowerCase() ||
                p.name.toLowerCase() ===
                    formProfile.provinsi_domisili.toLowerCase(),
        );
        if (foundProv) {
            selectedDomProvId.value = foundProv.id;
            isDomRegLoading.value = true;
            domRegencies.value = await getRegencies(foundProv.id);
            isDomRegLoading.value = false;

            if (formProfile.kabupaten_domisili) {
                const foundReg = domRegencies.value.find(
                    (r) =>
                        formatKabupatenName(r.name).toLowerCase() ===
                            formProfile.kabupaten_domisili.toLowerCase() ||
                        formatWilayahName(r.name).toLowerCase() ===
                            formProfile.kabupaten_domisili.toLowerCase() ||
                        r.name.toLowerCase() ===
                            formProfile.kabupaten_domisili.toLowerCase(),
                );
                if (foundReg) {
                    selectedDomRegId.value = foundReg.id;
                    isDomDistLoading.value = true;
                    domDistricts.value = await getDistricts(foundReg.id);
                    isDomDistLoading.value = false;

                    if (formProfile.kecamatan_domisili) {
                        const foundDist = domDistricts.value.find(
                            (d) =>
                                formatWilayahName(d.name).toLowerCase() ===
                                    formProfile.kecamatan_domisili.toLowerCase() ||
                                d.name.toLowerCase() ===
                                    formProfile.kecamatan_domisili.toLowerCase(),
                        );
                        if (foundDist) {
                            selectedDomDistId.value = foundDist.id;
                            isDomVillLoading.value = true;
                            domVillages.value = await getVillages(foundDist.id);
                            isDomVillLoading.value = false;
                        }
                    }
                }
            }
        }
    }
}

function cancelEditProfile() {
    isEditingProfile.value = false;
    profileClientErrors.value = {};
    resetNikCheck();
    formProfile.clearErrors();
}

function validateProfileForm() {
    const errs = {};

    if (formProfile.nik) {
        if (!/^\d{16}$/.test(formProfile.nik)) {
            errs.nik = "NIK harus berupa 16 digit angka.";
        } else if (nikCheckStatus.value === "taken") {
            errs.nik = nikCheckMessage.value || "NIK ini sudah terdaftar pada akun lain.";
        }
    }

    if (formProfile.nip && !/^\d+$/.test(String(formProfile.nip))) {
        errs.nip = "NIP hanya boleh berisi angka.";
    }

    if (!formProfile.nama || !formProfile.nama.trim()) {
        errs.nama = "Nama lengkap wajib diisi.";
    }

    if (formProfile.kode_pos_ktp && !/^\d{5}$/.test(formProfile.kode_pos_ktp)) {
        errs.kode_pos_ktp = "Kode pos KTP harus berupa 5 digit angka.";
    }

    if (formProfile.kode_pos_domisili && !/^\d{5}$/.test(formProfile.kode_pos_domisili)) {
        errs.kode_pos_domisili = "Kode pos domisili harus berupa 5 digit angka.";
    }

    const hasLat = formProfile.latitude_domisili !== null && formProfile.latitude_domisili !== "";
    const hasLng = formProfile.longitude_domisili !== null && formProfile.longitude_domisili !== "";
    if (hasLat !== hasLng) {
        errs.latitude_domisili = "Koordinat latitude dan longitude domisili harus berpasangan lengkap.";
    }

    if (formProfile.telepon && !/^62\d{8,15}$/.test(formProfile.telepon)) {
        errs.telepon = "Nomor telepon minimal 8-15 digit angka setelah +62.";
    }

    profileClientErrors.value = errs;
    return Object.keys(errs).length === 0;
}

function submitEditProfile() {
    if (!validateProfileForm()) {
        const firstMsg = Object.values(profileClientErrors.value)[0] || "Periksa kembali kolom yang masih belum sesuai.";
        toast.error(firstMsg);
        scrollToProfileTop();
        return;
    }

    formProfile.put(props.submitUrl, {
        preserveScroll: true,
        onSuccess: () => {
            isEditingProfile.value = false;
            profileClientErrors.value = {};
            syncProfileFormFromUser(props.user);
        },
        onError: (errors) => {
            const firstServerErr = Object.values(errors || {})[0] || "Gagal menyimpan perubahan data pengguna. Periksa kembali isian formulir.";
            toast.error(String(firstServerErr));
            scrollToProfileTop();
        },
    });
}

// KTP Handlers
async function onKtpProvChange() {
    const prov = provincesList.value.find(
        (p) => String(p.id) === String(selectedKtpProvId.value),
    );
    formProfile.provinsi_ktp = prov ? formatWilayahName(prov.name) : "";
    selectedKtpRegId.value = "";
    selectedKtpDistId.value = "";
    ktpRegencies.value = [];
    ktpDistricts.value = [];
    ktpVillages.value = [];
    formProfile.kabupaten_ktp = "";
    formProfile.kecamatan_ktp = "";
    formProfile.desa_kelurahan_ktp = "";
    clearProfileError("provinsi_ktp");

    if (selectedKtpProvId.value) {
        isKtpRegLoading.value = true;
        ktpRegencies.value = await getRegencies(selectedKtpProvId.value);
        isKtpRegLoading.value = false;
    }
}

async function onKtpRegChange() {
    const reg = ktpRegencies.value.find((r) => String(r.id) === String(selectedKtpRegId.value));
    formProfile.kabupaten_ktp = reg ? formatKabupatenName(reg.name) : "";
    selectedKtpDistId.value = "";
    ktpDistricts.value = [];
    ktpVillages.value = [];
    formProfile.kecamatan_ktp = "";
    formProfile.desa_kelurahan_ktp = "";
    clearProfileError("kabupaten_ktp");

    if (selectedKtpRegId.value) {
        isKtpDistLoading.value = true;
        ktpDistricts.value = await getDistricts(selectedKtpRegId.value);
        isKtpDistLoading.value = false;
    }
}

async function onKtpDistChange() {
    const dist = ktpDistricts.value.find(
        (d) => String(d.id) === String(selectedKtpDistId.value),
    );
    formProfile.kecamatan_ktp = dist ? formatWilayahName(dist.name) : "";
    ktpVillages.value = [];
    formProfile.desa_kelurahan_ktp = "";
    clearProfileError("kecamatan_ktp");

    if (selectedKtpDistId.value) {
        isKtpVillLoading.value = true;
        ktpVillages.value = await getVillages(selectedKtpDistId.value);
        isKtpVillLoading.value = false;
    }
}

// Domisili Handlers
async function onDomProvChange() {
    const prov = provincesList.value.find(
        (p) => String(p.id) === String(selectedDomProvId.value),
    );
    formProfile.provinsi_domisili = prov ? formatWilayahName(prov.name) : "";
    selectedDomRegId.value = "";
    selectedDomDistId.value = "";
    domRegencies.value = [];
    domDistricts.value = [];
    domVillages.value = [];
    formProfile.kabupaten_domisili = "";
    formProfile.kecamatan_domisili = "";
    formProfile.desa_kelurahan_domisili = "";
    clearProfileError("provinsi_domisili");

    if (selectedDomProvId.value) {
        isDomRegLoading.value = true;
        domRegencies.value = await getRegencies(selectedDomProvId.value);
        isDomRegLoading.value = false;
    }
}

async function onDomRegChange() {
    const reg = domRegencies.value.find((r) => String(r.id) === String(selectedDomRegId.value));
    formProfile.kabupaten_domisili = reg ? formatKabupatenName(reg.name) : "";
    selectedDomDistId.value = "";
    domDistricts.value = [];
    domVillages.value = [];
    formProfile.kecamatan_domisili = "";
    formProfile.desa_kelurahan_domisili = "";
    clearProfileError("kabupaten_domisili");

    if (selectedDomRegId.value) {
        isDomDistLoading.value = true;
        domDistricts.value = await getDistricts(selectedDomRegId.value);
        isDomDistLoading.value = false;
    }
}

async function onDomDistChange() {
    const dist = domDistricts.value.find(
        (d) => String(d.id) === String(selectedDomDistId.value),
    );
    formProfile.kecamatan_domisili = dist ? formatWilayahName(dist.name) : "";
    domVillages.value = [];
    formProfile.desa_kelurahan_domisili = "";
    clearProfileError("kecamatan_domisili");

    if (selectedDomDistId.value) {
        isDomVillLoading.value = true;
        domVillages.value = await getVillages(selectedDomDistId.value);
        isDomVillLoading.value = false;
    }
}

async function copyKtpToDomisili() {
    if (!selectedKtpProvId.value) return;
    selectedDomProvId.value = selectedKtpProvId.value;
    await onDomProvChange();

    if (selectedKtpRegId.value) {
        selectedDomRegId.value = selectedKtpRegId.value;
        await onDomRegChange();
    }

    if (selectedKtpDistId.value) {
        selectedDomDistId.value = selectedKtpDistId.value;
        await onDomDistChange();
    }

    if (formProfile.desa_kelurahan_ktp) {
        formProfile.desa_kelurahan_domisili = formProfile.desa_kelurahan_ktp;
        clearProfileError("desa_kelurahan_domisili");
    }

    if (formProfile.kode_pos_ktp) {
        formProfile.kode_pos_domisili = formProfile.kode_pos_ktp;
        clearProfileError("kode_pos_domisili");
    }

    if (formProfile.alamat_lengkap_ktp) {
        formProfile.alamat_lengkap_domisili = formProfile.alamat_lengkap_ktp;
        clearProfileError("alamat_lengkap_domisili");
    }
}
</script>

<template>
    <!-- ================= TAB 2: PROFIL KEPALA SPPG ================= -->
    <div class="space-y-4">
        <div
            v-if="allowAssignUser && assignUrl"
            class="bg-white border border-slate-200 rounded-xl p-4 sm:p-5 flex flex-col lg:flex-row lg:items-end justify-between gap-4"
        >
            <div class="space-y-1 flex-1">
                <label
                    for="assign_kepala_sppg_select"
                    class="text-xs font-bold text-slate-900 flex items-center gap-1.5"
                >
                    <UserCheck class="h-4 w-4 text-blue-600 shrink-0" aria-hidden="true" />
                    <span>Tetapkan Kepala SPPG dari Pengguna Tersedia</span>
                </label>
                <p class="text-xs text-slate-600">
                    Hanya menampilkan akun non-superadmin yang belum tertaut di Unit SPPG lain.
                </p>
                <select
                    id="assign_kepala_sppg_select"
                    v-model="selectedAssignUserId"
                    class="w-full h-10 px-3 rounded-lg border border-slate-300 bg-white text-xs sm:text-sm text-slate-900 mt-1.5"
                >
                    <option value="">-- Pilih Pengguna sebagai Kepala SPPG --</option>
                    <option
                        v-for="cand in eligibleUsers"
                        :key="cand.id"
                        :value="String(cand.id)"
                    >
                        {{ cand.nama }} ({{ cand.email }}){{ cand.unit_sppg_id ? " - Anggota unit ini" : " - Belum tertaut SPPG" }}
                    </option>
                </select>
            </div>
            <Button
                type="button"
                @click="submitAssignKepalaUser"
                :disabled="!selectedAssignUserId || assigningUser || String(user?.id || '') === String(selectedAssignUserId)"
                className="min-h-[40px] px-4 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shrink-0 cursor-pointer"
            >
                <Loader2 v-if="assigningUser" class="h-3.5 w-3.5 animate-spin mr-1.5" />
                <UserCheck v-else class="h-3.5 w-3.5 mr-1.5" />
                <span>{{ assigningUser ? "Menetapkan..." : "Simpan Penugasan Kepala SPPG" }}</span>
            </Button>
        </div>

        <Card v-if="!user || !user.id" className="w-full bg-white border-slate-200 p-8 text-center">
            <p class="text-sm font-bold text-slate-900">Belum Ada Akun Kepala SPPG</p>
            <p class="text-xs text-slate-600 mt-1">
                Pilih pengguna melalui kolom di atas untuk menetapkan Kepala SPPG unit ini.
            </p>
        </Card>

        <div v-else ref="profileCardTopRef" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Detail Lengkap Biodata Kepala SPPG (col-span-2) -->
        <Card
            className="lg:col-span-2 bg-white border-slate-200 flex flex-col justify-between"
        >
            <div>
                <CardHeader className="border-b border-slate-100 pb-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-4 min-w-0">
                            <div
                                class="h-16 w-16 rounded-full bg-gradient-to-tr from-blue-600 to-indigo-600 text-white flex items-center justify-center text-xl font-extrabold shadow-md shrink-0"
                            >
                                {{ userInitials }}
                            </div>
                            <div class="min-w-0">
                                <CardTitle
                                    className="text-base sm:text-lg font-bold text-slate-900 break-words leading-snug"
                                    >{{ fullName }}</CardTitle
                                >
                                <CardDescription class="text-xs mt-0.5">
                                    {{ roleLabel }} &bull;
                                    {{
                                        isEditingProfile
                                            ? "Mode Edit Profil"
                                            : "Informasi Lengkap"
                                    }}
                                </CardDescription>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                            <Button
                                v-if="!isEditingProfile"
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="startEditProfile"
                                className="w-full sm:w-auto flex items-center justify-center gap-1.5 font-medium border-slate-300 text-slate-700 hover:bg-slate-50 cursor-pointer"
                            >
                                <Edit3 class="h-3.5 w-3.5 text-primary" />
                                <span>Edit Data Pengguna</span>
                            </Button>
                            <template v-else>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="cancelEditProfile"
                                    :disabled="formProfile.processing"
                                    className="flex items-center gap-1.5 text-slate-600 cursor-pointer"
                                >
                                    <X class="h-3.5 w-3.5" />
                                    <span>Batal</span>
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    @click="submitEditProfile"
                                    :disabled="formProfile.processing"
                                    className="flex items-center gap-1.5 bg-primary text-white cursor-pointer"
                                >
                                    <Loader2
                                        v-if="formProfile.processing"
                                        class="h-3.5 w-3.5 animate-spin"
                                    />
                                    <Save v-else class="h-3.5 w-3.5" />
                                    <span>Simpan Perubahan</span>
                                </Button>
                            </template>
                        </div>
                    </div>
                </CardHeader>

                <CardContent className="p-6">
                    <!-- Read-only View -->
                    <div
                        v-if="!isEditingProfile"
                        class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs"
                    >
                        <div
                            class="p-3.5 rounded-lg bg-slate-50 border border-slate-100"
                        >
                            <span class="text-slate-500 font-medium block"
                                >NIK</span
                            >
                            <span
                                class="text-sm font-semibold text-slate-900"
                                >{{ user.nik || "-" }}</span
                            >
                        </div>

                        <div
                            class="p-3.5 rounded-lg bg-slate-50 border border-slate-100"
                        >
                            <span class="text-slate-500 font-medium block"
                                >NIP</span
                            >
                            <span
                                class="text-sm font-semibold text-slate-900"
                                >{{ user.nip || "-" }}</span
                            >
                        </div>

                        <div
                            class="p-3.5 rounded-lg bg-slate-50 border border-slate-100"
                        >
                            <span class="text-slate-500 font-medium block"
                                >Email</span
                            >
                            <span
                                class="text-sm font-semibold text-slate-900 truncate block"
                                >{{ user.email || "-" }}</span
                            >
                        </div>

                        <div
                            class="p-3.5 rounded-lg bg-slate-50 border border-slate-100"
                        >
                            <span class="text-slate-500 font-medium block"
                                >Nomor Telepon</span
                            >
                            <span
                                class="text-sm font-semibold text-slate-900"
                                >{{ user.telepon ? `+${user.telepon}` : "-" }}</span
                            >
                        </div>

                        <div
                            class="p-3.5 rounded-lg bg-slate-50 border border-slate-100"
                        >
                            <span class="text-slate-500 font-medium block"
                                >Tempat, Tanggal Lahir</span
                            >
                            <span
                                class="text-sm font-semibold text-slate-900"
                            >
                                {{
                                    user.tempat_lahir
                                        ? `${user.tempat_lahir}, `
                                        : ""
                                }}{{
                                    formatTanggalIndo(user.tanggal_lahir)
                                }}
                            </span>
                        </div>

                        <div
                            class="p-3.5 rounded-lg bg-slate-50 border border-slate-100"
                        >
                            <span class="text-slate-500 font-medium block"
                                >Agama</span
                            >
                            <span
                                class="text-sm font-semibold text-slate-900"
                                >{{ user.agama || "-" }}</span
                            >
                        </div>

                        <div
                            class="p-3.5 rounded-lg bg-slate-50 border border-slate-100"
                        >
                            <span class="text-slate-500 font-medium block"
                                >Jenis Kelamin</span
                            >
                            <span
                                class="text-sm font-semibold text-slate-900"
                            >
                                {{
                                    user.jenis_kelamin === "L"
                                        ? "Laki-laki"
                                        : user.jenis_kelamin === "P"
                                          ? "Perempuan"
                                          : "-"
                                }}
                            </span>
                        </div>

                        <div
                            class="p-3.5 rounded-lg bg-slate-50 border border-slate-100"
                        >
                            <span class="text-slate-500 font-medium block"
                                >Jenjang & Bidang Pendidikan</span
                            >
                            <span
                                class="text-sm font-semibold text-slate-900"
                            >
                                {{
                                    [
                                        user.jenjang_pendidikan,
                                        user.bidang_pendidikan,
                                    ]
                                        .filter(Boolean)
                                        .join(" ") || "-"
                                }}
                            </span>
                        </div>

                        <div
                            class="p-3.5 rounded-lg bg-slate-50 border border-slate-100"
                        >
                            <span class="text-slate-500 font-medium block"
                                >Status Perkawinan</span
                            >
                            <span
                                class="text-sm font-semibold text-slate-900"
                                >{{ user.status_kawin || "-" }}</span
                            >
                        </div>

                        <div
                            class="p-3.5 rounded-lg bg-slate-50 border border-slate-100"
                        >
                            <span class="text-slate-600 font-medium block"
                                >Hak Akses</span
                            >
                            <span
                                class="text-sm font-semibold text-slate-900 uppercase"
                                >{{ user.role || "-" }}</span
                            >
                        </div>

                        <div
                            class="p-3.5 rounded-lg bg-slate-50 border border-slate-100"
                        >
                            <span class="text-slate-500 font-medium block"
                                >Terdaftar Pada</span
                            >
                            <span
                                class="text-sm font-semibold text-slate-900"
                            >
                                {{
                                    formatTanggalWaktuIndo(user.created_at)
                                }}
                            </span>
                        </div>

                        <div
                            class="p-3.5 rounded-lg bg-slate-50 border border-slate-100"
                        >
                            <span class="text-slate-500 font-medium block"
                                >Terakhir Diperbarui</span
                            >
                            <span
                                class="text-sm font-semibold text-slate-900"
                            >
                                {{
                                    formatTanggalWaktuIndo(
                                        user.updated_at || user.created_at,
                                    )
                                }}
                            </span>
                        </div>
                    </div>

                    <!-- Edit View Profile -->
                    <div v-else class="space-y-5">
                        <div
                            v-if="Object.keys(profileClientErrors).length > 0 || Object.keys(formProfile.errors || {}).length > 0"
                            class="p-3.5 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1"
                        >
                            <p class="font-bold flex items-center gap-1.5">
                                <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                                <span>Perubahan belum dapat disimpan karena ada kolom yang belum sesuai:</span>
                            </p>
                            <ul class="list-disc pl-5 space-y-0.5">
                                <li
                                    v-for="(msg, fieldKey) in { ...profileClientErrors, ...formProfile.errors }"
                                    :key="fieldKey"
                                >
                                    {{ msg }}
                                </li>
                            </ul>
                        </div>

                        <!-- NIK & NIP -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <Label for="edit_nik"
                                    >NIK (Nomor Induk Kependudukan)</Label
                                >
                                <Input
                                    id="edit_nik"
                                    v-model="formProfile.nik"
                                    maxlength="16"
                                    placeholder="16 digit angka NIK KTP"
                                    @input="
                                        formProfile.nik = formProfile.nik
                                            .replace(/\D/g, '')
                                            .slice(0, 16);
                                        clearProfileError('nik');
                                        checkNikRealtime(formProfile.nik);
                                    "
                                    :className="
                                        getProfileError('nik')
                                            ? 'border-destructive'
                                            : (nikCheckStatus === 'available'
                                                ? 'border-emerald-500 focus-visible:ring-emerald-500'
                                                : '')
                                    "
                                />
                                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                                    <span class="text-slate-500">
                                        Tepat 16 digit angka ({{
                                            formProfile.nik.length
                                        }}/16)
                                    </span>
                                    <span
                                        v-if="nikCheckStatus === 'checking'"
                                        class="inline-flex items-center gap-1 text-blue-600 font-medium"
                                    >
                                        <Loader2 class="h-3 w-3 animate-spin" />
                                        <span>{{ nikCheckMessage }}</span>
                                    </span>
                                    <span
                                        v-else-if="nikCheckStatus === 'available' && !getProfileError('nik')"
                                        class="inline-flex items-center gap-1 text-emerald-700 font-medium"
                                    >
                                        <CheckCircle2 class="h-3.5 w-3.5 shrink-0" />
                                        <span>{{ nikCheckMessage }}</span>
                                    </span>
                                </div>
                                <p
                                    v-if="getProfileError('nik')"
                                    class="text-xs text-destructive font-medium flex items-center gap-1"
                                >
                                    <AlertCircle
                                        class="h-3.5 w-3.5 shrink-0"
                                    />
                                    {{ getProfileError("nik") }}
                                </p>
                            </div>

                            <div class="space-y-1.5">
                                <Label for="edit_nip"
                                    >NIP (Nomor Induk Pegawai)</Label
                                >
                                <Input
                                    id="edit_nip"
                                    v-model="formProfile.nip"
                                    placeholder="Contoh: 199005152015031001"
                                    @input="
                                        formProfile.nip =
                                            formProfile.nip.replace(
                                                /\D/g,
                                                '',
                                            );
                                        clearProfileError('nip');
                                    "
                                />
                                <p class="text-[11px] text-slate-500">
                                    Opsional, hanya angka jika ada
                                </p>
                            </div>
                        </div>

                        <!-- Nama & Gelar -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="space-y-1.5 sm:col-span-2">
                                <Label for="edit_nama" :required="true"
                                    >Nama Lengkap (tanpa gelar)</Label
                                >
                                <Input
                                    id="edit_nama"
                                    v-model="formProfile.nama"
                                    placeholder="Nama lengkap sesuai KTP"
                                    required
                                    @input="clearProfileError('nama')"
                                    :className="
                                        getProfileError('nama')
                                            ? 'border-destructive'
                                            : ''
                                    "
                                />
                                <p
                                    v-if="getProfileError('nama')"
                                    class="text-xs text-destructive font-medium flex items-center gap-1"
                                >
                                    <AlertCircle
                                        class="h-3.5 w-3.5 shrink-0"
                                    />
                                    {{ getProfileError("nama") }}
                                </p>
                            </div>

                            <div class="space-y-1.5">
                                <Label for="edit_gelar_depan"
                                    >Gelar Depan</Label
                                >
                                <Input
                                    id="edit_gelar_depan"
                                    v-model="formProfile.gelar_depan"
                                    placeholder="Contoh: Ir., Dr., Drs."
                                />
                            </div>

                            <div class="space-y-1.5">
                                <Label for="edit_gelar_belakang"
                                    >Gelar Belakang</Label
                                >
                                <Input
                                    id="edit_gelar_belakang"
                                    v-model="formProfile.gelar_belakang"
                                    placeholder="Contoh: S.T., M.T., M.Kom."
                                />
                            </div>
                        </div>

                        <!-- Agama & Jenis Kelamin -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <Label for="edit_agama"
                                    >Agama</Label
                                >
                                <Select
                                    id="edit_agama"
                                    v-model="formProfile.agama"
                                    @update:modelValue="
                                        clearProfileError('agama')
                                    "
                                >
                                    <option value="Islam">Islam</option>
                                    <option value="Kristen Protestan">
                                        Kristen Protestan
                                    </option>
                                    <option value="Katolik">Katolik</option>
                                    <option value="Hindu">Hindu</option>
                                    <option value="Buddha">Buddha</option>
                                    <option value="Khonghucu">
                                        Khonghucu
                                    </option>
                                    <option value="Lainnya">Lainnya</option>
                                </Select>
                                <p
                                    v-if="getProfileError('agama')"
                                    class="text-xs text-destructive font-medium flex items-center gap-1"
                                >
                                    <AlertCircle
                                        class="h-3.5 w-3.5 shrink-0"
                                    />
                                    {{ getProfileError("agama") }}
                                </p>
                            </div>

                            <div class="space-y-1.5">
                                <Label
                                    for="edit_jenis_kelamin"
                                    >Jenis Kelamin</Label
                                >
                                <Select
                                    id="edit_jenis_kelamin"
                                    v-model="formProfile.jenis_kelamin"
                                    @update:modelValue="
                                        clearProfileError('jenis_kelamin')
                                    "
                                >
                                    <option value="L">Laki-laki</option>
                                    <option value="P">Perempuan</option>
                                </Select>
                                <p
                                    v-if="getProfileError('jenis_kelamin')"
                                    class="text-xs text-destructive font-medium flex items-center gap-1"
                                >
                                    <AlertCircle
                                        class="h-3.5 w-3.5 shrink-0"
                                    />
                                    {{ getProfileError("jenis_kelamin") }}
                                </p>
                            </div>

                            <div class="space-y-1.5">
                                <Label
                                    for="edit_tempat_lahir"
                                    >Tempat Lahir</Label
                                >
                                <Input
                                    id="edit_tempat_lahir"
                                    v-model="formProfile.tempat_lahir"
                                    placeholder="Contoh: Buleleng"
                                    @input="
                                        formProfile.tempat_lahir =
                                            formProfile.tempat_lahir.replace(
                                                /[^a-zA-Z\s\.\,\-]/g,
                                                '',
                                            );
                                        clearProfileError('tempat_lahir');
                                    "
                                    :className="
                                        getProfileError('tempat_lahir')
                                            ? 'border-destructive'
                                            : ''
                                    "
                                />
                                <p class="text-[11px] text-slate-500">
                                    Hanya huruf
                                </p>
                                <p
                                    v-if="getProfileError('tempat_lahir')"
                                    class="text-xs text-destructive font-medium flex items-center gap-1"
                                >
                                    <AlertCircle
                                        class="h-3.5 w-3.5 shrink-0"
                                    />
                                    {{ getProfileError("tempat_lahir") }}
                                </p>
                            </div>

                            <div class="space-y-1.5">
                                <Label
                                    for="edit_tanggal_lahir"
                                    >Tanggal Lahir</Label
                                >
                                <Input
                                    id="edit_tanggal_lahir"
                                    type="date"
                                    v-model="formProfile.tanggal_lahir"
                                    @input="
                                        clearProfileError('tanggal_lahir')
                                    "
                                />
                                <p
                                    v-if="getProfileError('tanggal_lahir')"
                                    class="text-xs text-destructive font-medium flex items-center gap-1"
                                >
                                    <AlertCircle
                                        class="h-3.5 w-3.5 shrink-0"
                                    />
                                    {{ getProfileError("tanggal_lahir") }}
                                </p>
                            </div>

                            <div class="space-y-1.5">
                                <Label for="edit_jenjang"
                                    >Jenjang Pendidikan</Label
                                >
                                <Select
                                    id="edit_jenjang"
                                    v-model="formProfile.jenjang_pendidikan"
                                    @update:modelValue="
                                        clearProfileError(
                                            'jenjang_pendidikan',
                                        )
                                    "
                                >
                                    <option value="SMA/SMK">
                                        SMA / SMK / Sederajat
                                    </option>
                                    <option value="D-III">
                                        D-III (Diploma Tiga)
                                    </option>
                                    <option value="D-IV">
                                        D-IV (Diploma Empat)
                                    </option>
                                    <option value="S-I">
                                        S-I (Sarjana)
                                    </option>
                                    <option value="S-II">
                                        S-II (Magister)
                                    </option>
                                    <option value="S-III">
                                        S-III (Doktor)
                                    </option>
                                </Select>
                                <p
                                    v-if="
                                        getProfileError(
                                            'jenjang_pendidikan',
                                        )
                                    "
                                    class="text-xs text-destructive font-medium flex items-center gap-1"
                                >
                                    <AlertCircle
                                        class="h-3.5 w-3.5 shrink-0"
                                    />
                                    {{
                                        getProfileError(
                                            "jenjang_pendidikan",
                                        )
                                    }}
                                </p>
                            </div>

                            <div class="space-y-1.5">
                                <Label
                                    for="edit_bidang_pendidikan"
                                    >Bidang Pendidikan / Jurusan</Label
                                >
                                <Input
                                    id="edit_bidang_pendidikan"
                                    v-model="formProfile.bidang_pendidikan"
                                    placeholder="Contoh: Teknik Informatika / Manajemen"
                                    @input="
                                        clearProfileError(
                                            'bidang_pendidikan',
                                        )
                                    "
                                    :className="
                                        getProfileError('bidang_pendidikan')
                                            ? 'border-destructive'
                                            : ''
                                    "
                                />
                                <p
                                    v-if="
                                        getProfileError('bidang_pendidikan')
                                    "
                                    class="text-xs text-destructive font-medium flex items-center gap-1"
                                >
                                    <AlertCircle
                                        class="h-3.5 w-3.5 shrink-0"
                                    />
                                    {{
                                        getProfileError("bidang_pendidikan")
                                    }}
                                </p>
                            </div>

                            <div class="space-y-1.5 sm:col-span-2">
                                <Label
                                    for="edit_status_kawin"
                                    >Status Perkawinan</Label
                                >
                                <Select
                                    id="edit_status_kawin"
                                    v-model="formProfile.status_kawin"
                                    @update:modelValue="
                                        clearProfileError('status_kawin')
                                    "
                                >
                                    <option value="Belum Menikah">
                                        Belum Menikah
                                    </option>
                                    <option value="Menikah">Menikah</option>
                                    <option value="Janda">Janda</option>
                                    <option value="Duda">Duda</option>
                                </Select>
                                <p
                                    v-if="getProfileError('status_kawin')"
                                    class="text-xs text-destructive font-medium flex items-center gap-1"
                                >
                                    <AlertCircle
                                        class="h-3.5 w-3.5 shrink-0"
                                    />
                                    {{ getProfileError("status_kawin") }}
                                </p>
                            </div>
                        </div>

                        <!-- Kontak & Akun (Dengan format Telepon Kunci +62 dan Email Readonly) -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="space-y-1.5 sm:col-span-2">
                                <Label for="edit_telepon"
                                    >Nomor Telepon / WhatsApp</Label
                                >
                                <div class="flex rounded-md shadow-sm">
                                    <span
                                        class="inline-flex items-center px-3 rounded-l-md border border-r-0 border-input bg-slate-100 text-slate-700 font-semibold text-sm select-none"
                                    >
                                        +62
                                    </span>
                                    <Input
                                        id="edit_telepon"
                                        v-model="rawPhone"
                                        placeholder="Contoh: 85239182736 (tanpa 0 di depan)"
                                        :className="
                                            'rounded-l-none ' +
                                            (getProfileError('telepon')
                                                ? 'border-destructive focus-visible:ring-destructive'
                                                : '')
                                        "
                                    />
                                </div>
                                <p
                                    v-if="getProfileError('telepon')"
                                    class="text-xs text-destructive font-medium flex items-center gap-1"
                                >
                                    <AlertCircle
                                        class="h-3.5 w-3.5 shrink-0"
                                    />
                                    {{ getProfileError("telepon") }}
                                </p>
                            </div>

                            <!-- Email Akun (Terkunci / Disabled) -->
                            <div class="space-y-1.5 sm:col-span-2">
                                <Label for="edit_email"
                                    >Email Akun (Terkunci)</Label
                                >
                                <Input
                                    id="edit_email"
                                    type="email"
                                    :model-value="props.user.email"
                                    disabled
                                    className="bg-slate-100 font-medium text-slate-500 cursor-not-allowed select-none"
                                />
                                <p class="text-[11px] text-slate-400">
                                    Alamat email akun tidak dapat diubah
                                    oleh pengguna.
                                </p>
                            </div>
                        </div>

                        <!-- Section A: Alamat Sesuai KTP -->
                        <div
                            class="pt-4 border-t border-slate-200/80 space-y-4"
                        >
                            <div class="flex items-center gap-2">
                                <MapPin class="h-4 w-4 text-primary" />
                                <h4
                                    class="text-xs font-bold text-slate-800 uppercase tracking-wider"
                                >
                                    Alamat Sesuai KTP (Wilayah API)
                                </h4>
                            </div>

                            <div
                                class="grid grid-cols-1 sm:grid-cols-2 gap-4"
                            >
                                <div class="space-y-1.5">
                                    <Label
                                        for="edit_ktp_prov"
                                        class="flex items-center gap-1.5"
                                    >
                                        <span>Provinsi KTP</span>
                                        <Loader2
                                            v-if="isProvincesLoading"
                                            class="h-3 w-3 animate-spin text-primary"
                                        />
                                    </Label>
                                    <Select
                                        id="edit_ktp_prov"
                                        v-model="selectedKtpProvId"
                                        @update:modelValue="onKtpProvChange"
                                        :disabled="isProvincesLoading"
                                        required
                                        :placeholder="
                                            isProvincesLoading
                                                ? 'Memuat provinsi...'
                                                : 'Pilih Provinsi'
                                        "
                                    >
                                        <option
                                            v-for="prov in provincesList"
                                            :key="prov.id"
                                            :value="prov.id"
                                        >
                                            {{
                                                formatWilayahName(prov.name)
                                            }}
                                        </option>
                                    </Select>
                                    <p
                                        v-if="
                                            getProfileError('provinsi_ktp')
                                        "
                                        class="text-xs text-destructive font-medium flex items-center gap-1"
                                    >
                                        <AlertCircle
                                            class="h-3.5 w-3.5 shrink-0"
                                        />
                                        {{
                                            getProfileError("provinsi_ktp")
                                        }}
                                    </p>
                                </div>

                                <!-- Kabupaten KTP -->
                                <div class="space-y-1.5">
                                    <Label
                                        for="edit_ktp_reg"
                                        class="flex items-center justify-between"
                                    >
                                        <span>Kabupaten / Kota KTP</span>
                                        <Loader2
                                            v-if="isKtpRegLoading"
                                            class="h-3 w-3 animate-spin text-primary"
                                        />
                                    </Label>
                                    <Select
                                        id="edit_ktp_reg"
                                        v-model="selectedKtpRegId"
                                        @update:modelValue="onKtpRegChange"
                                        :disabled="
                                            !selectedKtpProvId ||
                                            isKtpRegLoading
                                        "
                                        required
                                        :placeholder="
                                            isKtpRegLoading
                                                ? 'Memuat kabupaten/kota...'
                                                : 'Pilih Kabupaten/Kota'
                                        "
                                    >
                                        <option
                                            v-for="reg in ktpRegencies"
                                            :key="reg.id"
                                            :value="reg.id"
                                        >
                                            {{
                                                formatKabupatenName(
                                                    reg.name,
                                                )
                                            }}
                                        </option>
                                    </Select>
                                    <p
                                        v-if="
                                            getProfileError('kabupaten_ktp')
                                        "
                                        class="text-xs text-destructive font-medium flex items-center gap-1"
                                    >
                                        <AlertCircle
                                            class="h-3.5 w-3.5 shrink-0"
                                        />
                                        {{
                                            getProfileError("kabupaten_ktp")
                                        }}
                                    </p>
                                </div>

                                <div class="space-y-1.5">
                                    <Label
                                        for="edit_ktp_dist"
                                        class="flex items-center justify-between"
                                    >
                                        <span>Kecamatan KTP</span>
                                        <Loader2
                                            v-if="isKtpDistLoading"
                                            class="h-3 w-3 animate-spin text-primary"
                                        />
                                    </Label>
                                    <Select
                                        id="edit_ktp_dist"
                                        v-model="selectedKtpDistId"
                                        @update:modelValue="onKtpDistChange"
                                        :disabled="
                                            !selectedKtpRegId ||
                                            isKtpDistLoading
                                        "
                                        required
                                        :placeholder="
                                            isKtpDistLoading
                                                ? 'Memuat kecamatan...'
                                                : 'Pilih Kecamatan'
                                        "
                                    >
                                        <option
                                            v-for="dist in ktpDistricts"
                                            :key="dist.id"
                                            :value="dist.id"
                                        >
                                            {{
                                                formatWilayahName(dist.name)
                                            }}
                                        </option>
                                    </Select>
                                    <p
                                        v-if="
                                            getProfileError('kecamatan_ktp')
                                        "
                                        class="text-xs text-destructive font-medium flex items-center gap-1"
                                    >
                                        <AlertCircle
                                            class="h-3.5 w-3.5 shrink-0"
                                        />
                                        {{
                                            getProfileError("kecamatan_ktp")
                                        }}
                                    </p>
                                </div>

                                <div class="space-y-1.5">
                                    <Label
                                        for="edit_ktp_vill"
                                        class="flex items-center justify-between"
                                    >
                                        <span>Desa / Kelurahan KTP</span>
                                        <Loader2
                                            v-if="isKtpVillLoading"
                                            class="h-3 w-3 animate-spin text-primary"
                                        />
                                    </Label>
                                    <Select
                                        id="edit_ktp_vill"
                                        v-model="
                                            formProfile.desa_kelurahan_ktp
                                        "
                                        @update:modelValue="
                                            clearProfileError(
                                                'desa_kelurahan_ktp',
                                            )
                                        "
                                        :disabled="
                                            !selectedKtpDistId ||
                                            isKtpVillLoading
                                        "
                                        required
                                        :placeholder="
                                            isKtpVillLoading
                                                ? 'Memuat desa/kelurahan...'
                                                : 'Pilih Desa/Kelurahan'
                                        "
                                    >
                                        <option
                                            v-for="vill in ktpVillages"
                                            :key="vill.id"
                                            :value="
                                                formatWilayahName(vill.name)
                                            "
                                        >
                                            {{
                                                formatWilayahName(vill.name)
                                            }}
                                        </option>
                                    </Select>
                                    <p
                                        v-if="
                                            getProfileError(
                                                'desa_kelurahan_ktp',
                                            )
                                        "
                                        class="text-xs text-destructive font-medium flex items-center gap-1"
                                    >
                                        <AlertCircle
                                            class="h-3.5 w-3.5 shrink-0"
                                        />
                                        {{
                                            getProfileError(
                                                "desa_kelurahan_ktp",
                                            )
                                        }}
                                    </p>
                                </div>

                                <div class="space-y-1.5 sm:col-span-2">
                                    <Label
                                        for="edit_ktp_kode_pos"
                                        >Kode Pos KTP (5 Digit)</Label
                                    >
                                    <Input
                                        id="edit_ktp_kode_pos"
                                        v-model="formProfile.kode_pos_ktp"
                                        placeholder="Contoh: 81161"
                                        maxlength="5"
                                        required
                                        @input="
                                            formProfile.kode_pos_ktp =
                                                formProfile.kode_pos_ktp
                                                    .replace(/\D/g, '')
                                                    .slice(0, 5);
                                            clearProfileError(
                                                'kode_pos_ktp',
                                            );
                                        "
                                        :className="
                                            getProfileError('kode_pos_ktp')
                                                ? 'border-destructive'
                                                : ''
                                        "
                                    />
                                    <p
                                        v-if="
                                            getProfileError('kode_pos_ktp')
                                        "
                                        class="text-xs text-destructive font-medium flex items-center gap-1"
                                    >
                                        <AlertCircle
                                            class="h-3.5 w-3.5 shrink-0"
                                        />
                                        {{
                                            getProfileError("kode_pos_ktp")
                                        }}
                                    </p>
                                </div>

                                <div class="space-y-1.5 sm:col-span-2">
                                    <Label
                                        for="edit_ktp_alamat_lengkap"
                                        >Alamat Lengkap Sesuai KTP</Label
                                    >
                                    <textarea
                                        id="edit_ktp_alamat_lengkap"
                                        v-model="
                                            formProfile.alamat_lengkap_ktp
                                        "
                                        rows="2"
                                        placeholder="Nama jalan, nomor rumah, RT/RW, gang..."
                                        required
                                        @input="
                                            clearProfileError(
                                                'alamat_lengkap_ktp',
                                            )
                                        "
                                        :class="
                                            'flex w-full rounded-md border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 ' +
                                            (getProfileError(
                                                'alamat_lengkap_ktp',
                                            )
                                                ? 'border-destructive focus-visible:ring-destructive'
                                                : 'border-input')
                                        "
                                    ></textarea>
                                    <p
                                        v-if="
                                            getProfileError(
                                                'alamat_lengkap_ktp',
                                            )
                                        "
                                        class="text-xs text-destructive font-medium flex items-center gap-1"
                                    >
                                        <AlertCircle
                                            class="h-3.5 w-3.5 shrink-0"
                                        />
                                        {{
                                            getProfileError(
                                                "alamat_lengkap_ktp",
                                            )
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Section B: Alamat Domisili -->
                        <div
                            class="pt-4 border-t border-slate-200/80 space-y-4"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <MapPin class="h-4 w-4 text-primary shrink-0" />
                                    <h4
                                        class="text-xs font-bold text-slate-800 uppercase tracking-wider"
                                    >
                                        Alamat Domisili (Wilayah API)
                                    </h4>
                                </div>
                                <button
                                    type="button"
                                    @click="copyKtpToDomisili"
                                    :disabled="!selectedKtpProvId"
                                    class="text-xs font-semibold text-primary hover:underline flex items-center gap-1 shrink-0 cursor-pointer disabled:opacity-40"
                                >
                                    <Copy class="h-3 w-3" />
                                    <span>Sama dengan KTP</span>
                                </button>
                            </div>

                            <div
                                class="grid grid-cols-1 sm:grid-cols-2 gap-4"
                            >
                                <div class="space-y-1.5">
                                    <Label
                                        for="edit_dom_prov"
                                        class="flex items-center gap-1.5"
                                    >
                                        <span>Provinsi Domisili</span>
                                        <Loader2
                                            v-if="isProvincesLoading"
                                            class="h-3 w-3 animate-spin text-primary"
                                        />
                                    </Label>
                                    <Select
                                        id="edit_dom_prov"
                                        v-model="selectedDomProvId"
                                        @update:modelValue="onDomProvChange"
                                        :disabled="isProvincesLoading"
                                        required
                                        :placeholder="
                                            isProvincesLoading
                                                ? 'Memuat provinsi...'
                                                : 'Pilih Provinsi'
                                        "
                                    >
                                        <option
                                            v-for="prov in provincesList"
                                            :key="prov.id"
                                            :value="prov.id"
                                        >
                                            {{
                                                formatWilayahName(prov.name)
                                            }}
                                        </option>
                                    </Select>
                                    <p
                                        v-if="
                                            getProfileError(
                                                'provinsi_domisili',
                                            )
                                        "
                                        class="text-xs text-destructive font-medium flex items-center gap-1"
                                    >
                                        <AlertCircle
                                            class="h-3.5 w-3.5 shrink-0"
                                        />
                                        {{
                                            getProfileError(
                                                "provinsi_domisili",
                                            )
                                        }}
                                    </p>
                                </div>

                                <!-- Kabupaten Domisili -->
                                <div class="space-y-1.5">
                                    <Label
                                        for="edit_dom_reg"
                                        class="flex items-center justify-between"
                                    >
                                        <span
                                            >Kabupaten / Kota Domisili</span
                                        >
                                        <Loader2
                                            v-if="isDomRegLoading"
                                            class="h-3 w-3 animate-spin text-primary"
                                        />
                                    </Label>
                                    <Select
                                        id="edit_dom_reg"
                                        v-model="selectedDomRegId"
                                        @update:modelValue="onDomRegChange"
                                        :disabled="
                                            !selectedDomProvId ||
                                            isDomRegLoading
                                        "
                                        required
                                        :placeholder="
                                            isDomRegLoading
                                                ? 'Memuat kabupaten/kota...'
                                                : 'Pilih Kabupaten/Kota'
                                        "
                                    >
                                        <option
                                            v-for="reg in domRegencies"
                                            :key="reg.id"
                                            :value="reg.id"
                                        >
                                            {{
                                                formatKabupatenName(
                                                    reg.name,
                                                )
                                            }}
                                        </option>
                                    </Select>
                                    <p
                                        v-if="
                                            getProfileError(
                                                'kabupaten_domisili',
                                            )
                                        "
                                        class="text-xs text-destructive font-medium flex items-center gap-1"
                                    >
                                        <AlertCircle
                                            class="h-3.5 w-3.5 shrink-0"
                                        />
                                        {{
                                            getProfileError(
                                                "kabupaten_domisili",
                                            )
                                        }}
                                    </p>
                                </div>

                                <div class="space-y-1.5">
                                    <Label
                                        for="edit_dom_dist"
                                        class="flex items-center justify-between"
                                    >
                                        <span>Kecamatan Domisili</span>
                                        <Loader2
                                            v-if="isDomDistLoading"
                                            class="h-3 w-3 animate-spin text-primary"
                                        />
                                    </Label>
                                    <Select
                                        id="edit_dom_dist"
                                        v-model="selectedDomDistId"
                                        @update:modelValue="onDomDistChange"
                                        :disabled="
                                            !selectedDomRegId ||
                                            isDomDistLoading
                                        "
                                        required
                                        :placeholder="
                                            isDomDistLoading
                                                ? 'Memuat kecamatan...'
                                                : 'Pilih Kecamatan'
                                        "
                                    >
                                        <option
                                            v-for="dist in domDistricts"
                                            :key="dist.id"
                                            :value="dist.id"
                                        >
                                            {{
                                                formatWilayahName(dist.name)
                                            }}
                                        </option>
                                    </Select>
                                    <p
                                        v-if="
                                            getProfileError(
                                                'kecamatan_domisili',
                                            )
                                        "
                                        class="text-xs text-destructive font-medium flex items-center gap-1"
                                    >
                                        <AlertCircle
                                            class="h-3.5 w-3.5 shrink-0"
                                        />
                                        {{
                                            getProfileError(
                                                "kecamatan_domisili",
                                            )
                                        }}
                                    </p>
                                </div>

                                <div class="space-y-1.5">
                                    <Label
                                        for="edit_dom_vill"
                                        class="flex items-center justify-between"
                                    >
                                        <span
                                            >Desa / Kelurahan Domisili</span
                                        >
                                        <Loader2
                                            v-if="isDomVillLoading"
                                            class="h-3 w-3 animate-spin text-primary"
                                        />
                                    </Label>
                                    <Select
                                        id="edit_dom_vill"
                                        v-model="
                                            formProfile.desa_kelurahan_domisili
                                        "
                                        @update:modelValue="
                                            clearProfileError(
                                                'desa_kelurahan_domisili',
                                            )
                                        "
                                        :disabled="
                                            !selectedDomDistId ||
                                            isDomVillLoading
                                        "
                                        required
                                        :placeholder="
                                            isDomVillLoading
                                                ? 'Memuat desa/kelurahan...'
                                                : 'Pilih Desa/Kelurahan'
                                        "
                                    >
                                        <option
                                            v-for="vill in domVillages"
                                            :key="vill.id"
                                            :value="
                                                formatWilayahName(vill.name)
                                            "
                                        >
                                            {{
                                                formatWilayahName(vill.name)
                                            }}
                                        </option>
                                    </Select>
                                    <p
                                        v-if="
                                            getProfileError(
                                                'desa_kelurahan_domisili',
                                            )
                                        "
                                        class="text-xs text-destructive font-medium flex items-center gap-1"
                                    >
                                        <AlertCircle
                                            class="h-3.5 w-3.5 shrink-0"
                                        />
                                        {{
                                            getProfileError(
                                                "desa_kelurahan_domisili",
                                            )
                                        }}
                                    </p>
                                </div>

                                <div class="space-y-1.5 sm:col-span-2">
                                    <Label
                                        for="edit_dom_kode_pos"
                                        >Kode Pos Domisili (5 Digit)</Label
                                    >
                                    <Input
                                        id="edit_dom_kode_pos"
                                        v-model="
                                            formProfile.kode_pos_domisili
                                        "
                                        placeholder="Contoh: 81161"
                                        maxlength="5"
                                        required
                                        @input="
                                            formProfile.kode_pos_domisili =
                                                formProfile.kode_pos_domisili
                                                    .replace(/\D/g, '')
                                                    .slice(0, 5);
                                            clearProfileError(
                                                'kode_pos_domisili',
                                            );
                                        "
                                        :className="
                                            getProfileError('kode_pos_domisili')
                                                ? 'border-destructive'
                                                : ''
                                        "
                                    />
                                    <p
                                        v-if="
                                            getProfileError('kode_pos_domisili')
                                        "
                                        class="text-xs text-destructive font-medium flex items-center gap-1"
                                    >
                                        <AlertCircle
                                            class="h-3.5 w-3.5 shrink-0"
                                        />
                                        {{
                                            getProfileError("kode_pos_domisili")
                                        }}
                                    </p>
                                </div>

                                <div class="space-y-1.5 sm:col-span-2">
                                    <Label
                                        for="edit_dom_alamat_lengkap"
                                        >Alamat Lengkap Domisili</Label
                                    >
                                    <textarea
                                        id="edit_dom_alamat_lengkap"
                                        v-model="
                                            formProfile.alamat_lengkap_domisili
                                        "
                                        rows="2"
                                        placeholder="Nama jalan, nomor rumah, RT/RW, patokan tempat tinggal saat ini..."
                                        required
                                        @input="
                                            clearProfileError(
                                                'alamat_lengkap_domisili',
                                            )
                                        "
                                        :class="
                                            'flex w-full rounded-md border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 ' +
                                            (getProfileError(
                                                'alamat_lengkap_domisili',
                                            )
                                                ? 'border-destructive focus-visible:ring-destructive'
                                                : 'border-input')
                                        "
                                    ></textarea>
                                    <p
                                        v-if="
                                            getProfileError(
                                                'alamat_lengkap_domisili',
                                            )
                                        "
                                        class="text-xs text-destructive font-medium flex items-center gap-1"
                                    >
                                        <AlertCircle
                                            class="h-3.5 w-3.5 shrink-0"
                                        />
                                        {{
                                            getProfileError(
                                                "alamat_lengkap_domisili",
                                            )
                                        }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="pt-4 border-t border-slate-200 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                @click="cancelEditProfile"
                                :disabled="formProfile.processing"
                                className="w-full sm:w-auto flex items-center justify-center gap-1.5 text-slate-600 cursor-pointer"
                            >
                                <X class="h-3.5 w-3.5" />
                                <span>Batal</span>
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                @click="submitEditProfile"
                                :disabled="formProfile.processing"
                                className="w-full sm:w-auto flex items-center justify-center gap-1.5 bg-primary text-white cursor-pointer"
                            >
                                <Loader2
                                    v-if="formProfile.processing"
                                    class="h-3.5 w-3.5 animate-spin"
                                />
                                <Save v-else class="h-3.5 w-3.5" />
                                <span>Simpan Perubahan</span>
                            </Button>
                        </div>
                    </div>
                </CardContent>
            </div>
        </Card>

        <!-- Peta Lokasi Domisili Kepala SPPG (col-span-1) -->
        <Card
            className="bg-white border-slate-200 flex flex-col justify-between"
        >
            <div>
                <CardHeader className="border-b border-slate-100 pb-3">
                    <CardTitle
                        className="text-base font-bold flex items-center gap-2"
                    >
                        <MapPin class="h-4 w-4 text-primary" />
                        <span>Titik Koordinat & Alamat</span>
                    </CardTitle>
                    <CardDescription class="text-xs">{{
                        isEditingProfile
                            ? "Klik peta atau geser pin untuk menentukan titik koordinat domisili"
                            : "Koordinat peta dan alamat Kepala SPPG"
                    }}</CardDescription>
                </CardHeader>
                <CardContent className="p-4 space-y-3">
                    <MapPicker
                        :key="
                            isEditingProfile
                                ? 'profile-map-edit'
                                : 'profile-map-view'
                        "
                        v-if="
                            !isEditingProfile
                                ? user?.latitude_domisili &&
                                  user?.longitude_domisili
                                : true
                        "
                        :latitude="
                            !isEditingProfile
                                ? user?.latitude_domisili
                                : formProfile.latitude_domisili
                        "
                        :longitude="
                            !isEditingProfile
                                ? user?.longitude_domisili
                                : formProfile.longitude_domisili
                        "
                        :readonly="!isEditingProfile"
                        height="240px"
                        label="Titik Koordinat Domisili"
                        @update:latitude="
                            (val) => {
                                formProfile.latitude_domisili = val;
                                clearProfileError('latitude_domisili');
                            }
                        "
                        @update:longitude="
                            (val) => {
                                formProfile.longitude_domisili = val;
                                clearProfileError('latitude_domisili');
                            }
                        "
                    />
                    <div
                        v-else
                        class="h-44 rounded-lg bg-slate-100 flex items-center justify-center text-slate-400 text-xs"
                    >
                        Peta koordinat domisili belum diatur
                    </div>

                    <p
                        v-if="getProfileError('latitude_domisili')"
                        class="text-xs text-destructive font-medium flex items-center gap-1"
                    >
                        <AlertCircle class="h-3.5 w-3.5 shrink-0" />
                        {{ getProfileError("latitude_domisili") }}
                    </p>

                    <!-- Alamat KTP & Domisili Preview -->
                    <div class="space-y-2.5 pt-1">
                        <!-- Alamat Sesuai KTP -->
                        <div
                            class="p-3 rounded-lg bg-slate-50 border border-slate-100 space-y-1.5"
                        >
                            <div class="flex items-center justify-between">
                                <span
                                    class="text-xs text-slate-500 font-semibold uppercase tracking-wider text-[11px]"
                                    >Alamat Sesuai KTP</span
                                >
                            </div>
                            <div
                                class="text-xs sm:text-sm font-semibold text-slate-800 leading-relaxed"
                            >
                                <span>
                                    {{
                                        !isEditingProfile
                                            ? [
                                                  user.desa_kelurahan_ktp
                                                      ? `Desa/Kelurahan ${user.desa_kelurahan_ktp}`
                                                      : "",
                                                  user.kecamatan_ktp
                                                      ? `Kecamatan ${user.kecamatan_ktp}`
                                                      : "",
                                                  user.kabupaten_ktp
                                                      ? `Kabupaten/Kota ${user.kabupaten_ktp}`
                                                      : "",
                                                  user.provinsi_ktp
                                                      ? `Provinsi ${user.provinsi_ktp}${user.kode_pos_ktp ? ` (${user.kode_pos_ktp})` : ""}`
                                                      : user.kode_pos_ktp
                                                        ? `(${user.kode_pos_ktp})`
                                                        : "",
                                              ]
                                                  .filter(Boolean)
                                                  .join(", ") || "-"
                                            : liveKtpAddress
                                    }}
                                </span>
                            </div>
                            <div
                                v-if="
                                    (!isEditingProfile &&
                                        user.alamat_lengkap_ktp) ||
                                    (isEditingProfile &&
                                        formProfile.alamat_lengkap_ktp)
                                "
                                class="pt-1 border-t border-slate-200/60 text-xs text-slate-600"
                            >
                                <span
                                    class="font-medium text-slate-500 block text-[11px]"
                                    >Alamat Lengkap:</span
                                >
                                <span
                                    class="font-normal text-slate-800 mt-0.5 block"
                                    >{{
                                        !isEditingProfile
                                            ? user.alamat_lengkap_ktp
                                            : formProfile.alamat_lengkap_ktp
                                    }}</span
                                >
                            </div>
                        </div>

                        <!-- Alamat Domisili -->
                        <div
                            class="p-3 rounded-lg bg-slate-50 border border-slate-100 space-y-1.5"
                        >
                            <div class="flex items-center justify-between">
                                <span
                                    class="text-xs text-slate-500 font-semibold uppercase tracking-wider text-[11px]"
                                    >Alamat Domisili</span
                                >
                            </div>
                            <div
                                class="text-xs sm:text-sm font-semibold text-slate-800 leading-relaxed"
                            >
                                <span>
                                    {{
                                        !isEditingProfile
                                            ? [
                                                  user.desa_kelurahan_domisili
                                                      ? `Desa/Kelurahan ${user.desa_kelurahan_domisili}`
                                                      : "",
                                                  user.kecamatan_domisili
                                                      ? `Kecamatan ${user.kecamatan_domisili}`
                                                      : "",
                                                  user.kabupaten_domisili
                                                      ? `Kabupaten/Kota ${user.kabupaten_domisili}`
                                                      : "",
                                                  user.provinsi_domisili
                                                      ? `Provinsi ${user.provinsi_domisili}${user.kode_pos_domisili ? ` (${user.kode_pos_domisili})` : ""}`
                                                      : user.kode_pos_domisili
                                                        ? `(${user.kode_pos_domisili})`
                                                        : "",
                                              ]
                                                  .filter(Boolean)
                                                  .join(", ") || "-"
                                            : liveDomisiliAddress
                                    }}
                                </span>
                            </div>
                            <div
                                v-if="
                                    (!isEditingProfile &&
                                        user.alamat_lengkap_domisili) ||
                                    (isEditingProfile &&
                                        formProfile.alamat_lengkap_domisili)
                                "
                                class="pt-1 border-t border-slate-200/60 text-xs text-slate-600"
                            >
                                <span
                                    class="font-medium text-slate-500 block text-[11px]"
                                    >Alamat Lengkap:</span
                                >
                                <span
                                    class="font-normal text-slate-800 mt-0.5 block"
                                    >{{
                                        !isEditingProfile
                                            ? user.alamat_lengkap_domisili
                                            : formProfile.alamat_lengkap_domisili
                                    }}</span
                                >
                            </div>
                        </div>
                    </div>
                </CardContent>
            </div>
        </Card>
        </div>
    </div>
</template>
