<script setup>
import { Head, Link, useForm } from "@inertiajs/vue3";
import { ref, onMounted, onUnmounted } from "vue";
import {
    Lock,
    Mail,
    User,
    AlertCircle,
    Eye,
    EyeOff,
    ShieldCheck,
    Check,
    X,
    FileText,
} from "lucide-vue-next";

const showPassword = ref(false);
const showPasswordConfirmation = ref(false);
const isAgreed = ref(false);
const showTermsModal = ref(false);

const form = useForm({
    nama: "",
    email: "",
    password: "",
    password_confirmation: "",
});

function handleCheckboxClick(e) {
    if (!isAgreed.value) {
        // Jika belum disetujui, buka modal syarat & ketentuan terlebih dahulu
        e.preventDefault();
        showTermsModal.value = true;
    } else {
        // Jika sudah disetujui lalu diklik kembali, batalkan centang
        isAgreed.value = false;
    }
}

function openTermsModal() {
    showTermsModal.value = true;
}

function handleAcceptTerms() {
    isAgreed.value = true;
    showTermsModal.value = false;
}

function handleRejectTerms() {
    isAgreed.value = false;
    showTermsModal.value = false;
}

const submit = () => {
    if (!isAgreed.value) {
        showTermsModal.value = true;
        return;
    }
    form.post(route("register", undefined, false), {
        onFinish: () => form.reset("password", "password_confirmation"),
    });
};

function handleEscape(e) {
    if (showTermsModal.value && e.key === "Escape") {
        e.preventDefault();
        handleRejectTerms();
    }
}

onMounted(() => document.addEventListener("keydown", handleEscape));
onUnmounted(() => document.removeEventListener("keydown", handleEscape));
</script>

