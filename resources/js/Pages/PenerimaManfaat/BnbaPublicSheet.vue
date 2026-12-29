<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from "vue";
import { Head } from "@inertiajs/vue3";
import axios from "axios";
import BnbaSpreadsheetGrid from "@/Components/Bnba/BnbaSpreadsheetGrid.vue";
import {
    FileSpreadsheet,
    Lock,
    Eye,
    Edit3,
    UserCheck,
    AlertTriangle,
    Clock,
} from "lucide-vue-next";

const props = defineProps({
    invalidReason: { type: String, default: null },
    token: { type: String, default: "" },
    shareConfig: { type: Object, default: () => ({}) },
    kelompok: { type: Object, default: () => ({}) },
    schema: { type: Object, default: () => ({ sheets: {} }) },
    rowsBySheet: { type: Object, default: () => ({}) },
    syncTimestamp: { type: String, default: "" },
    pinRequired: { type: Boolean, default: false },
    pinLabel: { type: String, default: "NPSN" },
});

const pinInput = ref("");
const pinError = ref("");
const verifyingPin = ref(false);

async function verifyPin() {
    const val = pinInput.value.trim();
    if (!val || verifyingPin.value) return;
    verifyingPin.value = true;
    pinError.value = "";
    try {
        await axios.post(route("bnba.public-verify-pin", props.token), {
            pin: val,
        });
        window.location.reload();
    } catch (err) {
        pinError.value =
            err?.response?.data?.message ||
            `Kode PIN (${props.pinLabel}) tidak sesuai.`;
    } finally {
        verifyingPin.value = false;
    }
}

const storageKey = computed(() => `bnba_guest_editor_${props.token}`);
const editorName = ref("");
const tempName = ref("");
const needsIdentity = ref(false);

const liveShareConfig = ref({ ...(props.shareConfig || {}) });
const liveInvalidReason = ref(props.invalidReason);

let lastMaskNik = props.shareConfig?.mask_nik ?? null;
let lastScopesKey = JSON.stringify(props.shareConfig?.sub_kategori_scopes || []);

const nowTick = ref(Date.now());
let countdownTimer = null;

const expiresCountdownText = computed(() => {
    const exp = liveShareConfig.value?.expires_at;
    if (!exp) return "Tanpa Batas Waktu";
    const diffMs = new Date(exp).getTime() - nowTick.value;
    if (diffMs <= 0) return "Kedaluwarsa";
    const totalSec = Math.floor(diffMs / 1000);
    const days = Math.floor(totalSec / 86400);
    const hours = Math.floor((totalSec % 86400) / 3600);
    const mins = Math.floor((totalSec % 3600) / 60);
    const secs = totalSec % 60;
    const hhmmss = [hours, mins, secs]
        .map((n) => String(n).padStart(2, "0"))
        .join(":");
    return days > 0 ? `${days}h ${hhmmss}` : hhmmss;
});

const isExpiringSoon = computed(() => {
    const exp = liveShareConfig.value?.expires_at;
    if (!exp) return false;
    const diffMs = new Date(exp).getTime() - nowTick.value;
    return diffMs > 0 && diffMs < 3600 * 1000;
});

function handleShareConfigUpdated(newCfg) {
    const maskChanged =
        lastMaskNik !== null &&
        typeof newCfg.mask_nik === "boolean" &&
        newCfg.mask_nik !== lastMaskNik;
    const newScopesKey = JSON.stringify(newCfg.sub_kategori_scopes || []);
    const scopesChanged =
        Array.isArray(newCfg.sub_kategori_scopes) &&
        newScopesKey !== lastScopesKey;

    lastMaskNik = newCfg.mask_nik ?? lastMaskNik;
    lastScopesKey = newScopesKey;

    liveShareConfig.value = {
        ...liveShareConfig.value,
        ...newCfg,
    };
    if (maskChanged || scopesChanged) {
        window.location.reload();
    }
}

function handleLinkRevoked() {
    liveInvalidReason.value =
        "Link BNBA ini baru saja dinonaktifkan oleh admin.";
}

