<script setup>
import { ref } from "vue";
import { Head, Link, useForm } from "@inertiajs/vue3";
import { ShieldCheck, KeyRound, AlertCircle, ArrowLeft, Loader2 } from "lucide-vue-next";
import OtpDigitInput from "@/Components/OtpDigitInput.vue";

const useRecovery = ref(false);
const otpInputRef = ref(null);

const form = useForm({
    code: "",
    recovery_code: "",
});

function toggleMode() {
    useRecovery.value = !useRecovery.value;
    form.clearErrors();
    form.code = "";
    form.recovery_code = "";
}

function submit() {
    if (form.processing) return;
    if (!useRecovery.value && form.code.length < 6) {
        form.setError("code", "Masukkan lengkap 6 digit kode autentikasi.");
        otpInputRef.value?.focusFirstEmpty();
        return;
    }

    form.post(route("two-factor.login.store", undefined, false), {
        onFinish: () => {
            form.reset("code", "recovery_code");
        },
    });
}
</script>

<template>
    <Head title="Verifikasi Dua Faktor (2FA)" />

    <div
        class="min-h-screen min-h-[100dvh] w-full overflow-x-clip bg-[#f8fafc] flex flex-col justify-center items-center p-4 sm:p-6"
    >
        <div class="relative w-full max-w-[420px]">
            <!-- Main White Card -->
            <div
                class="relative z-10 w-full bg-white rounded-2xl shadow-xs border border-slate-200 px-7 py-8 sm:px-9 sm:py-9"
            >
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
                    <div class="mt-2 inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-blue-50 border border-blue-200 text-blue-800 text-[11px] font-semibold">
                        <ShieldCheck class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                        <span>Verifikasi Dua Faktor (2FA)</span>
                    </div>
                    <p class="text-xs text-slate-600 font-normal mt-2 leading-relaxed">
                        {{
                            useRecovery
                                ? "Masukkan salah satu kode pemulihan darurat (1 kali pakai) yang Anda simpan."
                                : "Masukkan kode 6 digit dari aplikasi Authenticator Anda untuk melanjutkan masuk."
                        }}
                    </p>
                </div>

                <!-- General Errors -->
                <div
                    v-if="Object.keys(form.errors).length > 0"
                    class="mb-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-start gap-2"
                >
                    <AlertCircle class="h-4 w-4 shrink-0 mt-0.5 text-rose-600" aria-hidden="true" />
                    <div>
                        <p class="font-semibold mb-0.5">
                            Verifikasi gagal:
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
                    <div v-if="!useRecovery" class="space-y-2">
                        <label
                            for="totp_code_0"
                            class="block text-xs font-bold text-slate-700"
                        >
                            Kode Autentikasi (6 Digit) <span class="text-rose-600">*</span>
                        </label>
                        <OtpDigitInput
                            ref="otpInputRef"
                            id-prefix="totp_code"
                            v-model="form.code"
                            :autofocus="true"
                            :disabled="form.processing"
                            :has-error="Boolean(form.errors.code)"
                            @update:model-value="form.clearErrors('code')"
                            @complete="submit"
                        />
                        <p
                            v-if="form.errors.code"
                            class="text-xs text-rose-700 font-medium mt-1"
                        >
                            {{ form.errors.code }}
                        </p>
                    </div>

                    <div v-else class="space-y-1.5">
                        <label
                            for="recovery_code"
                            class="block text-xs font-bold text-slate-700"
                        >
                            Kode Pemulihan Darurat <span class="text-rose-600">*</span>
                        </label>
                        <div class="relative">
                            <div
                                class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-600"
                            >
                                <KeyRound class="h-4 w-4" aria-hidden="true" />
                            </div>
                            <input
                                id="recovery_code"
                                v-model="form.recovery_code"
                                type="text"
                                autocomplete="off"
                                required
                                placeholder="XXXXX-XXXXX"
                                class="w-full h-11 pl-10 pr-3.5 rounded-xl border border-slate-300 bg-[#f8fafc] hover:bg-slate-100/70 focus:bg-white text-center text-sm font-mono font-bold uppercase tracking-wider text-slate-900 placeholder:text-slate-500 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 transition-colors"
                            />
                        </div>
                        <p
                            v-if="form.errors.recovery_code"
                            class="text-xs text-rose-700 font-medium mt-1"
                        >
                            {{ form.errors.recovery_code }}
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full h-11 bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white font-semibold text-sm rounded-xl transition-colors flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed mt-2"
                    >
                        <Loader2 v-if="form.processing" class="h-4 w-4 animate-spin" aria-hidden="true" />
                        <span>{{ form.processing ? "Memproses..." : "Verifikasi & Masuk" }}</span>
                    </button>
                </form>

                <!-- Footer link inside card -->
                <div
                    class="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between gap-2 text-xs text-slate-600"
                >
                    <button
                        type="button"
                        @click="toggleMode"
                        class="text-blue-700 font-semibold hover:underline cursor-pointer"
                    >
                        {{ useRecovery ? "Gunakan kode Authenticator" : "Gunakan kode pemulihan" }}
                    </button>

                    <Link
                        :href="route('login', undefined, false)"
                        class="inline-flex items-center gap-1 font-semibold text-slate-600 hover:text-slate-900"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Kembali</span>
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>
