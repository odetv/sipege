<script setup>
import { ref, computed } from "vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import axios from "axios";
import AppLayout from "@/Layouts/AppLayout.vue";
import DashboardProfileTab from "@/Pages/Dashboard/Partials/DashboardProfileTab.vue";
import Card from "@/Components/ui/Card.vue";
import CardHeader from "@/Components/ui/CardHeader.vue";
import CardTitle from "@/Components/ui/CardTitle.vue";
import CardDescription from "@/Components/ui/CardDescription.vue";
import CardContent from "@/Components/ui/CardContent.vue";
import Button from "@/Components/ui/Button.vue";
import Input from "@/Components/ui/Input.vue";
import Label from "@/Components/ui/Label.vue";
import { useToast } from "@/Services/toast";
import { formatTanggalWaktuIndo } from "@/lib/utils";
import { ArrowLeft, KeyRound, Eye, EyeOff, Loader2, Save, ShieldCheck, AlertCircle, Copy, Check, RefreshCw, ShieldAlert, CreditCard, Calendar, Clock, X, User as UserIcon } from "lucide-vue-next";

const props = defineProps({
    user: {
        type: Object,
        required: true,
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    twoFactorEnabled: {
        type: Boolean,
        default: false,
    },
    subscription: {
        type: Object,
        default: null,
    },
});

const toast = useToast();

const isSuperAdmin = computed(() => props.user?.role === "superadmin");

const roleLabel = computed(() => {
    if (isSuperAdmin.value) return "Superadmin Platform";
    if (props.user?.jabatan) return props.user.jabatan;
    if (props.user?.role === "administrator") return "Administrator Unit";
    if (props.user?.role === "member") return "Member Unit";
    return "Guest";
});

const fullName = computed(() => {
    const u = props.user;
    if (!u || !u.nama) return "Pengguna";
    if (u.nama_lengkap) return u.nama_lengkap;
    const parts = [];
    if (u.gelar_depan) parts.push(String(u.gelar_depan).trim());
    parts.push(String(u.nama).trim());
    let nameStr = parts.join(" ");
    if (u.gelar_belakang) {
        nameStr += ", " + String(u.gelar_belakang).trim();
    }
    return nameStr;
});

const userInitials = computed(() => {
    const name = props.user?.nama || props.user?.name;
    if (!name) return "U";
    const words = String(name).trim().split(" ");
    if (words.length >= 2) {
        return (words[0].charAt(0) + words[1].charAt(0)).toUpperCase();
    }
    return String(name).substring(0, 2).toUpperCase();
});

const domisiliFullAddress = computed(() => {
    const u = props.user || {};
    const pos = u.kode_pos_domisili;
    const wilayah = [
        u.desa_kelurahan_domisili ? `Desa/Kelurahan ${u.desa_kelurahan_domisili}` : "",
        u.kecamatan_domisili ? `Kecamatan ${u.kecamatan_domisili}` : "",
        u.kabupaten_domisili ? `Kabupaten/Kota ${u.kabupaten_domisili}` : "",
        u.provinsi_domisili
            ? `Provinsi ${u.provinsi_domisili}${pos ? ` (${pos})` : ""}`
            : pos
              ? `(${pos})`
              : "",
    ]
        .filter(Boolean)
        .join(", ");

    if (u.alamat_lengkap_domisili) {
        return `${u.alamat_lengkap_domisili}, ${wilayah}`;
    }
    return wilayah;
});

// Form Identitas Superadmin (Nama Lengkap, Email, dan konfirmasi kata sandi bila email diganti)
const showSuperadminEmailPass = ref(false);
const superadminProfileForm = useForm({
    nama: props.user?.nama || "",
    email: props.user?.email || "",
    current_password: "",
});

const isSuperAdminEmailChanged = computed(() => {
    const draft = String(superadminProfileForm.email || "").trim().toLowerCase();
    const current = String(props.user?.email || "").trim().toLowerCase();
    return draft !== "" && draft !== current;
});

function submitSuperadminProfile() {
    superadminProfileForm.put(route("profile.update", undefined, false), {
        preserveScroll: true,
        onSuccess: () => {
            superadminProfileForm.current_password = "";
        },
        onError: (errors) => {
            const firstErr = Object.values(errors || {})[0] || "Gagal memperbarui profil Superadmin.";
            toast.error(String(firstErr));
        },
    });
}

// Form Ubah Kata Sandi
const showCurrentPass = ref(false);
const showNewPass = ref(false);
const showConfirmPass = ref(false);

const passwordForm = useForm({
    current_password: "",
    password: "",
    password_confirmation: "",
});

function submitPassword() {
    passwordForm.put(route("password.update", undefined, false), {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset();
            toast.success("Kata sandi akun Anda berhasil diperbarui.");
        },
    });
}