<template>
    <Head title="Daftar" />

    <div
        class="min-h-screen min-h-[100dvh] w-full overflow-x-clip bg-[#f8fafc] flex flex-col justify-center items-center p-4 sm:p-6"
    >
        <div class="relative w-full max-w-[460px]">
            <div
                class="relative z-10 w-full bg-white rounded-2xl shadow-xs border border-slate-200 px-6 py-8 sm:px-9 sm:py-9"
            >
                <div class="text-center mb-6">
                    <div class="inline-flex items-center justify-center mb-3">
                        <img
                            src="/images/logo/BGN_LOGO_MAIN.png"
                            alt="Logo BGN"
                            width="56"
                            height="56"
                            class="h-14 w-14 object-contain"
                        />
                    </div>
                    <h1 class="text-lg sm:text-xl font-bold text-slate-900 tracking-tight">
                        SIPEGE
                    </h1>
                    <p class="text-xs text-slate-600 font-normal mt-1">
                        Silakan daftar untuk membuat akun baru.
                    </p>
                </div>

                <form @submit.prevent="submit" class="space-y-4">
                    <div>
                        <label
                            for="nama"
                            class="block text-xs font-bold text-slate-700 mb-1.5"
                        >
                            Nama Lengkap <span class="text-rose-600">*</span>
                        </label>
                        <div class="relative">
                            <div
                                class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-600"
                            >
                                <User class="h-4 w-4" aria-hidden="true" />
                            </div>
                            <input
                                id="nama"
                                v-model="form.nama"
                                type="text"
                                required
                                autocomplete="name"
                                placeholder="Nama lengkap sesuai KTP"
                                class="w-full h-11 pl-10 pr-4 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-900 placeholder-slate-600 focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600 focus:bg-white transition-colors"
                                :class="{
                                    'border-rose-500 bg-rose-50/20 focus:ring-rose-500/20 focus:border-rose-500':
                                        form.errors.nama,
                                }"
                            />
                        </div>
                        <p
                            v-if="form.errors.nama"
                            class="text-rose-700 text-xs mt-1.5 flex items-center gap-1 font-medium"
                        >
                            <AlertCircle class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                            {{ form.errors.nama }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="email"
                            class="block text-xs font-bold text-slate-700 mb-1.5"
                        >
                            Email <span class="text-rose-600">*</span>
                        </label>
                        <div class="relative">
                            <div
                                class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-600"
                            >
                                <Mail class="h-4 w-4" aria-hidden="true" />
                            </div>
                            <input
                                id="email"
                                v-model="form.email"
                                type="email"
                                required
                                autocomplete="email"
                                placeholder="nama@instansi.go.id"
                                class="w-full h-11 pl-10 pr-4 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-900 placeholder-slate-600 focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600 focus:bg-white transition-colors"
                                :class="{
                                    'border-rose-500 bg-rose-50/20 focus:ring-rose-500/20 focus:border-rose-500':
                                        form.errors.email,
                                }"
                            />
                        </div>
                        <p
                            v-if="form.errors.email"
                            class="text-rose-700 text-xs mt-1.5 flex items-center gap-1 font-medium"
                        >
                            <AlertCircle class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="password"
                            class="block text-xs font-bold text-slate-700 mb-1.5"
                        >
                            Kata Sandi <span class="text-rose-600">*</span>
                        </label>
                        <div class="relative">
                            <div
                                class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-600"
                            >
                                <Lock class="h-4 w-4" aria-hidden="true" />
                            </div>
                            <input
                                id="password"
                                v-model="form.password"
                                :type="showPassword ? 'text' : 'password'"
                                required
                                autocomplete="new-password"
                                placeholder="Minimal 8 karakter"
                                class="w-full h-11 pl-10 pr-11 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-900 placeholder-slate-600 focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600 focus:bg-white transition-colors"
                                :class="{
                                    'border-rose-500 bg-rose-50/20 focus:ring-rose-500/20 focus:border-rose-500':
                                        form.errors.password,
                                }"
                            />
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                                :aria-pressed="showPassword"
                                class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-600 hover:text-slate-900 transition-colors cursor-pointer"
                            >
                                <EyeOff v-if="showPassword" class="h-4 w-4" aria-hidden="true" />
                                <Eye v-else class="h-4 w-4" aria-hidden="true" />
                            </button>
                        </div>
                        <p
                            v-if="form.errors.password"
                            class="text-rose-700 text-xs mt-1.5 flex items-center gap-1 font-medium"
                        >
                            <AlertCircle class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="password_confirmation"
                            class="block text-xs font-bold text-slate-700 mb-1.5"
                        >
                            Konfirmasi Kata Sandi <span class="text-rose-600">*</span>
                        </label>
                        <div class="relative">
                            <div
                                class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-600"
                            >
                                <Lock class="h-4 w-4" aria-hidden="true" />
                            </div>
                            <input
                                id="password_confirmation"
                                v-model="form.password_confirmation"
                                :type="showPasswordConfirmation ? 'text' : 'password'"
                                required
                                autocomplete="new-password"
                                placeholder="Ulangi kata sandi"
                                class="w-full h-11 pl-10 pr-11 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-900 placeholder-slate-600 focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600 focus:bg-white transition-colors"
                                :class="{
                                    'border-rose-500 bg-rose-50/20 focus:ring-rose-500/20 focus:border-rose-500':
                                        form.errors.password_confirmation,
                                }"
                            />
                            <button
                                type="button"
                                @click="showPasswordConfirmation = !showPasswordConfirmation"
                                :aria-label="showPasswordConfirmation ? 'Sembunyikan konfirmasi kata sandi' : 'Tampilkan konfirmasi kata sandi'"
                                :aria-pressed="showPasswordConfirmation"
                                class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-600 hover:text-slate-900 transition-colors cursor-pointer"
                            >
                                <EyeOff v-if="showPasswordConfirmation" class="h-4 w-4" aria-hidden="true" />
                                <Eye v-else class="h-4 w-4" aria-hidden="true" />
                            </button>
                        </div>
                        <p
                            v-if="form.errors.password_confirmation"
                            class="text-rose-700 text-xs mt-1.5 flex items-center gap-1 font-medium"
                        >
                            <AlertCircle class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                            {{ form.errors.password_confirmation }}
                        </p>
                    </div>

                    <div class="pt-1">
                        <div class="flex items-start gap-2.5 text-xs text-slate-700">
                            <input
                                id="terms-checkbox"
                                type="checkbox"
                                :checked="isAgreed"
                                @click="handleCheckboxClick"
                                class="rounded border-slate-300 text-primary focus:ring-primary h-4 w-4 mt-0.5 cursor-pointer"
                            />
                            <label
                                for="terms-checkbox"
                                class="text-xs leading-relaxed cursor-pointer"
                            >
                                Saya menyetujui
                                <button
                                    type="button"
                                    @click.prevent="openTermsModal"
                                    class="font-semibold text-blue-700 underline hover:text-blue-800 inline cursor-pointer"
                                >
                                    Ketentuan Layanan &amp; Kebijakan Privasi
                                </button>
                                Sistem Pengelolaan SPPG (SIPEGE).
                            </label>
                        </div>
                    </div>

                    <div class="pt-2">
                        <button
                            type="submit"
                            :disabled="form.processing || !isAgreed"
                            :class="[
                                'w-full h-11 px-4 rounded-xl font-bold text-xs sm:text-sm transition-colors flex items-center justify-center gap-2',
                                isAgreed && !form.processing
                                    ? 'bg-blue-600 hover:bg-blue-700 text-white cursor-pointer'
                                    : 'bg-slate-200 text-slate-600 cursor-not-allowed'
                            ]"
                        >
                            <span v-if="form.processing">Mendaftarkan...</span>
                            <span v-else>Daftar Akun</span>
                        </button>
                        <p v-if="!isAgreed" class="text-xs text-slate-600 text-center mt-1.5">
                            Centang persetujuan di atas untuk melanjutkan pendaftaran.
                        </p>
                    </div>
                </form>

                <div class="mt-6 pt-5 border-t border-slate-100 text-center">
                    <p class="text-xs text-slate-600">
                        Sudah memiliki akun?
                        <Link
                            :href="route('login', undefined, false)"
                            class="font-bold text-blue-700 hover:underline ml-1"
                        >
                            Masuk
                        </Link>
                    </p>
                </div>
            </div>
        </div>

        <!-- Modal Syarat, Ketentuan & Kebijakan Privasi Pengguna -->
        <Teleport to="body">
            <div
                v-if="showTermsModal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="register-terms-title"
                class="fixed inset-0 z-[99999] flex items-center justify-center p-4 overflow-y-auto"
            >
                <div
                    class="fixed inset-0 bg-slate-950/60 transition-opacity cursor-pointer"
                    @click="handleRejectTerms"
                ></div>

                <div
                    class="relative z-10 w-full max-w-lg bg-white rounded-2xl shadow-lg border border-slate-200 flex flex-col max-h-[85vh] overflow-hidden"
                >
                    <div class="p-5 pb-4 border-b border-slate-200 flex items-center justify-between bg-slate-50">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-lg bg-blue-100 text-blue-800 flex items-center justify-center shrink-0">
                                <ShieldCheck class="w-5 h-5" aria-hidden="true" />
                            </div>
                            <div>
                                <h3 id="register-terms-title" class="text-sm sm:text-base font-extrabold text-slate-900 tracking-tight">
                                    Ketentuan Layanan &amp; Privasi
                                </h3>
                                <p class="text-xs text-slate-600">
                                    Sistem Pengelolaan SPPG (SIPEGE)
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="handleRejectTerms"
                            aria-label="Tutup dialog ketentuan layanan"
                            class="h-9 w-9 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-200/60 flex items-center justify-center transition-colors cursor-pointer"
                        >
                            <X class="w-4 h-4" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="p-5 overflow-y-auto space-y-4 text-xs text-slate-700 leading-relaxed">
                        <div class="p-3 rounded-xl bg-blue-50 border border-blue-200 text-blue-900 text-xs">
                            <p class="font-bold flex items-center gap-1.5 mb-1 text-blue-950">
                                <FileText class="w-3.5 h-3.5" aria-hidden="true" />
                                <span>Pemberitahuan Persetujuan Pengguna</span>
                            </p>
                            <span>
                                Harap baca dan pahami seluruh ketentuan di bawah ini. Dengan menyetujui, Anda menyatakan tunduk dan sepakat pada seluruh pedoman operasional sistem SIPEGE.
                            </span>
                        </div>

                        <div class="space-y-1">
                            <h4 class="font-bold text-slate-900 text-xs flex items-center gap-1.5">
                                <span class="w-5 h-5 rounded-md bg-slate-200 text-slate-800 font-bold text-[11px] flex items-center justify-center">1</span>
                                <span>Ketentuan Akun &amp; Peran Pengguna (Role)</span>
                            </h4>
                            <p class="pl-6.5 text-xs text-slate-700">
                                Pendaftaran awal memberikan hak akses berstatus <strong>Guest</strong>. Untuk dapat mengoperasikan sistem SPPG secara penuh, akun wajib ditingkatkan statusnya menjadi <strong>Member</strong> setelah pembayaran paket langganan diverifikasi valid. Pengguna wajib mendaftarkan identitas yang benar, sah, dan dapat dipertanggungjawabkan.
                            </p>
                        </div>

                        <div class="space-y-1">
                            <h4 class="font-bold text-slate-900 text-xs flex items-center gap-1.5">
                                <span class="w-5 h-5 rounded-md bg-slate-200 text-slate-800 font-bold text-[11px] flex items-center justify-center">2</span>
                                <span>Paket Langganan &amp; Masa Operasional Lisensi</span>
                            </h4>
                            <p class="pl-6.5 text-xs text-slate-700">
                                Layanan sistem SIPEGE disediakan berdasarkan skema paket langganan (Basic, Standar, atau Pro) dengan durasi operasional bulanan (30 hari). Layanan dapat diperpanjang secara berkala untuk menjamin kesinambungan pengelolaan SPPG.
                            </p>
                        </div>

                        <div class="space-y-1">
                            <h4 class="font-bold text-slate-900 text-xs flex items-center gap-1.5">
                                <span class="w-5 h-5 rounded-md bg-slate-200 text-slate-800 font-bold text-[11px] flex items-center justify-center">3</span>
                                <span>Integritas &amp; Akurasi Data Operasional SPPG</span>
                            </h4>
                            <p class="pl-6.5 text-xs text-slate-700">
                                Pengguna bertanggung jawab penuh atas keabsahan seluruh data yang dimasukkan ke dalam sistem, meliputi perencanaan Work Order (WO), perhitungan formula porsi gizi makanan, data kelompok penerima manfaat (KPM), serta penjadwalan dan absensi personil petugas.
                            </p>
                        </div>

                        <div class="space-y-1">
                            <h4 class="font-bold text-slate-900 text-xs flex items-center gap-1.5">
                                <span class="w-5 h-5 rounded-md bg-slate-200 text-slate-800 font-bold text-[11px] flex items-center justify-center">4</span>
                                <span>Kerahasiaan Akun &amp; Keamanan Data (Privasi)</span>
                            </h4>
                            <p class="pl-6.5 text-xs text-slate-700">
                                Pengguna wajib menjaga kerahasiaan nama pengguna dan kata sandi masing-masing. SIPEGE menjamin perlindungan privasi data pribadi dan operasional, serta tidak akan memindahtangankan data kepada pihak yang tidak berkepentingan di luar kepatuhan hukum dan regulasi.
                            </p>
                        </div>

                        <div class="space-y-1">
                            <h4 class="font-bold text-slate-900 text-xs flex items-center gap-1.5">
                                <span class="w-5 h-5 rounded-md bg-slate-200 text-slate-800 font-bold text-[11px] flex items-center justify-center">5</span>
                                <span>Kepatuhan Regulasi Program Gizi Nasional</span>
                            </h4>
                            <p class="pl-6.5 text-xs text-slate-700">
                                Seluruh modul dan fungsionalitas sistem didesain untuk mendukung tata kelola Satuan Pelayanan Pemenuhan Gizi (SPPG) agar selaras dengan standar dan petunjuk teknis Badan Gizi Nasional.
                            </p>
                        </div>
                    </div>

                    <div class="p-4 border-t border-slate-200 bg-slate-50 flex flex-col-reverse sm:flex-row items-center justify-end gap-2.5">
                        <button
                            type="button"
                            @click="handleRejectTerms"
                            class="w-full sm:w-auto px-4 py-2.5 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                        >
                            Batal / Tidak Setuju
                        </button>
                        <button
                            type="button"
                            @click="handleAcceptTerms"
                            class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold transition-colors flex items-center justify-center gap-1.5 cursor-pointer"
                        >
                            <Check class="w-4 h-4 stroke-[3]" aria-hidden="true" />
                            <span>Saya Telah Membaca &amp; Menyetujui</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
