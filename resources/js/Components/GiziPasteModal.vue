<script setup>
import { ref, computed, watch } from 'vue';
import Modal from '@/Components/Modal.vue';
import {
    ClipboardPaste,
    Lightbulb,
    Check,
} from 'lucide-vue-next';
import {
    NUTRISI_META,
    parsePastedNutritionText,
} from '@/Services/giziPasteHelper';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    targetTitle: {
        type: String,
        default: 'Porsi Standar',
    },
    initialText: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['close', 'apply']);

const inputText = ref('');

watch(
    () => props.show,
    (val) => {
        if (val) {
            inputText.value = props.initialText || '';
        } else {
            inputText.value = '';
        }
    },
    { immediate: true }
);

// Hasil parsing otomatis secara realtime
const parseResult = computed(() => {
    return parsePastedNutritionText(inputText.value, 'energi');
});

function handleApply() {
    if (parseResult.value.count > 0) {
        emit('apply', parseResult.value.values);
    }
}

function handleClose() {
    emit('close');
}
</script>

<template>
    <Modal :show="show" @close="handleClose" max-width="lg">
        <div class="p-5 sm:p-6 space-y-4">
            <!-- Header Modal -->
            <div class="flex items-start gap-3.5">
                <div
                    class="h-11 w-11 rounded-2xl bg-primary/10 text-primary flex items-center justify-center shrink-0 border border-primary/20 shadow-2xs"
                >
                    <ClipboardPaste class="h-6 w-6 stroke-[2.2]" />
                </div>
                <div class="space-y-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="text-base font-bold text-slate-900 leading-snug">
                            Tempel Data Kandungan Gizi
                        </h3>
                        <span
                            class="px-2 py-0.5 rounded-md text-xs font-semibold bg-blue-100 text-blue-800 border border-blue-200"
                        >
                            {{ targetTitle }}
                        </span>
                    </div>
                    <p class="text-xs font-medium text-slate-600">
                        Salin 5 nilai zat gizi dari Excel, spreadsheet, tabel, atau teks dan tempel di sini.
                    </p>
                </div>
            </div>

            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <label for="gizi-paste-textarea" class="block text-xs font-bold text-slate-700">
                        Tempel Teks / Data Excel di Sini:
                    </label>
                    <span
                        v-if="parseResult.count > 0"
                        class="text-xs font-bold text-emerald-700 flex items-center gap-1"
                    >
                        <Check class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>{{ parseResult.count }} Nilai Gizi Terdeteksi</span>
                    </span>
                </div>

                <textarea
                    id="gizi-paste-textarea"
                    v-model="inputText"
                    rows="4"
                    placeholder="Contoh dari sel Excel (1 baris/kolom):&#10;550&#10;18.5&#10;16&#10;75&#10;6.5&#10;&#10;Atau format teks:&#10;Energi: 550 kkal, Protein: 18.5 g, Lemak: 16 g, Karbohidrat: 75 g, Serat: 6.5 g"
                    class="w-full text-xs font-medium rounded-xl border border-slate-300 p-3 text-slate-800 transition-colors resize-none shadow-2xs font-mono"
                    autofocus
                ></textarea>
            </div>

            <div class="space-y-1.5">
                <span class="text-xs font-bold text-slate-700 block">
                    Pratinjau Nilai yang Terdeteksi:
                </span>
                <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
                    <div
                        v-for="item in NUTRISI_META"
                        :key="item.key"
                        :class="[
                            'p-2 rounded-xl border text-center transition-colors',
                            parseResult.values[item.key] !== undefined
                                ? 'bg-emerald-50 border-emerald-300 ring-1 ring-emerald-200 shadow-2xs'
                                : 'bg-slate-50 border-slate-200 opacity-75',
                        ]"
                    >
                        <div class="text-xs font-semibold text-slate-700 truncate mt-0.5">
                            {{ item.label }}
                        </div>
                        <div class="text-xs font-bold text-slate-900 mt-0.5 tabular-nums">
                            <span v-if="parseResult.values[item.key] !== undefined">
                                {{ parseResult.values[item.key] }}
                            </span>
                            <span v-else class="text-slate-600 font-normal">-</span>
                            <span class="text-xs text-slate-600 font-normal ml-0.5">
                                {{ item.unit }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div
                class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-xs text-slate-700 space-y-1"
            >
                <p class="font-bold text-slate-800 flex items-center gap-1.5">
                    <Lightbulb class="h-3.5 w-3.5 text-amber-700 shrink-0" aria-hidden="true" />
                    <span>Format yang Didukung:</span>
                </p>
                <ul class="list-disc list-inside space-y-0.5 text-slate-600 pl-1 text-xs">
                    <li>
                        Salin 5 sel dari Excel (kolom vertikal atau baris horizontal terpisah tab).
                    </li>
                    <li>
                        Format teks berlabel (e.g. <em>Energi 550, Prot 18.5, Fat 16, Karbo 75, Serat 6.5</em>).
                    </li>
                    <li>
                        Mendukung koma desimal Indonesia (contoh: <code>18,5</code> otomatis menjadi <code>18.5</code>).
                    </li>
                    <li>
                        <strong>Tips Praktis:</strong> Anda juga bisa langsung menekan <kbd class="px-1 py-0.5 bg-slate-200 rounded text-xs font-mono">Ctrl + V</kbd> pada kolom input gizi mana pun!
                    </li>
                </ul>
            </div>

            <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-200">
                <button
                    type="button"
                    @click="handleClose"
                    class="h-10 px-4 rounded-xl text-xs font-semibold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                >
                    Batal
                </button>
                <button
                    type="button"
                    @click="handleApply"
                    :disabled="parseResult.count === 0"
                    class="h-10 px-4 rounded-xl text-xs font-semibold bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed shadow-2xs transition-colors cursor-pointer flex items-center gap-1.5"
                >
                    <Check class="h-4 w-4" aria-hidden="true" />
                    <span>
                        Terapkan Nilai Gizi
                        <template v-if="parseResult.count > 0">
                            ({{ parseResult.count }})
                        </template>
                    </span>
                </button>
            </div>
        </div>
    </Modal>
</template>
