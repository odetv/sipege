<script setup>
import { Head, Link, useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import { Lock, Mail, Eye, EyeOff, ArrowLeft, KeyRound, AlertCircle, CheckCircle2 } from "lucide-vue-next";

const props = defineProps({
    email: {
        type: String,
        default: "",
    },
    token: {
        type: String,
        default: "",
    },
    isValid: {
        type: Boolean,
        default: true,
    },
    invalidMessage: {
        type: String,
        default: null,
    },
});

const showPassword = ref(false);
const showPasswordConfirmation = ref(false);

const form = useForm({
    token: props.token,
    email: props.email,
    password: "",
    password_confirmation: "",
});

const submit = () => {
    form.post(route("password.store", undefined, false), {
        onFinish: () => form.reset("password", "password_confirmation"),
    });
};
</script>

<template>
    <Head title="Atur Ulang Kata Sandi - SIPEGE" />

    <div
        class="min-h-screen min-h-[100dvh] w-full overflow-x-clip bg-[#f8fafc] flex flex-col justify-center items-center p-4 sm:p-6"
    >
        <div class="relative w-full max-w-[440px]">
            <div
                class="relative z-10 w-full bg-white rounded-2xl shadow-xs border border-slate-200 px-7 py-8 sm:px-9 sm:py-9"
            >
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
                        Atur Ulang Kata Sandi
                    </h1>
                    <p class="text-xs text-slate-600 font-normal mt-1.5">
                        Buat kata sandi baru yang kuat untuk akun SIPEGE Anda.
                    </p>
                </div>

                <div v-if="!isValid" class="space-y-4">
                    <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-start gap-2.5">
                        <AlertCircle class="h-4 w-4 shrink-0 mt-0.5 text-rose-600" aria-hidden="true" />
                        <div class="space-y-1">
                            <p class="font-bold">Tautan Tidak Berlaku</p>
                            <p class="leading-relaxed">
                                {{ invalidMessage || 'Tautan atur ulang kata sandi tidak valid, sudah kedaluwarsa, atau sudah pernah digunakan.' }}
                            </p>
                        </div>
                    </div>

                    <Link
                        :href="route('password.request', undefined, false)"
                        class="w-full h-11 px-4 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl transition-colors flex items-center justify-center gap-2 cursor-pointer"
                    >
                        <KeyRound class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Minta Tautan Reset Baru</span>
                    </Link>
                </div>

                <template v-else>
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
                            for="email"
                            class="block text-xs font-bold text-slate-700 mb-1.5"
                        >
                            Alamat Email
                        </label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-600">
                                <Mail class="h-4 w-4" aria-hidden="true" />
                            </div>
                            <input
                                id="email"
                                type="email"
                                v-model="form.email"
                                required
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
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-600">
                                <Lock class="h-4 w-4" aria-hidden="true" />
                            </div>
                            <input
                                id="password"
                                :type="showPassword ? 'text' : 'password'"
                                v-model="form.password"
                                required
                                autocomplete="new-password"
                                placeholder="Minimal 8 karakter"
                                class="w-full h-11 pl-10 pr-11 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-900 placeholder-slate-600 focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600 focus:bg-white transition-colors font-medium"
                                :class="{ 'border-rose-500 bg-rose-50/30': form.errors.password }"
                            />
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                :aria-label="showPassword ? 'Sembunyikan kata sandi baru' : 'Tampilkan kata sandi baru'"
                                :aria-pressed="showPassword"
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
                            Ulangi Kata Sandi Baru <span class="text-rose-600">*</span>
                        </label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-600">
                                <Lock class="h-4 w-4" aria-hidden="true" />
                            </div>
                            <input
                                id="password_confirmation"
                                :type="showPasswordConfirmation ? 'text' : 'password'"
                                v-model="form.password_confirmation"
                                required
                                autocomplete="new-password"
                                placeholder="Ulangi kata sandi baru"
                                class="w-full h-11 pl-10 pr-11 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-900 placeholder-slate-600 focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600 focus:bg-white transition-colors font-medium"
                                :class="{ 'border-rose-500 bg-rose-50/30': form.errors.password_confirmation }"
                            />
                            <button
                                type="button"
                                @click="showPasswordConfirmation = !showPasswordConfirmation"
                                :aria-label="showPasswordConfirmation ? 'Sembunyikan konfirmasi kata sandi' : 'Tampilkan konfirmasi kata sandi'"
                                :aria-pressed="showPasswordConfirmation"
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
                        class="w-full h-11 px-4 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl transition-colors flex items-center justify-center gap-2 cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                    >
                        <span v-if="form.processing" class="h-3.5 w-3.5 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
                        <KeyRound v-else class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>{{ form.processing ? 'Menyimpan Sandi...' : 'Simpan Kata Sandi Baru' }}</span>
                    </button>
                </form>
                </template>

                <div class="mt-6 pt-5 border-t border-slate-100 text-center">
                    <Link
                        :href="route('login', undefined, false)"
                        class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700 hover:text-blue-700 transition-colors"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Kembali ke Halaman Masuk</span>
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>