onMounted(() => {
    if (props.pinRequired) return;

    countdownTimer = setInterval(() => {
        nowTick.value = Date.now();
        const exp = liveShareConfig.value?.expires_at;
        if (exp && new Date(exp).getTime() <= nowTick.value) {
            liveInvalidReason.value =
                "Link BNBA ini sudah melewati batas waktu akses.";
        }
    }, 1000);

    if (!liveInvalidReason.value && liveShareConfig.value?.can_edit) {
        const saved = localStorage.getItem(storageKey.value) || "";
        if (saved.trim()) {
            editorName.value = saved.trim();
        } else {
            needsIdentity.value = true;
        }
    }
});

onBeforeUnmount(() => {
    clearInterval(countdownTimer);
});

function saveIdentity() {
    const val = tempName.value.trim();
    if (!val) return;
    editorName.value = val;
    localStorage.setItem(storageKey.value, val);
    needsIdentity.value = false;
}
</script>

<template>
    <Head
        :title="
            liveInvalidReason
                ? 'Link BNBA Tidak Valid'
                : pinRequired
                  ? `Verifikasi ${pinLabel} - ${kelompok.nama_kelompok || 'BNBA'}`
                  : `BNBA - ${kelompok.nama_kelompok}`
        "
    />

    <div class="min-h-screen bg-slate-50 text-slate-900">
        <!-- Invalid Link State -->
        <div
            v-if="liveInvalidReason"
            class="flex min-h-screen items-center justify-center p-4"
        >
            <div
                class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 text-center shadow-sm space-y-3"
            >
                <div
                    class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-rose-50 text-rose-600"
                >
                    <AlertTriangle class="h-6 w-6" />
                </div>
                <h1 class="text-base font-bold text-slate-900">
                    Akses Link Tidak Tersedia
                </h1>
                <p class="text-xs text-slate-600">
                    {{ liveInvalidReason }}
                </p>
            </div>
        </div>

        <!-- PIN Gate State -->
        <div
            v-else-if="pinRequired"
            class="flex min-h-screen items-center justify-center p-4"
        >
            <form
                @submit.prevent="verifyPin"
                class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-4"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"
                    >
                        <Lock class="h-5 w-5" />
                    </div>
                    <div>
                        <h1 class="text-base font-bold text-slate-900">
                            Verifikasi Akses BNBA
                        </h1>
                        <p class="text-xs text-slate-500">
                            {{ kelompok.nama_kelompok }} • {{ kelompok.satuan_label }}
                        </p>
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600">
                    Demi keamanan data penerima manfaat, masukkan
                    <strong class="text-slate-800">{{ pinLabel }}</strong>
                    yang terdaftar untuk membuka spreadsheet ini.
                </div>

                <div>
                    <label class="mb-1.5 block text-xs font-semibold text-slate-700">
                        Kode PIN ({{ pinLabel }})
                    </label>
                    <input
                        v-model="pinInput"
                        type="text"
                        required
                        autofocus
                        autocomplete="off"
                        :placeholder="`Masukkan ${pinLabel}`"
                        class="h-10 w-full rounded-xl border border-slate-200 px-3 text-sm font-mono tracking-wide focus:border-primary focus:outline-none"
                    />
                    <p
                        v-if="pinError"
                        class="mt-1.5 text-xs font-medium text-rose-600"
                    >
                        {{ pinError }}
                    </p>
                </div>

                <button
                    type="submit"
                    :disabled="verifyingPin || !pinInput.trim()"
                    class="h-10 w-full rounded-xl bg-primary text-xs font-semibold text-white hover:bg-primary/90 disabled:opacity-50 cursor-pointer"
                >
                    {{ verifyingPin ? "Memverifikasi..." : "Buka Spreadsheet" }}
                </button>
            </form>
        </div>

        <!-- Valid Public Spreadsheet -->
        <div v-else class="w-full space-y-2.5 px-3 py-3 sm:px-4">
            <!-- Header -->
            <div
                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary"
                    >
                        <FileSpreadsheet class="h-5 w-5" />
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-base font-bold text-slate-900">
                                {{ kelompok.nama_kelompok }}
                            </h1>
                            <span
                                class="rounded-full border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600"
                            >
                                {{ kelompok.satuan_label }} • {{ kelompok.kategori }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-500">
                            {{ kelompok.unit_sppg_nama }}
                            <span v-if="liveShareConfig.sub_kategori_scope">
                                • Khusus Sheet:
                                <strong>{{ liveShareConfig.sub_kategori_scope }}</strong>
                            </span>
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="inline-flex items-center gap-1 rounded-full border px-3 py-1 text-xs font-semibold tabular-nums"
                        :class="
                            isExpiringSoon
                                ? 'border-amber-200 bg-amber-50 text-amber-700'
                                : 'border-slate-200 bg-slate-50 text-slate-600'
                        "
                        title="Sisa masa berlaku link akses ini"
                    >
                        <Clock class="h-3.5 w-3.5" />
                        <span>
                            {{
                                liveShareConfig.expires_at
                                    ? `Sisa: ${expiresCountdownText}`
                                    : expiresCountdownText
                            }}
                        </span>
                    </span>

                    <span
                        class="inline-flex items-center gap-1 rounded-full border px-3 py-1 text-xs font-semibold"
                        :class="
                            liveShareConfig.can_edit
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                : 'border-slate-200 bg-slate-100 text-slate-700'
                        "
                    >
                        <Edit3 v-if="liveShareConfig.can_edit" class="h-3.5 w-3.5" />
                        <Eye v-else class="h-3.5 w-3.5" />
                        {{
                            liveShareConfig.can_add &&
                            liveShareConfig.can_edit &&
                            liveShareConfig.can_delete
                                ? "Penuh (Tambah, Edit, Hapus)"
                                : liveShareConfig.can_edit &&
                                    liveShareConfig.can_delete
                                  ? "Edit & Hapus"
                                  : liveShareConfig.can_edit
                                    ? "Edit Saja"
                                    : "Lihat Saja"
                        }}
                    </span>

                    <button
                        v-if="liveShareConfig.can_edit && editorName"
                        type="button"
                        @click="
                            tempName = editorName;
                            needsIdentity = true;
                        "
                        class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-white px-3 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50 cursor-pointer"
                    >
                        <UserCheck class="h-3.5 w-3.5 text-primary" />
                        {{ editorName }}
                    </button>
                </div>
            </div>

            <BnbaSpreadsheetGrid
                :kelompok="kelompok"
                :schema="schema"
                :initial-rows-by-sheet="rowsBySheet"
                :initial-sync-timestamp="syncTimestamp"
                :bulk-upsert-url="route('bnba.public-bulk-upsert', token)"
                :destroy-rows-url="route('bnba.public-destroy-rows', token)"
                :changes-url="route('bnba.public-changes', token)"
                :can-add="Boolean(liveShareConfig.can_add)"
                :can-edit="Boolean(liveShareConfig.can_edit)"
                :can-delete="Boolean(liveShareConfig.can_delete)"
                :editor-name="editorName"
                @share-config-updated="handleShareConfigUpdated"
                @link-revoked="handleLinkRevoked"
            />
        </div>

        <!-- Prompt Nama Pengisi (1x untuk tamu edit) -->
        <div
            v-if="needsIdentity"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs"
        >
            <form
                @submit.prevent="saveIdentity"
                class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-5 shadow-xl space-y-4"
            >
                <div class="flex items-center gap-2.5">
                    <div
                        class="flex h-9 w-9 items-center justify-center rounded-xl bg-primary/10 text-primary"
                    >
                        <Lock class="h-4 w-4" />
                    </div>
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">
                            Identitas Pengisi Data
                        </h2>
                        <p class="text-[11px] text-slate-500">
                            Untuk mencatat siapa yang memperbarui sheet BNBA
                        </p>
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-semibold text-slate-700">
                        Nama &amp; Jabatan
                    </label>
                    <input
                        v-model="tempName"
                        type="text"
                        required
                        autofocus
                        placeholder="Contoh: Bu Sari - TU SDN 01"
                        class="h-10 w-full rounded-xl border border-slate-200 px-3 text-xs focus:border-primary focus:outline-none"
                    />
                </div>

                <button
                    type="submit"
                    class="h-9 w-full rounded-xl bg-primary text-xs font-semibold text-white hover:bg-primary/90 cursor-pointer"
                >
                    Lanjutkan ke Spreadsheet
                </button>
            </form>
        </div>
    </div>
</template>
