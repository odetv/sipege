<script setup>
import { Head, Link, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import {
    Lock,
    Mail,
    Eye,
    EyeOff,
    ArrowLeft,
    KeyRound,
    AlertCircle,
    AlertTriangle,
    UserCheck,
    Building2,
} from "lucide-vue-next";

const props = defineProps({
    isValid: {
        type: Boolean,
        default: false,
    },
    invalidMessage: {
        type: String,
        default: null,
    },
    userId: {
        type: Number,
        required: true,
    },
    token: {
        type: String,
        default: "",
    },
    account: {
        type: Object,
        default: () => ({}),
    },
    differentActiveSessionEmail: {
        type: String,
        default: null,
    },
});

const showPassword = ref(false);
const showPasswordConfirmation = ref(false);

const form = useForm({
    token: props.token,
    password: "",
    password_confirmation: "",
});

const submit = () => {
    form.post(route("staff.password.store", props.userId, false), {
        onFinish: () => form.reset("password", "password_confirmation"),
    });
};
</script>

<template>
    <Head title="Buat Kata Sandi Akun - SIPEGE" />

    <div class="min-h-screen min-h-[100dvh] w-full overflow-x-clip bg-[#f8fafc] flex flex-col justify-center items-center p-4 sm:p-6">
        <div class="relative w-full max-w-[460px]">
            <div class="w-full bg-white rounded-2xl shadow-xs border border-slate-200 px-6 py-7 sm:px-9 sm:py-9">
                <div class="text-center mb-6">
                    <div class="flex justify-center mb-3.5">
                        <img
                            src="/images/logo/BGN_LOGO_MAIN.png"
                            alt="Logo BGN"
                            width="64"
                            height="64"
                            class="h-16 w-16 object-contain"
                        />
                    </div>
                    <h1 class="text-lg sm:text-xl font-bold text-slate-900 tracking-tight">
                        Buat Kata Sandi Akun SIPEGE
                    </h1>
                    <p class="text-xs text-slate-600 mt-1.5">
                        Aktifkan akun staf Anda dan langsung masuk ke ruang kerja Unit SPPG.
                    </p>
                </div>

                <!-- Kondisi tautan sudah dipakai atau kedaluwarsa -->
                <div v-if="!isValid" class="space-y-4">
                    <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-start gap-2.5">
                        <AlertTriangle class="h-4 w-4 shrink-0 mt-0.5 text-amber-600" aria-hidden="true" />
                        <p class="leading-relaxed">
                            {{ invalidMessage || "Tautan pembuatan kata sandi tidak valid atau sudah kedaluwarsa." }}
                        </p>
                    </div>

                    <Link
                        :href="route('login', undefined, false)"
                        class="w-full h-11 px-4 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl transition-colors flex items-center justify-center gap-2"
                    >
                        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                        <span>Masuk ke Halaman Login</span>
                    </Link>
                </div>

                <!-- Form Buat Kata Sandi -->
                <template v-else>
                    <!-- Info Akun & Unit -->
                    <div class="mb-4 rounded-xl border border-slate-200 bg-slate-50/80 p-3.5 space-y-2 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 flex items-center gap-1.5">
                                <Building2 class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                <span>Unit SPPG</span>
                            </span>
                            <span class="font-bold text-slate-900 text-right truncate max-w-[230px]">
                                {{ account.unit_nama }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500">Nama Lengkap</span>
                            <span class="font-semibold text-slate-900 text-right">{{ account.nama }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500">Jabatan & Role</span>
                            <div class="flex items-center gap-1.5 flex-wrap justify-end">
                                <span class="px-2 py-0.5 rounded-md text-[10.5px] font-semibold bg-sky-50 text-sky-800 border border-sky-200">
                                    {{ account.jabatan }}
                                </span>
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    <UserCheck class="w-3 h-3" />
                                    {{ account.role }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="differentActiveSessionEmail"
                        class="mb-4 p-3 rounded-xl bg-blue-50 border border-blue-200 text-blue-900 text-[11px] leading-relaxed"
                    >
                        Peramban saat ini sedang masuk sebagai <span class="font-mono font-bold">{{ differentActiveSessionEmail }}</span>. Menyimpan kata sandi akan otomatis beralih masuk ke akun Anda (<span class="font-mono font-bold">{{ account.email }}</span>).
                    </div>

                    <div
                        v-if="Object.keys(form.errors).length > 0"
                        class="mb-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-start gap-2"
                    >
                        <AlertCircle class="h-4 w-4 shrink-0 mt-0.5 text-rose-600" aria-hidden="true" />
                        <div>
                            <p class="font-bold mb-0.5">Terjadi kesalahan:</p>
                            <ul class="list-disc pl-4 space-y-0.5">
                                <li v-for="(err, field) in form.errors" :key="field">
                                    {{ err }}
                                </li>
                            </ul>
                        </div>
                    </div>

                    <form @submit.prevent="submit" class="space-y-4">
                        <div>
                            <label
                                for="staff-email"
                                class="block text-xs font-bold text-slate-700 mb-1.5"
                            >
                                Email Akun
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500">
                                    <Mail class="h-4 w-4" aria-hidden="true" />
                                </div>
                                <input
                                    id="staff-email"
                                    type="email"
                                    :value="account.email"
                                    readonly
                                    class="w-full h-11 pl-10 pr-4 bg-slate-100 border border-slate-300 rounded-xl text-xs text-slate-700 font-mono cursor-not-allowed"
                                />
                            </div>
                        </div>

                        <div>
                            <label
                                for="password"
                                class="block text-xs font-bold text-slate-700 mb-1.5"
                            >
                                Kata Sandi Baru <span class="text-rose-600">*</span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500">
                                    <Lock class="h-4 w-4" aria-hidden="true" />
                                </div>
                                <input
                                    id="password"
                                    :type="showPassword ? 'text' : 'password'"
                                    v-model="form.password"
                                    required
                                    minlength="8"
                                    autocomplete="new-password"
                                    placeholder="Minimal 8 karakter"
                                    class="w-full h-11 pl-10 pr-11 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-900 placeholder-slate-500 focus:ring-2 focus:ring-emerald-600/20 focus:border-emerald-600 focus:bg-white transition-colors font-medium"
                                    :class="{ 'border-rose-500 bg-rose-50/30': form.errors.password }"
                                />
                                <button
                                    type="button"
                                    @click="showPassword = !showPassword"
                                    :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                                    class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-600 hover:text-slate-900 cursor-pointer"
                                >
                                    <EyeOff v-if="showPassword" class="h-4 w-4" aria-hidden="true" />
                                    <Eye v-else class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>
                        </div>

                        <div>
                            <label
                                for="password_confirmation"
                                class="block text-xs font-bold text-slate-700 mb-1.5"
                            >
                                Konfirmasi Kata Sandi <span class="text-rose-600">*</span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500">
                                    <Lock class="h-4 w-4" aria-hidden="true" />
                                </div>
                                <input
                                    id="password_confirmation"
                                    :type="showPasswordConfirmation ? 'text' : 'password'"
                                    v-model="form.password_confirmation"
                                    required
                                    minlength="8"
                                    autocomplete="new-password"
                                    placeholder="Ulangi kata sandi yang sama"
                                    class="w-full h-11 pl-10 pr-11 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-900 placeholder-slate-500 focus:ring-2 focus:ring-emerald-600/20 focus:border-emerald-600 focus:bg-white transition-colors font-medium"
                                    :class="{ 'border-rose-500 bg-rose-50/30': form.errors.password_confirmation }"
                                />
                                <button
                                    type="button"
                                    @click="showPasswordConfirmation = !showPasswordConfirmation"
                                    :aria-label="showPasswordConfirmation ? 'Sembunyikan konfirmasi kata sandi' : 'Tampilkan konfirmasi kata sandi'"
                                    class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-600 hover:text-slate-900 cursor-pointer"
                                >
                                    <EyeOff v-if="showPasswordConfirmation" class="h-4 w-4" aria-hidden="true" />
                                    <Eye v-else class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>
                        </div>

                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="w-full h-11 px-4 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl transition-colors flex items-center justify-center gap-2 cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed shadow-xs"
                        >
                            <span v-if="form.processing" class="h-3.5 w-3.5 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
                            <KeyRound v-else class="h-3.5 w-3.5" aria-hidden="true" />
                            <span>{{ form.processing ? "Menyimpan & Masuk..." : "Simpan Kata Sandi & Masuk ke SIPEGE" }}</span>
                        </button>
                    </form>
                </template>
            </div>
        </div>
    </div>
</template>
