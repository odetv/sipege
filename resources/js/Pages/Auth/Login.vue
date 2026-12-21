<script setup>
import { Head, Link, useForm } from "@inertiajs/vue3";
import { ref, onMounted, onUnmounted } from "vue";
import { Lock, Mail, AlertCircle, Eye, EyeOff, Info, X } from "lucide-vue-next";

defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const showPassword = ref(false);
const showDemoInfo = ref(false);

const form = useForm({
    email: "",
    password: "",
    remember: false,
});

const fillDemoAccount = () => {
    form.email = "admin@sipege.com";
    form.password = "Password@123";
    showDemoInfo.value = false;
};

function handleEscape(e) {
    if (showDemoInfo.value && e.key === "Escape") {
        e.preventDefault();
        showDemoInfo.value = false;
    }
}

onMounted(() => document.addEventListener("keydown", handleEscape));
onUnmounted(() => document.removeEventListener("keydown", handleEscape));

const submit = () => {
    form.post(route("login"), {
        onFinish: () => form.reset("password"),
    });
};
</script>

<template>
    <Head title="Masuk" />

    <div
        class="min-h-screen bg-[#f8fafc] flex flex-col justify-center items-center p-4 sm:p-6"
    >
        <div class="relative w-full max-w-[420px]">
            <!-- Main White Card -->
            <div
                class="relative z-10 w-full bg-white rounded-2xl shadow-xs border border-slate-200 px-7 py-8 sm:px-9 sm:py-9"
            >
                <!-- Tombol Info Akun Demo -->
                <div class="absolute top-4 right-4 sm:top-5 sm:right-5 z-20">
                    <button
                        type="button"
                        @click.stop="showDemoInfo = !showDemoInfo"
                        aria-label="Tampilkan informasi akun demo"
                        :aria-expanded="showDemoInfo"
                        class="h-10 w-10 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-600 hover:text-blue-700 border border-slate-200 flex items-center justify-center transition-colors cursor-pointer"
                        :class="{ 'text-blue-700 ring-2 ring-blue-600/20 bg-blue-50 border-blue-300': showDemoInfo }"
                        title="Info Akun Demo"
                    >
                        <Info class="h-4 w-4" aria-hidden="true" />
                    </button>

                    <transition
                        enter-active-class="transition duration-150 ease-out"
                        enter-from-class="opacity-0 translate-y-1 scale-95"
                        enter-to-class="opacity-100 translate-y-0 scale-100"
                        leave-active-class="transition duration-100 ease-in"
                        leave-from-class="opacity-100 translate-y-0 scale-100"
                        leave-to-class="opacity-0 translate-y-1 scale-95"
                    >
                        <div
                            v-if="showDemoInfo"
                            role="dialog"
                            aria-label="Informasi Akun Demo"
                            class="absolute top-full right-0 mt-2 w-64 p-3 bg-white border border-slate-200 rounded-xl shadow-lg text-left z-50"
                        >
                            <div class="flex items-center justify-between pb-1.5 border-b border-slate-100 mb-2">
                                <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                                    <Info class="h-3.5 w-3.5 text-blue-600" aria-hidden="true" />
                                    Akun Demo
                                </span>
                                <button
                                    type="button"
                                    @click="showDemoInfo = false"
                                    aria-label="Tutup informasi akun demo"
                                    class="h-8 w-8 rounded-md text-slate-600 hover:text-slate-900 hover:bg-slate-100 flex items-center justify-center cursor-pointer"
                                >
                                    <X class="h-3.5 w-3.5" aria-hidden="true" />
                                </button>
                            </div>

                            <div class="space-y-1 text-xs">
                                <div class="flex items-center justify-between bg-slate-50 px-2 py-1.5 rounded-lg border border-slate-200">
                                    <span class="text-slate-600 text-[11px]">Email:</span>
                                    <span class="font-mono font-semibold text-slate-800 text-[11px]">admin@sipege.com</span>
                                </div>
                                <div class="flex items-center justify-between bg-slate-50 px-2 py-1.5 rounded-lg border border-slate-200">
                                    <span class="text-slate-600 text-[11px]">Password:</span>
                                    <span class="font-mono font-semibold text-slate-800 text-[11px]">Password@123</span>
                                </div>
                            </div>

                            <button
                                type="button"
                                @click="fillDemoAccount"
                                class="w-full mt-2.5 py-2 text-xs font-semibold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded-lg transition-colors cursor-pointer flex items-center justify-center"
                            >
                                <span>Isi Kolom Login dengan Akun Demo</span>
                            </button>
                        </div>
                    </transition>

                    <button
                        v-if="showDemoInfo"
                        type="button"
                        aria-label="Tutup info akun demo"
                        tabindex="-1"
                        class="fixed inset-0 z-40 cursor-default"
                        @click="showDemoInfo = false"
                    ></button>
                </div>

                <!-- Card Header -->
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
                    <h1
                        class="text-lg sm:text-xl font-bold text-slate-900 tracking-tight"
                    >
                        SIPEGE
                    </h1>
                    <p class="text-xs text-slate-600 font-normal mt-1">
                        Silakan masuk untuk mengelola unit SPPG Anda.
                    </p>
                </div>

                <!-- Status Message -->
                <div
                    v-if="status"
                    class="mb-4 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-medium"
                >
                    {{ status }}
                </div>

                <!-- General Errors -->
                <div
                    v-if="Object.keys(form.errors).length > 0"
                    class="mb-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-start gap-2"
                >
                    <AlertCircle class="h-4 w-4 shrink-0 mt-0.5 text-rose-600" aria-hidden="true" />
                    <div>
                        <p class="font-semibold mb-0.5">
                            Terjadi kesalahan login:
                        </p>
                        <ul class="list-disc pl-4 space-y-0.5">
                            <li
                                v-for="(err, field) in form.errors"
                                :key="field"
                            >
                                {{ err }}
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- Form -->
                <form @submit.prevent="submit" class="space-y-4">
                    <!-- Email Input -->
                    <div class="space-y-1.5">
                        <label
                            for="email"
                            class="block text-xs font-bold text-slate-700"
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
                                type="email"
                                v-model="form.email"
                                placeholder="nama@instansi.go.id"
                                required
                                autofocus
                                autocomplete="username"
                                class="w-full h-11 pl-10 pr-3.5 rounded-xl border border-slate-300 bg-[#f8fafc] hover:bg-slate-100/70 focus:bg-white text-sm text-slate-900 placeholder:text-slate-600 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 transition-colors"
                            />
                        </div>
                        <p
                            v-if="form.errors.email"
                            class="text-xs text-rose-700 font-medium mt-1"
                        >
                            {{ form.errors.email }}
                        </p>
                    </div>

                    <!-- Password Input -->
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <label
                                for="password"
                                class="block text-xs font-bold text-slate-700"
                            >
                                Kata Sandi <span class="text-rose-600">*</span>
                            </label>
                            <Link
                                v-if="canResetPassword"
                                :href="route('password.request')"
                                class="text-xs text-blue-700 hover:text-blue-800 font-semibold hover:underline"
                            >
                                Lupa Kata Sandi?
                            </Link>
                        </div>
                        <div class="relative">
                            <div
                                class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-600"
                            >
                                <Lock class="h-4 w-4" aria-hidden="true" />
                            </div>
                            <input
                                id="password"
                                :type="showPassword ? 'text' : 'password'"
                                v-model="form.password"
                                placeholder="Masukkan kata sandi"
                                required
                                autocomplete="current-password"
                                class="w-full h-11 pl-10 pr-11 rounded-xl border border-slate-300 bg-[#f8fafc] hover:bg-slate-100/70 focus:bg-white text-sm text-slate-900 placeholder:text-slate-600 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 transition-colors"
                            />
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                                :aria-pressed="showPassword"
                                class="absolute inset-y-0 right-0 w-11 flex items-center justify-center text-slate-600 hover:text-slate-900 cursor-pointer rounded-r-xl"
                            >
                                <EyeOff v-if="showPassword" class="h-4 w-4" aria-hidden="true" />
                                <Eye v-else class="h-4 w-4" aria-hidden="true" />
                            </button>
                        </div>
                        <p
                            v-if="form.errors.password"
                            class="text-xs text-rose-700 font-medium mt-1"
                        >
                            {{ form.errors.password }}
                        </p>
                    </div>

                    <!-- Remember Me Checkbox -->
                    <div class="flex items-center justify-between pt-0.5">
                        <label
                            for="remember"
                            class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer"
                        >
                            <input
                                id="remember"
                                type="checkbox"
                                v-model="form.remember"
                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600/25"
                            />
                            <span>Ingat saya di perangkat ini</span>
                        </label>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full h-11 bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white font-semibold text-sm rounded-xl transition-colors flex items-center justify-center cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed mt-2"
                    >
                        <span>{{
                            form.processing ? "Memproses..." : "Masuk"
                        }}</span>
                    </button>
                </form>

                <!-- Footer link inside card -->
                <div
                    class="mt-6 pt-4 border-t border-slate-100 text-center text-xs text-slate-600"
                >
                    Belum memiliki akun?
                    <Link
                        :href="route('register')"
                        class="text-blue-700 font-semibold hover:underline ml-1"
                    >
                        Daftar Akun
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>
