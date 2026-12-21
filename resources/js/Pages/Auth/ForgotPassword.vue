<script setup>
import { Head, Link, useForm } from "@inertiajs/vue3";
import { Mail, ArrowLeft, Send, CheckCircle2, AlertCircle } from "lucide-vue-next";

defineProps({
    status: {
        type: String,
        default: null,
    },
});

const form = useForm({
    email: "",
});

const submit = () => {
    form.post(route("password.email"));
};
</script>

<template>
    <Head title="Lupa Kata Sandi - SIPEGE" />

    <div
        class="min-h-screen bg-[#f8fafc] flex flex-col justify-center items-center p-4 sm:p-6"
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
                        Lupa Kata Sandi?
                    </h1>
                    <p class="text-xs text-slate-600 font-normal mt-1.5 leading-relaxed">
                        Masukkan alamat email terdaftar akun Anda. Sistem akan mengirimkan tautan untuk mengatur ulang kata sandi.
                    </p>
                </div>

                <div
                    v-if="status"
                    class="mb-5 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs flex items-start gap-2.5"
                >
                    <CheckCircle2 class="h-4 w-4 shrink-0 text-emerald-700 mt-0.5" aria-hidden="true" />
                    <div>
                        <p class="font-bold mb-0.5">Tautan Berhasil Dikirim</p>
                        <p class="text-emerald-800 leading-relaxed">{{ status }}</p>
                    </div>
                </div>

                <div
                    v-if="form.errors.email"
                    class="mb-5 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-center gap-2"
                >
                    <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" aria-hidden="true" />
                    <span>{{ form.errors.email }}</span>
                </div>

                <form @submit.prevent="submit" class="space-y-4">
                    <div>
                        <label
                            for="email"
                            class="block text-xs font-bold text-slate-700 mb-1.5"
                        >
                            Alamat Email Terdaftar <span class="text-rose-600">*</span>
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
                                autofocus
                                autocomplete="email"
                                placeholder="nama@instansi.go.id"
                                class="w-full h-11 pl-10 pr-4 bg-slate-50 border border-slate-300 rounded-xl text-xs text-slate-900 placeholder-slate-600 focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600 focus:bg-white transition-colors font-medium"
                                :class="{ 'border-rose-500 bg-rose-50/30': form.errors.email }"
                            />
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full h-11 px-4 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl transition-colors flex items-center justify-center gap-2 cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                    >
                        <span v-if="form.processing" class="h-3.5 w-3.5 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
                        <Send v-else class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>{{ form.processing ? 'Mengirim Tautan...' : 'Kirim Tautan Atur Ulang Sandi' }}</span>
                    </button>
                </form>

                <div class="mt-6 pt-5 border-t border-slate-100 text-center">
                    <Link
                        :href="route('login')"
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