// Manajemen 2FA (TOTP)
const is2faEnabled = ref(Boolean(props.twoFactorEnabled));
const twoFactorPassword = ref("");
const show2faPass = ref(false);
const twoFactorCode = ref("");
const twoFactorSetup = ref(null); // { secret, otpauth_uri }
const twoFactorRecoveryCodes = ref([]);
const twoFactorBusy = ref(false);
const twoFactorError = ref("");
const copiedKey = ref("");

async function prepareTwoFactor() {
    if (twoFactorBusy.value) return;
    twoFactorError.value = "";
    twoFactorBusy.value = true;
    try {
        const res = await axios.post(route("profile.two-factor.prepare", undefined, false), {
            current_password: twoFactorPassword.value,
        });
        twoFactorSetup.value = res.data;
        twoFactorRecoveryCodes.value = [];
    } catch (e) {
        twoFactorError.value = e?.response?.data?.errors?.current_password?.[0] || e?.response?.data?.message || "Gagal menyiapkan kunci 2FA.";
    } finally {
        twoFactorBusy.value = false;
    }
}

async function enableTwoFactor() {
    if (twoFactorBusy.value) return;
    twoFactorError.value = "";
    twoFactorBusy.value = true;
    try {
        const res = await axios.post(route("profile.two-factor.enable", undefined, false), {
            current_password: twoFactorPassword.value,
            code: twoFactorCode.value,
        });
        is2faEnabled.value = true;
        twoFactorSetup.value = null;
        twoFactorCode.value = "";
        twoFactorPassword.value = "";
        twoFactorRecoveryCodes.value = res.data?.recovery_codes || [];
        toast.success("Autentikasi dua faktor (2FA) berhasil diaktifkan.");
    } catch (e) {
        twoFactorError.value =
            e?.response?.data?.errors?.code?.[0] ||
            e?.response?.data?.errors?.current_password?.[0] ||
            e?.response?.data?.message ||
            "Kode autentikasi tidak valid.";
    } finally {
        twoFactorBusy.value = false;
    }
}

async function regenerateTwoFactorRecovery() {
    if (twoFactorBusy.value) return;
    twoFactorError.value = "";
    twoFactorBusy.value = true;
    try {
        const res = await axios.post(route("profile.two-factor.recovery-codes", undefined, false), {
            current_password: twoFactorPassword.value,
        });
        twoFactorRecoveryCodes.value = res.data?.recovery_codes || [];
        twoFactorPassword.value = "";
        toast.success("Kode pemulihan 2FA baru berhasil dibuat.");
    } catch (e) {
        twoFactorError.value = e?.response?.data?.errors?.current_password?.[0] || e?.response?.data?.message || "Gagal membuat ulang kode pemulihan.";
    } finally {
        twoFactorBusy.value = false;
    }
}

async function disableTwoFactor() {
    if (twoFactorBusy.value) return;
    twoFactorError.value = "";
    twoFactorBusy.value = true;
    try {
        await axios.delete(route("profile.two-factor.disable", undefined, false), {
            data: { current_password: twoFactorPassword.value },
        });
        is2faEnabled.value = false;
        twoFactorSetup.value = null;
        twoFactorRecoveryCodes.value = [];
        twoFactorPassword.value = "";
        toast.success("Autentikasi dua faktor (2FA) telah dinonaktifkan.");
    } catch (e) {
        twoFactorError.value = e?.response?.data?.errors?.current_password?.[0] || e?.response?.data?.message || "Gagal menonaktifkan 2FA.";
    } finally {
        twoFactorBusy.value = false;
    }
}

function copyText(val, label) {
    if (!val || !navigator?.clipboard) return;
    navigator.clipboard.writeText(val).then(() => {
        copiedKey.value = label;
        setTimeout(() => {
            if (copiedKey.value === label) copiedKey.value = "";
        }, 1800);
    });
}

function formatRupiah(val) {
    const num = Number(val) || 0;
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        minimumFractionDigits: 0,
    }).format(num);
}

function formatSisaHari(days) {
    if (days === null || days === undefined) return "Belum terjadwal";
    if (days < 0) return `Sudah berakhir ${Math.abs(days)} hari lalu`;
    if (days === 0) return "Berakhir hari ini";
    return `Sisa ${days} hari`;
}
</script>

