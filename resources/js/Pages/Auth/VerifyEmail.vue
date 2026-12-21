<script setup>
import { computed, ref } from "vue";
import { Head, Link, useForm, usePage, router } from "@inertiajs/vue3";
import { MailCheck, Send, LogOut, CheckCircle2, ShieldCheck } from "lucide-vue-next";

const props = defineProps({
    status: {
        type: String,
        default: null,
    },
});

const page = usePage();
const userEmail = computed(() => page.props.auth?.user?.email || "email Anda");

const form = useForm({});
const simulating = ref(false);

const submit = () => {
    form.post(route("verification.send"));
};

const simulateVerify = () => {
    simulating.value = true;
    router.post(route("verification.simulate"), {}, {
        onFinish: () => {
            simulating.value = false;
        },
    });
};

const verificationLinkSent = computed(
    () => props.status === "verification-link-sent"
);
</script>

<template>
    <Head title="Verifikasi Alamat Email - SIPEGE" />

    <div
        class="min-h-screen bg-[#f8fafc] flex flex-col justify-center items-center p-4 sm:p-6"
    >
        <div class="relative w-full max-w-[460px]">
            <div
                class="relative z-10 w-full bg-white rounded-2xl shadow-xs border border-slate-200 px-7 py-8 sm:px-9 sm:py-9 text-center"
            >
                <div class="flex justify-center mb-3.5">
                    <img
                        src="/images/logo/BGN_LOGO_MAIN.png"
                        alt="Logo BGN"
                        width="64"
                        height="64"
                        class="h-16 w-16 object-contain"
                    />
                </div>

                <div class="mx-auto w-14 h-14 rounded-xl bg-blue-50 border border-blue-200 text-blue-700 flex items-center justify-center mb-4">
                    <MailCheck class="h-7 w-7" aria-hidden="true" />
                </div>

                <h1 class="text-lg sm:text-xl font-bold text-slate-900 tracking-tight">
                    Verifikasi Alamat Email Anda
                </h1>

                <p class="text-xs text-slate-700 leading-relaxed mt-2.5">
                    Tautan verifikasi akun <strong>SIPEGE</strong> telah dikirimkan ke:
                </p>

                <div class="my-3 py-2 px-3 rounded-xl bg-slate-50 border border-slate-200 font-mono text-xs font-bold text-blue-700 break-all select-all">
                    {{ userEmail }}
                </div>

                <p class="text-xs text-slate-600 leading-relaxed">
                    Buka kotak masuk email Anda lalu klik tombol <strong>"Verifikasi Email Sekarang"</strong> untuk mengaktifkan akun.
                </p>

                <div
                    v-if="verificationLinkSent"
                    class="my-4 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs flex items-center justify-center gap-2"
                >
                    <CheckCircle2 class="h-4 w-4 shrink-0 text-emerald-700" aria-hidden="true" />
                    <span class="font-medium text-left">Tautan verifikasi baru berhasil dikirim ke email Anda.</span>
                </div>

                <div class="my-4 p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-950 text-left flex items-start gap-2">
                    <ShieldCheck class="h-4 w-4 text-amber-700 shrink-0 mt-0.5" aria-hidden="true" />
                    <p class="leading-relaxed">
                        Belum menerima email? Periksa folder <strong>Spam / Junk</strong> Anda atau kirim ulang tautan verifikasi di bawah.
                    </p>
                </div>

                <form @submit.prevent="submit" class="space-y-3 pt-2">
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full h-11 px-4 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl transition-colors flex items-center justify-center gap-2 cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                    >
                        <span v-if="form.processing" class="h-3.5 w-3.5 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
                        <Send v-else class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>{{ form.processing ? 'Mengirim Ulang...' : 'Kirim Ulang Email Verifikasi' }}</span>
                    </button>

                    <Link
                        :href="route('logout')"
                        method="post"
                        as="button"
                        class="w-full h-11 px-4 bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-semibold rounded-xl border border-slate-200 transition-colors flex items-center justify-center gap-1.5 cursor-pointer"
                    >
                        <LogOut class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Keluar / Ganti Akun</span>
                    </Link>
                </form>

                <div class="mt-4 pt-3 border-t border-slate-100">
                    <form @submit.prevent="simulateVerify">
                        <button
                            type="submit"
                            :disabled="simulating"
                            class="w-full h-10 px-3 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-semibold rounded-xl transition-colors flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-50"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5 text-emerald-700" aria-hidden="true" />
                            <span>{{ simulating ? 'Memproses Verifikasi...' : 'Verifikasi Sekarang (Simulasi Demo)' }}</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</template>
