<script setup>
import Modal from "@/Components/Modal.vue";
import Button from "@/Components/ui/Button.vue";
import { Trash2 } from "lucide-vue-next";

defineProps({
    isOpen: {
        type: Boolean,
        default: false,
    },
    deletingKelompok: {
        type: Object,
        default: null,
    },
    isDeleting: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(["close", "confirm"]);
</script>

<template>
    <!-- ================= MODAL KONFIRMASI HAPUS ================= -->
    <Modal :show="isOpen" @close="emit('close')" max-width="md">
        <div v-if="deletingKelompok" class="p-6 space-y-4">
            <div
                class="h-12 w-12 rounded-full bg-rose-50 text-rose-600 border border-rose-100 flex items-center justify-center mx-auto"
            >
                <Trash2 class="h-6 w-6" />
            </div>
            <div class="text-center space-y-1">
                <h3 class="text-base font-bold text-slate-900">
                    Arsipkan Kelompok Penerima Manfaat?
                </h3>
                <p class="text-xs text-slate-500 leading-relaxed">
                    Kelompok
                    <strong class="text-slate-800"
                        >"{{ deletingKelompok.nama_kelompok }}"</strong
                    >
                    akan dinonaktifkan &amp; diarsipkan. Seluruh catatan Work Order, Rekap Distribusi, dan Pembayaran Insentif terdahulu tetap utuh.
                </p>
            </div>

            <div class="flex flex-col-reverse sm:flex-row items-center justify-center gap-2.5 sm:gap-3 pt-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="w-full sm:w-auto"
                    @click="emit('close')"
                    :disabled="isDeleting"
                >
                    Batal
                </Button>
                <Button
                    type="button"
                    variant="destructive"
                    size="sm"
                    @click="emit('confirm')"
                    :disabled="isDeleting"
                    className="w-full sm:w-auto bg-rose-600 hover:bg-rose-700 text-white"
                >
                    {{ isDeleting ? "Mengarsipkan..." : "Ya, Arsipkan" }}
                </Button>
            </div>
        </div>
    </Modal>
</template>