<template>
    <Head title="Profil Saya - SIPEGE" />

    <AppLayout
        title="Profil Saya"
        :subtitle="isSuperAdmin ? 'Kelola identitas dasar (nama lengkap, email, dan kata sandi) akun Superadmin Platform' : 'Perbarui biodata lengkap Anda (otomatis tersinkron ke Dashboard dan Daftar Petugas unit)'"
        :user="user"
        :unit-sppg="unitSppg"
    >
        <div class="space-y-6 pb-16">
            <!-- Header Ringkas -->
            <div class="bg-white border border-slate-200 rounded-xl p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4 shadow-2xs">
                <div class="space-y-1.5 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <Link
                            :href="route('dashboard', undefined, false)"
                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 px-2.5 py-1.5 rounded-lg transition-colors"
                        >
                            <ArrowLeft class="w-3.5 h-3.5" aria-hidden="true" />
                            <span>Kembali ke Dashboard</span>
                        </Link>
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-50 text-blue-800 border border-blue-200">
                            <ShieldCheck class="w-3 h-3" aria-hidden="true" />
                            <span>{{ roleLabel }}</span>
                        </span>
                    </div>
                    <h1 class="text-lg sm:text-xl font-extrabold text-slate-900 tracking-tight truncate">
                        {{ isSuperAdmin ? "Identitas &amp; Keamanan Akun Superadmin" : "Pengaturan Profil Lengkap" }}
                    </h1>
                    <p class="text-xs text-slate-600">
                        <template v-if="isSuperAdmin">
                            Akun Superadmin Platform menggunakan identitas ringkas berupa Nama Lengkap, Email, dan Kata Sandi (+ 2FA).
                        </template>
                        <template v-else>
                            Perubahan profil pada akun ini otomatis memperbarui data Anda di Dashboard{{ unitSppg ? ` dan Daftar Petugas (${unitSppg.nama})` : '' }}.
                        </template>
                    </p>
                </div>
            </div>

            <!-- Rincian Paket Langganan (Khusus Non-Superadmin) -->
            <Card v-if="!isSuperAdmin && subscription" className="w-full bg-white border-slate-200">
                <CardHeader className="border-b border-slate-100 pb-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex items-start sm:items-center gap-3">
                            <div class="h-10 w-10 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 flex items-center justify-center shrink-0">
                                <CreditCard class="h-5 w-5" aria-hidden="true" />
                            </div>
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <CardTitle className="text-base font-bold text-slate-900">
                                        Informasi Paket Langganan
                                    </CardTitle>
                                    <span
                                        class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                                        :class="
                                            subscription.is_expired
                                                ? 'bg-rose-50 text-rose-800 border-rose-200'
                                                : subscription.is_subscription_active
                                                    ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                                    : 'bg-amber-50 text-amber-900 border-amber-200'
                                        "
                                    >
                                        {{ subscription.status_langganan_label }}
                                    </span>
                                </div>
                                <CardDescription class="text-xs mt-0.5">
                                    Rincian paket layanan, status pembayaran, dan masa berlaku langganan akun Anda.
                                </CardDescription>
                            </div>
                        </div>

                        <Link
                            v-if="subscription.can_manage_subscription && subscription.extend_url"
                            :href="subscription.extend_url"
                            class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-colors shrink-0"
                        >
                            <CreditCard class="h-3.5 w-3.5" aria-hidden="true" />
                            <span>{{ subscription.is_subscription_active || subscription.is_expired ? 'Perpanjang Paket' : 'Pilih Paket' }}</span>
                        </Link>
                    </div>
                </CardHeader>

                <CardContent className="p-5 sm:p-6 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                            <span class="text-[11px] font-semibold text-slate-500 block">Paket &amp; Siklus</span>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="text-sm font-extrabold text-slate-900">{{ subscription.paket_nama }}</span>
                                <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[10.5px] font-bold text-slate-700">
                                    {{ subscription.siklus_label }}
                                </span>
                            </div>
                            <span class="text-xs font-bold text-blue-700 block">
                                {{ subscription.paket_kode === 'free' ? 'Rp 0 (Gratis)' : formatRupiah(subscription.nominal) }}
                            </span>
                        </div>

                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                            <span class="text-[11px] font-semibold text-slate-500 block">Status Pembayaran</span>
                            <div>
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-bold border"
                                    :class="
                                        subscription.status_pembayaran === 'lunas'
                                            ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                            : subscription.status_pembayaran === 'menunggu_pembayaran'
                                                ? 'bg-amber-50 text-amber-900 border-amber-200'
                                                : 'bg-white text-slate-700 border-slate-200'
                                    "
                                >
                                    {{ subscription.status_pembayaran_label }}
                                </span>
                            </div>
                            <span v-if="subscription.pengajuan_at" class="text-[11px] text-slate-600 block">
                                Diajukan: {{ subscription.pengajuan_at }}
                            </span>
                            <span v-else-if="subscription.has_used_trial" class="text-[11px] text-slate-600 block">
                                Kuota trial sudah terpakai
                            </span>
                        </div>

                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                            <span class="text-[11px] font-semibold text-slate-500 flex items-center gap-1">
                                <Calendar class="h-3 w-3 text-slate-500" aria-hidden="true" />
                                <span>Mulai Aktif</span>
                            </span>
                            <span class="text-sm font-bold text-slate-900 block">
                                {{ subscription.tgl_mulai || 'Belum aktif' }}
                            </span>
                            <span v-if="subscription.paket_keterangan" class="text-[11px] text-slate-600 block line-clamp-2">
                                {{ subscription.paket_keterangan }}
                            </span>
                        </div>

                        <div
                            class="p-3.5 rounded-xl border space-y-1"
                            :class="
                                subscription.is_expired
                                    ? 'bg-rose-50/70 border-rose-200'
                                    : 'bg-slate-50 border-slate-200'
                            "
                        >
                            <span class="text-[11px] font-semibold flex items-center gap-1" :class="subscription.is_expired ? 'text-rose-700' : 'text-slate-500'">
                                <Clock class="h-3 w-3" aria-hidden="true" />
                                <span>Masa Berlaku Hingga</span>
                            </span>
                            <span class="text-sm font-bold block" :class="subscription.is_expired ? 'text-rose-800' : 'text-slate-900'">
                                {{ subscription.tgl_berakhir || '-' }}
                            </span>
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-bold"
                                :class="
                                    subscription.is_expired
                                        ? 'bg-rose-100 text-rose-800'
                                        : subscription.sisa_hari !== null && subscription.sisa_hari <= 7
                                            ? 'bg-amber-100 text-amber-900'
                                            : 'bg-emerald-100 text-emerald-800'
                                "
                            >
                                {{ formatSisaHari(subscription.sisa_hari) }}
                            </span>
                            <span v-if="subscription.tgl_diperpanjang" class="text-[11px] text-blue-700 font-medium block">
                                Diperpanjang: {{ subscription.tgl_diperpanjang }}
                            </span>
                        </div>
                    </div>

                    <div v-if="subscription.paket_feature_matrix" class="pt-2 border-t border-slate-100 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[11px] font-bold uppercase tracking-wide text-slate-600">
                                Cakupan Fitur Paket ({{ subscription.paket_nama }})
                            </span>
                            <span class="px-2 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] font-bold tabular-nums">
                                {{ subscription.paket_feature_matrix.included_count }}/{{ subscription.paket_feature_matrix.total_count }} Fitur Aktif
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                            <div
                                v-for="item in subscription.paket_feature_matrix.included"
                                :key="`prof-inc-${item.key}`"
                                class="flex items-start gap-1.5 px-2.5 py-2 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-800 leading-snug"
                            >
                                <Check class="h-3.5 w-3.5 text-emerald-600 shrink-0 mt-0.5 stroke-[2.5]" aria-hidden="true" />
                                <span>{{ item.label }}</span>
                            </div>
                        </div>

                        <div v-if="subscription.paket_feature_matrix.excluded?.length > 0" class="space-y-1.5 pt-1">
                            <span class="text-[10.5px] font-bold uppercase tracking-wide text-slate-500 block">
                                Tidak Termasuk Dalam Paket Ini ({{ subscription.paket_feature_matrix.excluded.length }})
                            </span>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                                <div
                                    v-for="item in subscription.paket_feature_matrix.excluded"
                                    :key="`prof-exc-${item.key}`"
                                    class="flex items-start gap-1.5 px-2.5 py-1.5 rounded-lg bg-slate-50/50 border border-dashed border-slate-200 text-xs text-slate-500 leading-snug"
                                >
                                    <X class="h-3.5 w-3.5 text-rose-500 shrink-0 mt-0.5" aria-hidden="true" />
                                    <span>{{ item.label }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-else-if="subscription.paket_fitur?.length" class="pt-1">
                        <span class="text-[11px] font-semibold text-slate-500 block mb-2">Cakupan Fitur Paket</span>
                        <div class="flex flex-wrap gap-2">
                            <span
                                v-for="(fitur, idx) in subscription.paket_fitur"
                                :key="idx"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-700"
                            >
                                <Check class="h-3.5 w-3.5 text-emerald-700 shrink-0" aria-hidden="true" />
                                <span>{{ fitur }}</span>
                            </span>
                        </div>
                    </div>

                    <div
                        v-if="subscription.inherited_from_owner"
                        class="p-3 rounded-xl bg-blue-50 border border-blue-200 text-xs text-blue-900"
                    >
                        Langganan akun ini mengikuti paket aktif milik pengelola unit SPPG (<strong>{{ subscription.owner_nama }}</strong>).
                    </div>

                    <div
                        v-if="subscription.catatan_pembayaran"
                        class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-700"
                    >
                        <strong class="text-slate-900">Catatan Pembayaran:</strong> {{ subscription.catatan_pembayaran }}
                    </div>
                </CardContent>
            </Card>

            <!-- Grid Utama Profil / Keamanan -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
                <!-- Form Profil Lengkap (Non-Superadmin: full 2 kolom karena sudah punya grid internal kanan-kiri) -->
                <div v-if="!isSuperAdmin" class="lg:col-span-2">
                    <DashboardProfileTab
                        :user="user"
                        :full-name="fullName"
                        :user-initials="userInitials"
                        :domisili-full-address="domisiliFullAddress"
                        :role-label="roleLabel"
                        :submit-url="route('profile.update', undefined, false)"
                    />
                </div>

                <!-- Identitas Ringkas Khusus Superadmin (Kolom Kiri) -->
                <Card v-else className="w-full h-full bg-white border-slate-200 flex flex-col justify-between">
                    <div>
                        <CardHeader className="border-b border-slate-100 pb-4">
                            <div class="flex items-center gap-3.5">
                                <div class="h-12 w-12 rounded-full bg-gradient-to-tr from-blue-600 to-indigo-600 text-white flex items-center justify-center text-base font-extrabold shrink-0">
                                    {{ userInitials }}
                                </div>
                                <div class="min-w-0">
                                    <CardTitle className="text-base font-bold text-slate-900 truncate">
                                        {{ user.nama }}
                                    </CardTitle>
                                    <CardDescription class="text-xs mt-0.5">
                                        Superadmin Platform &bull; Identitas Akun Utama
                                    </CardDescription>
                                </div>
                            </div>
                        </CardHeader>

                        <CardContent className="p-6">
                            <form @submit.prevent="submitSuperadminProfile" class="space-y-4">
                                <div class="space-y-1.5">
                                    <Label for="superadmin_nama" :required="true">Nama Lengkap</Label>
                                    <Input
                                        id="superadmin_nama"
                                        v-model="superadminProfileForm.nama"
                                        required
                                        placeholder="Masukkan nama lengkap Superadmin"
                                        :className="superadminProfileForm.errors.nama ? 'border-destructive' : ''"
                                    />
                                    <p v-if="superadminProfileForm.errors.nama" class="text-xs text-destructive font-medium flex items-center gap-1">
                                        <AlertCircle class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                        {{ superadminProfileForm.errors.nama }}
                                    </p>
                                </div>

                                <div class="space-y-1.5">
                                    <Label for="superadmin_email" :required="true">Email Akun</Label>
                                    <Input
                                        id="superadmin_email"
                                        type="email"
                                        v-model="superadminProfileForm.email"
                                        required
                                        autocomplete="email"
                                        placeholder="nama@domain.com"
                                        :className="superadminProfileForm.errors.email ? 'border-destructive' : ''"
                                    />
                                    <p v-if="superadminProfileForm.errors.email" class="text-xs text-destructive font-medium flex items-center gap-1">
                                        <AlertCircle class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                        {{ superadminProfileForm.errors.email }}
                                    </p>
                                    <p v-else class="text-[11px] text-slate-500">
                                        Digunakan untuk login Superadmin. Pastikan alamat email baru aktif.
                                    </p>
                                </div>

                                <div v-if="isSuperAdminEmailChanged" class="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200 space-y-2">
                                    <Label for="superadmin_confirm_password" :required="true">Konfirmasi Kata Sandi Saat Ini</Label>
                                    <div class="relative">
                                        <Input
                                            id="superadmin_confirm_password"
                                            v-model="superadminProfileForm.current_password"
                                            :type="showSuperadminEmailPass ? 'text' : 'password'"
                                            autocomplete="current-password"
                                            required
                                            placeholder="Masukkan kata sandi login saat ini"
                                            :className="'pr-11 bg-white ' + (superadminProfileForm.errors.current_password ? 'border-destructive' : '')"
                                        />
                                        <button
                                            type="button"
                                            @click="showSuperadminEmailPass = !showSuperadminEmailPass"
                                            :aria-label="showSuperadminEmailPass ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                                            class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-600 hover:text-slate-900 cursor-pointer"
                                        >
                                            <EyeOff v-if="showSuperadminEmailPass" class="h-4 w-4" aria-hidden="true" />
                                            <Eye v-else class="h-4 w-4" aria-hidden="true" />
                                        </button>
                                    </div>
                                    <p v-if="superadminProfileForm.errors.current_password" class="text-xs text-destructive font-medium flex items-center gap-1">
                                        <AlertCircle class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                        {{ superadminProfileForm.errors.current_password }}
                                    </p>
                                    <p v-else class="text-[11px] text-amber-900">
                                        Diperlukan untuk mengonfirmasi penggantian email login Superadmin.
                                    </p>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs pt-1">
                                    <div class="p-3 rounded-lg bg-slate-50 border border-slate-100">
                                        <span class="text-[11px] font-medium text-slate-500 block mb-0.5">Terdaftar Pada</span>
                                        <span class="font-semibold text-slate-900">{{ formatTanggalWaktuIndo(user.created_at) }}</span>
                                    </div>
                                    <div class="p-3 rounded-lg bg-slate-50 border border-slate-100">
                                        <span class="text-[11px] font-medium text-slate-500 block mb-0.5">Terakhir Diperbarui</span>
                                        <span class="font-semibold text-slate-900">{{ formatTanggalWaktuIndo(user.updated_at || user.created_at) }}</span>
                                    </div>
                                </div>

                                <div class="pt-2">
                                    <Button
                                        type="submit"
                                        :disabled="superadminProfileForm.processing"
                                        className="min-h-[40px] px-5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold cursor-pointer"
                                    >
                                        <Loader2 v-if="superadminProfileForm.processing" class="h-3.5 w-3.5 animate-spin mr-1.5" aria-hidden="true" />
                                        <Save v-else class="h-3.5 w-3.5 mr-1.5" aria-hidden="true" />
                                        <span>Simpan Identitas Superadmin</span>
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </div>
                </Card>

                <!-- Pengaturan Kata Sandi Akun (Kanan untuk Superadmin, Kiri untuk Non-Superadmin) -->
                <Card className="w-full h-full bg-white border-slate-200 flex flex-col justify-between">
                    <div>
                        <CardHeader className="border-b border-slate-100 pb-4">
                            <div class="flex items-center gap-3">
                                <div class="h-10 w-10 rounded-xl bg-slate-100 border border-slate-200 text-slate-700 flex items-center justify-center shrink-0">
                                    <KeyRound class="h-5 w-5" aria-hidden="true" />
                                </div>
                                <div>
                                    <CardTitle className="text-base font-bold text-slate-900">
                                        Keamanan &amp; Kata Sandi
                                    </CardTitle>
                                    <CardDescription class="text-xs mt-0.5">
                                        Perbarui kata sandi akun Anda secara berkala menggunakan kombinasi yang kuat.
                                    </CardDescription>
                                </div>
                            </div>
                        </CardHeader>

                        <CardContent className="p-6">
                            <form @submit.prevent="submitPassword" class="space-y-4">
                        <div class="space-y-1.5">
                            <Label for="current_password" :required="true">Kata Sandi Saat Ini</Label>
                            <div class="relative">
                                <Input
                                    id="current_password"
                                    v-model="passwordForm.current_password"
                                    :type="showCurrentPass ? 'text' : 'password'"
                                    autocomplete="current-password"
                                    required
                                    placeholder="Masukkan kata sandi saat ini"
                                    className="pr-11"
                                />
                                <button
                                    type="button"
                                    @click="showCurrentPass = !showCurrentPass"
                                    :aria-label="showCurrentPass ? 'Sembunyikan kata sandi saat ini' : 'Tampilkan kata sandi saat ini'"
                                    class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-600 hover:text-slate-900 cursor-pointer"
                                >
                                    <EyeOff v-if="showCurrentPass" class="h-4 w-4" aria-hidden="true" />
                                    <Eye v-else class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>
                            <p v-if="passwordForm.errors.current_password" class="text-xs text-rose-700 font-medium flex items-center gap-1">
                                <AlertCircle class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                {{ passwordForm.errors.current_password }}
                            </p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="space-y-1.5">
                                <Label for="new_password" :required="true">Kata Sandi Baru</Label>
                                <div class="relative">
                                    <Input
                                        id="new_password"
                                        v-model="passwordForm.password"
                                        :type="showNewPass ? 'text' : 'password'"
                                        autocomplete="new-password"
                                        required
                                        placeholder="Minimal 8 karakter"
                                        className="pr-11"
                                    />
                                    <button
                                        type="button"
                                        @click="showNewPass = !showNewPass"
                                        :aria-label="showNewPass ? 'Sembunyikan kata sandi baru' : 'Tampilkan kata sandi baru'"
                                        class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-600 hover:text-slate-900 cursor-pointer"
                                    >
                                        <EyeOff v-if="showNewPass" class="h-4 w-4" aria-hidden="true" />
                                        <Eye v-else class="h-4 w-4" aria-hidden="true" />
                                    </button>
                                </div>
                                <p v-if="passwordForm.errors.password" class="text-xs text-rose-700 font-medium flex items-center gap-1">
                                    <AlertCircle class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                    {{ passwordForm.errors.password }}
                                </p>
                            </div>

                            <div class="space-y-1.5">
                                <Label for="confirm_password" :required="true">Konfirmasi Kata Sandi Baru</Label>
                                <div class="relative">
                                    <Input
                                        id="confirm_password"
                                        v-model="passwordForm.password_confirmation"
                                        :type="showConfirmPass ? 'text' : 'password'"
                                        autocomplete="new-password"
                                        required
                                        placeholder="Ulangi kata sandi baru"
                                        className="pr-11"
                                    />
                                    <button
                                        type="button"
                                        @click="showConfirmPass = !showConfirmPass"
                                        :aria-label="showConfirmPass ? 'Sembunyikan konfirmasi kata sandi' : 'Tampilkan konfirmasi kata sandi'"
                                        class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-600 hover:text-slate-900 cursor-pointer"
                                    >
                                        <EyeOff v-if="showConfirmPass" class="h-4 w-4" aria-hidden="true" />
                                        <Eye v-else class="h-4 w-4" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="pt-2">
                            <Button
                                type="submit"
                                :disabled="passwordForm.processing"
                                className="min-h-[40px] px-4 bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold cursor-pointer"
                            >
                                <Loader2 v-if="passwordForm.processing" class="h-3.5 w-3.5 animate-spin mr-1.5" aria-hidden="true" />
                                <Save v-else class="h-3.5 w-3.5 mr-1.5" aria-hidden="true" />
                                <span>{{ passwordForm.processing ? "Menyimpan..." : "Perbarui Kata Sandi" }}</span>
                            </Button>
                        </div>
                    </form>
                </CardContent>
                    </div>
            </Card>

            <!-- Kartu Keamanan Autentikasi Dua Faktor (2FA / TOTP) -->
            <Card :className="(isSuperAdmin ? 'lg:col-span-2 ' : '') + 'w-full h-full bg-white border-slate-200 shadow-2xs'">
                <CardHeader className="border-b border-slate-100 pb-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-start sm:items-center gap-2.5">
                            <div
                                class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0"
                                :class="is2faEnabled ? 'bg-emerald-50 border border-emerald-200 text-emerald-700' : 'bg-amber-50 border border-amber-200 text-amber-800'"
                            >
                                <ShieldCheck v-if="is2faEnabled" class="w-4 h-4" aria-hidden="true" />
                                <ShieldAlert v-else class="w-4 h-4" aria-hidden="true" />
                            </div>
                            <div>
                                <CardTitle className="text-base font-bold text-slate-900">
                                    Autentikasi Dua Faktor (2FA TOTP)
                                </CardTitle>
                                <CardDescription className="text-xs text-slate-600 mt-0.5">
                                    Tambahkan lapisan verifikasi aplikasi Authenticator (Google Authenticator / Authy / 1Password) saat login.
                                </CardDescription>
                            </div>
                        </div>

                        <span
                            class="px-2.5 py-1 rounded-full text-[11px] font-bold border"
                            :class="is2faEnabled ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-700 border-slate-200'"
                        >
                            {{ is2faEnabled ? "Aktif" : "Belum Aktif" }}
                        </span>
                    </div>
                </CardHeader>

                <CardContent className="p-6 text-xs">
                    <div :class="isSuperAdmin ? 'grid grid-cols-1 lg:grid-cols-2 gap-6 items-start' : 'space-y-4'">
                        <div class="space-y-3">
                        <div class="space-y-1.5">
                            <Label for="twofa_current_password" :required="true">Konfirmasi Kata Sandi Akun</Label>
                            <div class="relative">
                                <Input
                                    id="twofa_current_password"
                                    name="twofa_confirm_password"
                                    v-model="twoFactorPassword"
                                    :type="show2faPass ? 'text' : 'password'"
                                    autocomplete="off"
                                    @input="twoFactorError = ''"
                                    placeholder="Ketik kata sandi login Anda saat ini untuk mengelola 2FA"
                                    className="pr-11"
                                />
                                <button
                                    type="button"
                                    @click="show2faPass = !show2faPass"
                                    :aria-label="show2faPass ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                                    class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-600 hover:text-slate-900 cursor-pointer"
                                >
                                    <EyeOff v-if="show2faPass" class="h-4 w-4" aria-hidden="true" />
                                    <Eye v-else class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>
                            <p class="text-[11px] text-slate-500">
                                Isi kata sandi akun Anda saat ini untuk membuka tombol {{ is2faEnabled ? 'pengelolaan 2FA' : 'Siapkan Kunci 2FA' }}.
                            </p>
                        </div>

                        <p v-if="twoFactorError" class="text-xs text-rose-700 font-medium flex items-center gap-1">
                            <AlertCircle class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                            <span>{{ twoFactorError }}</span>
                        </p>

                        <div v-if="!is2faEnabled && !twoFactorSetup" class="pt-1">
                            <Button
                                type="button"
                                @click="prepareTwoFactor"
                                :disabled="twoFactorBusy || !twoFactorPassword"
                                className="min-h-[38px] px-4 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold cursor-pointer"
                            >
                                <Loader2 v-if="twoFactorBusy" class="w-3.5 h-3.5 animate-spin mr-1.5" aria-hidden="true" />
                                <span>Siapkan Kunci 2FA</span>
                            </Button>
                        </div>

                        <div v-if="is2faEnabled" class="flex flex-wrap items-center gap-2.5 pt-1">
                            <Button
                                type="button"
                                variant="outline"
                                @click="regenerateTwoFactorRecovery"
                                :disabled="twoFactorBusy || !twoFactorPassword"
                                className="min-h-[38px] px-3.5 text-xs font-semibold cursor-pointer"
                            >
                                <RefreshCw class="w-3.5 h-3.5 mr-1.5" aria-hidden="true" />
                                <span>Buat Ulang Kode Pemulihan</span>
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                @click="disableTwoFactor"
                                :disabled="twoFactorBusy || !twoFactorPassword"
                                className="min-h-[38px] px-3.5 text-xs font-semibold text-rose-700 border-rose-200 hover:bg-rose-50 cursor-pointer"
                            >
                                <span>Nonaktifkan 2FA</span>
                            </Button>
                        </div>
                        </div>

                        <div class="space-y-3">
                        <div v-if="!is2faEnabled && twoFactorSetup" class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
                            <div>
                                <p class="font-bold text-slate-900">1. Masukkan Secret Key ke Aplikasi Authenticator</p>
                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <code class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 font-mono text-xs font-bold text-slate-900 select-all min-w-0 break-all">
                                        {{ twoFactorSetup.secret }}
                                    </code>
                                    <button
                                        type="button"
                                        @click="copyText(twoFactorSetup.secret, 'secret')"
                                        class="h-8 px-2.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 font-semibold inline-flex items-center gap-1 shrink-0 cursor-pointer"
                                    >
                                        <Check v-if="copiedKey === 'secret'" class="w-3.5 h-3.5 text-emerald-600" />
                                        <Copy v-else class="w-3.5 h-3.5" />
                                        <span>{{ copiedKey === 'secret' ? "Disalin" : "Salin" }}</span>
                                    </button>
                                </div>
                                <p class="text-[11px] text-slate-600 mt-1.5 break-all">
                                    URI otpauth: <span class="font-mono">{{ twoFactorSetup.otpauth_uri }}</span>
                                </p>
                            </div>

                            <div class="space-y-1.5 pt-2 border-t border-slate-200">
                                <Label for="twofa_verify_code" :required="true">2. Masukkan Kode 6 Digit dari Authenticator</Label>
                                <div class="flex flex-wrap items-center gap-2">
                                    <Input
                                        id="twofa_verify_code"
                                        v-model="twoFactorCode"
                                        type="text"
                                        inputmode="numeric"
                                        maxlength="6"
                                        placeholder="123456"
                                        className="w-40 font-mono text-center tracking-widest font-bold"
                                    />
                                    <Button
                                        type="button"
                                        @click="enableTwoFactor"
                                        :disabled="twoFactorBusy || twoFactorCode.length < 6"
                                        className="min-h-[38px] px-4 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold cursor-pointer"
                                    >
                                        <span>Aktifkan 2FA</span>
                                    </Button>
                                </div>
                            </div>
                        </div>

                        <div v-if="twoFactorRecoveryCodes.length > 0" class="p-4 rounded-xl bg-amber-50 border border-amber-200 space-y-2">
                            <p class="font-bold text-amber-950">
                                Simpan Kode Pemulihan Darurat (hanya ditampilkan sekali):
                            </p>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 font-mono text-xs font-bold text-slate-900">
                                <div v-for="rc in twoFactorRecoveryCodes" :key="rc" class="px-2.5 py-1.5 rounded bg-white border border-amber-200 text-center select-all">
                                    {{ rc }}
                                </div>
                            </div>
                        </div>

                        <div v-else-if="isSuperAdmin && !twoFactorSetup" class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5 text-slate-600">
                            <p class="font-bold text-slate-900">
                                {{ is2faEnabled ? "Verifikasi Dua Langkah Aktif" : "Perlindungan Tambahan untuk Akun Superadmin" }}
                            </p>
                            <p class="leading-relaxed">
                                {{ is2faEnabled
                                    ? "Setiap proses login memerlukan kode OTP 6 digit dari aplikasi Authenticator Anda. Gunakan tombol Buat Ulang Kode Pemulihan jika membutuhkan cadangan baru."
                                    : "Disarankan mengaktifkan 2FA menggunakan aplikasi Authenticator (Google Authenticator, Authy, atau 1Password) untuk melindungi kendali penuh platform." }}
                            </p>
                        </div>
                        </div>
                    </div>
                </CardContent>
            </Card>
            </div>
        </div>
    </AppLayout>
</template>
