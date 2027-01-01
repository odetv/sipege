<script setup>
import { ref, computed } from "vue";
import { Head, router, useForm } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import LandingBeritaModal from "@/Components/LandingBeritaModal.vue";
import {
    Megaphone,
    Plus,
    Pencil,
    Trash2,
    Eye,
    Pin,
    CheckCircle2,
    XCircle,
    Save,
    X,
    Calendar,
    ExternalLink,
    Search,
    Layers,
} from "lucide-vue-next";

const props = defineProps({
    config: { type: Object, required: true },
    kategoriOptions: { type: Array, default: () => [] },
    landingPreview: { type: Object, default: () => ({ enabled: false, items: [] }) },
});

const settingsForm = useForm({
    is_modal_enabled: Boolean(props.config?.is_modal_enabled),
    modal_title: props.config?.modal_title || "Informasi & Berita Terkini",
    show_once_per_session: Boolean(props.config?.show_once_per_session),
});

const showPreviewModal = ref(false);
const showItemModal = ref(false);
const editingItemId = ref(null);
const showDeleteModal = ref(false);
const itemToDelete = ref(null);
const isDeleting = ref(false);
const searchQuery = ref("");
const filterStatus = ref("all");

const itemForm = useForm({
    judul: "",
    kategori: props.kategoriOptions[0] || "Pengumuman",
    ringkasan: "",
    konten: "",
    tautan_label: "",
    tautan_url: "",
    tanggal_mulai: "",
    waktu_mulai: "",
    tanggal_selesai: "",
    waktu_selesai: "",
    is_active: true,
    is_pinned: false,
    urutan: 0,
});

const itemsList = computed(() =>
    Array.isArray(props.config?.items) ? props.config.items : [],
);

const activeItemsCount = computed(
    () => itemsList.value.filter((it) => Boolean(it.is_active)).length,
);

const pinnedItemsCount = computed(
    () => itemsList.value.filter((it) => Boolean(it.is_pinned)).length,
);

const filteredItems = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return itemsList.value.filter((it) => {
        if (filterStatus.value === "active" && !it.is_active) return false;
        if (filterStatus.value === "inactive" && it.is_active) return false;
        if (!q) return true;
        return (
            String(it.judul || "").toLowerCase().includes(q) ||
            String(it.kategori || "").toLowerCase().includes(q) ||
            String(it.ringkasan || "").toLowerCase().includes(q) ||
            String(it.konten || "").toLowerCase().includes(q)
        );
    });
});

function saveSettings() {
    settingsForm.put(route("admin.berita-informasi.settings"), {
        preserveScroll: true,
        onSuccess: () => {
            settingsForm.defaults({
                is_modal_enabled: settingsForm.is_modal_enabled,
                modal_title: settingsForm.modal_title,
                show_once_per_session: settingsForm.show_once_per_session,
            });
            settingsForm.reset();
        },
    });
}

function openCreateModal() {
    editingItemId.value = null;
    itemForm.reset();
    itemForm.kategori = props.kategoriOptions[0] || "Pengumuman";
    itemForm.is_active = true;
    itemForm.is_pinned = false;
    const maxUrutan = itemsList.value.reduce(
        (max, it) => Math.max(max, Number(it.urutan || 0)),
        0,
    );
    itemForm.urutan = maxUrutan + 1;
    itemForm.clearErrors();
    showItemModal.value = true;
}

function openEditModal(item) {
    editingItemId.value = item.id;
    itemForm.judul = item.judul || "";
    itemForm.kategori = item.kategori || "Pengumuman";
    itemForm.ringkasan = item.ringkasan || "";
    itemForm.konten = item.konten || "";
    itemForm.tautan_label = item.tautan_label || "";
    itemForm.tautan_url = item.tautan_url || "";
    itemForm.tanggal_mulai = item.tanggal_mulai || "";
    itemForm.waktu_mulai = item.waktu_mulai || "";
    itemForm.tanggal_selesai = item.tanggal_selesai || "";
    itemForm.waktu_selesai = item.waktu_selesai || "";
    itemForm.is_active = Boolean(item.is_active);
    itemForm.is_pinned = Boolean(item.is_pinned);
    itemForm.urutan = Number(item.urutan || 0);
    itemForm.clearErrors();
    showItemModal.value = true;
}

function submitItem() {
    if (editingItemId.value) {
        itemForm.put(route("admin.berita-informasi.update", editingItemId.value), {
            preserveScroll: true,
            onSuccess: () => {
                showItemModal.value = false;
            },
        });
    } else {
        itemForm.post(route("admin.berita-informasi.store"), {
            preserveScroll: true,
            onSuccess: () => {
                showItemModal.value = false;
            },
        });
    }
}

function toggleItemStatus(item) {
    router.patch(
        route("admin.berita-informasi.toggle", item.id),
        {},
        { preserveScroll: true },
    );
}

function deleteItem(item) {
    itemToDelete.value = item;
    showDeleteModal.value = true;
}

function confirmDeleteItem() {
    if (!itemToDelete.value || isDeleting.value) return;
    isDeleting.value = true;
    router.delete(route("admin.berita-informasi.destroy", itemToDelete.value.id), {
        preserveScroll: true,
        onFinish: () => {
            isDeleting.value = false;
            showDeleteModal.value = false;
            itemToDelete.value = null;
        },
    });
}

function getKategoriBadge(kategori) {
    switch (kategori) {
        case "Peringatan":
            return "bg-rose-50 text-rose-700 border-rose-200";
        case "Pembaruan Sistem":
            return "bg-indigo-50 text-indigo-700 border-indigo-200";
        case "Panduan":
            return "bg-emerald-50 text-emerald-700 border-emerald-200";
        case "Berita":
            return "bg-sky-50 text-sky-700 border-sky-200";
        default:
            return "bg-amber-50 text-amber-800 border-amber-200";
    }
}

const previewItemsForModal = computed(() => {
    const active = itemsList.value.filter((it) => Boolean(it.is_active));
    return active.length > 0 ? active : itemsList.value;
});
</script>

<template>
    <Head title="Berita & Informasi - SIPEGE" />

    <AppLayout
        title="Berita & Informasi"
        subtitle="Kelola berita dan informasi yang ditampilkan sebagai modal di halaman awal SIPEGE"
    >
        <div class="space-y-5 pb-16">
            <!-- Header Bar -->
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <Megaphone class="h-5 w-5" aria-hidden="true" />
                    </div>
                    <div class="min-w-0">
                        <h1 class="text-lg font-bold text-slate-900">
                            Berita &amp; Informasi Tampilan Awal
                        </h1>
                        <p class="text-xs text-slate-600">
                            Atur pengumuman, berita, atau pembaruan sistem yang muncul otomatis dalam modal pada halaman awal (<code class="font-mono text-[11px] bg-slate-100 px-1.5 py-0.5 rounded">/</code>).
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <button
                        type="button"
                        :disabled="previewItemsForModal.length === 0"
                        @click="showPreviewModal = true"
                        class="inline-flex items-center gap-1.5 min-h-[38px] px-3.5 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 disabled:opacity-50 text-slate-700 text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                    >
                        <Eye class="w-3.5 h-3.5 text-slate-600" aria-hidden="true" />
                        <span>Pratinjau Modal</span>
                    </button>
                    <button
                        type="button"
                        @click="openCreateModal"
                        class="inline-flex items-center gap-1.5 min-h-[38px] px-4 py-2 rounded-lg bg-primary hover:bg-primary/90 text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                    >
                        <Plus class="w-3.5 h-3.5" aria-hidden="true" />
                        <span>Tambah</span>
                    </button>
                </div>
            </div>

            <!-- 4 Summary Statistic Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-3.5">
                <div class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-sky-50 text-sky-600 shrink-0">
                        <Layers class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10.5px] font-semibold text-slate-500 uppercase tracking-wider">Total Berita</p>
                        <p class="text-lg sm:text-xl font-extrabold text-slate-900 leading-tight tabular-nums">{{ itemsList.length }}</p>
                        <p class="text-[10.5px] text-slate-500 truncate">item tersimpan</p>
                    </div>
                </div>

                <div class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-emerald-50 text-emerald-600 shrink-0">
                        <CheckCircle2 class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10.5px] font-semibold text-slate-500 uppercase tracking-wider">Berita Aktif</p>
                        <p class="text-lg sm:text-xl font-extrabold text-emerald-700 leading-tight tabular-nums">{{ activeItemsCount }}</p>
                        <p class="text-[10.5px] text-slate-500 truncate">siap ditampilkan</p>
                    </div>
                </div>

                <div class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-indigo-50 text-indigo-600 shrink-0">
                        <Pin class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10.5px] font-semibold text-slate-500 uppercase tracking-wider">Disematkan</p>
                        <p class="text-lg sm:text-xl font-extrabold text-indigo-700 leading-tight tabular-nums">{{ pinnedItemsCount }}</p>
                        <p class="text-[10.5px] text-slate-500 truncate">prioritas utama</p>
                    </div>
                </div>

                <div class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex items-center gap-3">
                    <div
                        :class="[
                            'p-2.5 rounded-lg shrink-0',
                            settingsForm.is_modal_enabled && activeItemsCount > 0
                                ? 'bg-emerald-50 text-emerald-600'
                                : 'bg-slate-100 text-slate-500',
                        ]"
                    >
                        <Megaphone class="h-4 w-4 sm:h-5 sm:w-5" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-[10.5px] font-semibold text-slate-500 uppercase tracking-wider">Status Modal</p>
                        <p
                            :class="[
                                'text-sm sm:text-base font-extrabold leading-tight truncate',
                                settingsForm.is_modal_enabled && activeItemsCount > 0
                                    ? 'text-emerald-700'
                                    : 'text-slate-700',
                            ]"
                        >
                            {{ settingsForm.is_modal_enabled && activeItemsCount > 0 ? "Tayang" : "Nonaktif" }}
                        </p>
                        <p class="text-[10.5px] text-slate-500 truncate">
                            {{ settingsForm.show_once_per_session ? "1x per sesi" : "Setiap buka /" }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Pengaturan Tampilan Modal -->
            <form
                @submit.prevent="saveSettings"
                class="bg-white rounded-xl border border-slate-200 p-4 sm:p-5 shadow-2xs space-y-4"
            >
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 border-b border-slate-100">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">
                            Pengaturan Modal Halaman Awal
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">
                            Modal hanya tampil di halaman awal apabila opsi aktif dinyalakan dan terdapat minimal 1 berita berstatus Aktif.
                        </p>
                    </div>
                    <span
                        :class="[
                            'px-2.5 py-1 rounded-full text-[11px] font-bold border self-start sm:self-auto inline-flex items-center gap-1.5',
                            settingsForm.is_modal_enabled && activeItemsCount > 0
                                ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                : 'bg-slate-100 text-slate-600 border-slate-200',
                        ]"
                    >
                        <CheckCircle2 v-if="settingsForm.is_modal_enabled && activeItemsCount > 0" class="h-3.5 w-3.5" />
                        <XCircle v-else class="h-3.5 w-3.5" />
                        <span>
                            {{
                                settingsForm.is_modal_enabled && activeItemsCount > 0
                                    ? `Aktif di Halaman Awal (${activeItemsCount} Berita)`
                                    : settingsForm.is_modal_enabled
                                      ? "Aktif (Belum ada berita aktif)"
                                      : "Tidak Ditampilkan di Halaman Awal"
                            }}
                        </span>
                    </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5 items-stretch">
                    <label
                        class="flex items-start gap-3 p-3.5 rounded-xl border border-slate-200 bg-slate-50/60 cursor-pointer hover:bg-slate-50 transition-colors"
                    >
                        <input
                            type="checkbox"
                            v-model="settingsForm.is_modal_enabled"
                            class="mt-0.5 rounded border-slate-300 text-primary focus:ring-primary"
                        />
                        <div class="text-xs">
                            <span class="font-bold text-slate-900 block">Tampilkan Modal di Tampilan Awal</span>
                            <span class="text-slate-600">Aktifkan untuk menampilkan modal informasi kepada pengunjung halaman utama.</span>
                        </div>
                    </label>

                    <label
                        class="flex items-start gap-3 p-3.5 rounded-xl border border-slate-200 bg-slate-50/60 cursor-pointer hover:bg-slate-50 transition-colors"
                    >
                        <input
                            type="checkbox"
                            v-model="settingsForm.show_once_per_session"
                            class="mt-0.5 rounded border-slate-300 text-primary focus:ring-primary"
                        />
                        <div class="text-xs">
                            <span class="font-bold text-slate-900 block">Sekali per Sesi Browser</span>
                            <span class="text-slate-600">Setelah ditutup pengunjung, modal tidak otomatis muncul ulang selama sesi tab berlangsung.</span>
                        </div>
                    </label>

                    <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/60 space-y-1.5 flex flex-col justify-center">
                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider">
                            Judul Header Modal
                        </label>
                        <input
                            v-model="settingsForm.modal_title"
                            type="text"
                            maxlength="150"
                            placeholder="Informasi & Berita Terkini"
                            class="w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary"
                        />
                    </div>
                </div>

                <div v-if="settingsForm.isDirty" class="flex justify-end pt-1">
                    <button
                        type="submit"
                        :disabled="settingsForm.processing"
                        class="inline-flex items-center gap-1.5 min-h-[36px] px-4 py-2 rounded-lg bg-primary hover:bg-primary/90 disabled:opacity-50 text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                    >
                        <Save class="h-3.5 w-3.5" />
                        <span>Simpan Pengaturan</span>
                    </button>
                </div>
            </form>

            <!-- Filter & Search Bar -->
            <div class="bg-white rounded-xl border border-slate-200 p-3.5 sm:p-4 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div class="relative flex-1 max-w-xl">
                    <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari judul, kategori, ringkasan, atau isi berita..."
                        class="w-full pl-10 pr-9 py-2 rounded-xl border border-slate-200 text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all"
                    />
                    <button
                        v-if="searchQuery"
                        type="button"
                        @click="searchQuery = ''"
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 cursor-pointer"
                    >
                        <X class="w-3.5 h-3.5" />
                    </button>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <select
                        v-model="filterStatus"
                        class="rounded-xl border border-slate-200 bg-white text-xs text-slate-700 font-semibold py-2 pl-3 pr-9 focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary"
                    >
                        <option value="all">Semua Status ({{ itemsList.length }})</option>
                        <option value="active">Aktif ({{ activeItemsCount }})</option>
                        <option value="inactive">Nonaktif ({{ itemsList.length - activeItemsCount }})</option>
                    </select>
                </div>
            </div>

            <!-- Tabel Daftar Berita & Informasi -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-2xs overflow-hidden">
                <div v-if="filteredItems.length === 0" class="p-10 text-center space-y-2">
                    <div class="h-12 w-12 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto">
                        <Megaphone class="h-6 w-6" />
                    </div>
                    <p class="text-sm font-bold text-slate-800">
                        {{ itemsList.length === 0 ? "Belum ada berita atau informasi" : "Tidak ada berita yang cocok dengan filter" }}
                    </p>
                    <p class="text-xs text-slate-500">
                        {{ itemsList.length === 0 ? 'Klik tombol "Tambah" untuk membuat informasi pertama.' : "Coba ubah kata kunci pencarian atau filter status." }}
                    </p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-semibold uppercase tracking-wider text-slate-600">
                            <tr>
                                <th class="py-3 px-4 w-12 text-center">No</th>
                                <th class="py-3 px-4">Berita &amp; Informasi</th>
                                <th class="py-3 px-4 w-36">Kategori</th>
                                <th class="py-3 px-4 w-44">Jadwal Tayang</th>
                                <th class="py-3 px-4 w-28 text-center">Status</th>
                                <th class="py-3 px-4 w-44 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs">
                            <tr
                                v-for="(item, idx) in filteredItems"
                                :key="item.id"
                                class="hover:bg-slate-50/70 transition-colors"
                            >
                                <td class="py-3.5 px-4 text-center font-semibold text-slate-500 tabular-nums align-top">
                                    {{ idx + 1 }}
                                </td>
                                <td class="py-3.5 px-4 align-top space-y-1 min-w-[260px]">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-bold text-slate-900 text-xs sm:text-sm">
                                            {{ item.judul }}
                                        </span>
                                        <span
                                            v-if="item.is_pinned"
                                            class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-primary/10 text-primary border border-primary/20 inline-flex items-center gap-1"
                                        >
                                            <Pin class="h-2.5 w-2.5" />
                                            <span>Disematkan</span>
                                        </span>
                                    </div>
                                    <p v-if="item.ringkasan" class="text-xs font-medium text-slate-700">
                                        {{ item.ringkasan }}
                                    </p>
                                    <p class="text-xs text-slate-600 line-clamp-2 whitespace-pre-line">
                                        {{ item.konten }}
                                    </p>
                                    <div v-if="item.tautan_url" class="text-[11px] text-primary font-medium inline-flex items-center gap-1 pt-0.5">
                                        <ExternalLink class="h-3 w-3" />
                                        <span>{{ item.tautan_label || item.tautan_url }}</span>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 align-top">
                                    <span
                                        :class="[
                                            'inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-bold border',
                                            getKategoriBadge(item.kategori),
                                        ]"
                                    >
                                        {{ item.kategori }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 align-top text-slate-600 text-[11px]">
                                    <div v-if="item.tanggal_mulai || item.tanggal_selesai || item.waktu_mulai || item.waktu_selesai" class="inline-flex items-start gap-1">
                                        <Calendar class="h-3 w-3 text-slate-400 shrink-0 mt-0.5" />
                                        <span>
                                            {{ [item.tanggal_mulai || "Sekarang", item.waktu_mulai ? `${item.waktu_mulai} WITA` : ""].filter(Boolean).join(" ") }}
                                            s/d
                                            {{ [item.tanggal_selesai || "Seterusnya", item.waktu_selesai ? `${item.waktu_selesai} WITA` : ""].filter(Boolean).join(" ") }}
                                        </span>
                                    </div>
                                    <span v-else class="text-slate-400">Selalu tayang saat aktif</span>
                                </td>
                                <td class="py-3.5 px-4 align-top text-center">
                                    <span
                                        :class="[
                                            'inline-flex px-2.5 py-0.5 rounded-full text-[11px] font-bold border',
                                            item.is_active
                                                ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                                : 'bg-slate-100 text-slate-600 border-slate-200',
                                        ]"
                                    >
                                        {{ item.is_active ? "Aktif" : "Nonaktif" }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 align-top text-right">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="toggleItemStatus(item)"
                                            class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-[11px] font-semibold text-slate-700 cursor-pointer"
                                        >
                                            {{ item.is_active ? "Nonaktifkan" : "Aktifkan" }}
                                        </button>
                                        <button
                                            type="button"
                                            @click="openEditModal(item)"
                                            class="p-1.5 rounded-lg border border-slate-200 bg-white hover:bg-primary/5 text-slate-600 hover:text-primary cursor-pointer"
                                            title="Edit"
                                        >
                                            <Pencil class="h-3.5 w-3.5" />
                                        </button>
                                        <button
                                            type="button"
                                            @click="deleteItem(item)"
                                            class="p-1.5 rounded-lg border border-slate-200 bg-white hover:bg-rose-50 text-slate-600 hover:text-rose-700 cursor-pointer"
                                            title="Hapus"
                                        >
                                            <Trash2 class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Modal Tambah / Edit Berita & Informasi -->
        <Teleport to="body">
            <div
                v-if="showItemModal"
                role="dialog"
                aria-modal="true"
                @keydown.esc="showItemModal = false"
                @click.self="showItemModal = false"
                class="fixed inset-0 z-[99998] bg-slate-950/75 flex items-center justify-center p-3 sm:p-5 overflow-y-auto"
            >
                <form
                    @submit.prevent="submitItem"
                    class="bg-white rounded-xl shadow-xl border border-slate-200 w-full max-w-2xl max-h-[92dvh] flex flex-col overflow-hidden my-auto"
                >
                    <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-2 shrink-0">
                        <div class="flex items-center gap-2.5">
                            <div class="h-8 w-8 rounded-lg bg-primary/10 text-primary flex items-center justify-center">
                                <Megaphone class="h-4 w-4" />
                            </div>
                            <h3 class="text-sm sm:text-base font-bold text-slate-900">
                                {{ editingItemId ? "Edit Berita & Informasi" : "Tambah Berita & Informasi" }}
                            </h3>
                        </div>
                        <button
                            type="button"
                            @click="showItemModal = false"
                            class="p-1.5 rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-100 cursor-pointer"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="p-5 space-y-4 overflow-y-auto flex-1 min-h-0 text-xs">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="sm:col-span-2 space-y-1">
                                <label class="font-bold text-slate-700 block">Judul *</label>
                                <input
                                    v-model="itemForm.judul"
                                    type="text"
                                    required
                                    maxlength="200"
                                    placeholder="Contoh: Pembaruan Fitur Multi-Menu Work Order"
                                    class="w-full rounded-xl border-slate-200 text-xs focus:border-primary focus:ring-primary"
                                />
                                <p v-if="itemForm.errors.judul" class="text-rose-600 text-[11px]">{{ itemForm.errors.judul }}</p>
                            </div>
                            <div class="space-y-1">
                                <label class="font-bold text-slate-700 block">Kategori *</label>
                                <select
                                    v-model="itemForm.kategori"
                                    class="w-full rounded-xl border-slate-200 text-xs pr-8 focus:border-primary focus:ring-primary"
                                >
                                    <option v-for="kat in kategoriOptions" :key="kat" :value="kat">
                                        {{ kat }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div class="space-y-1">
                            <label class="font-bold text-slate-700 block">Ringkasan Singkat (Opsional)</label>
                            <input
                                v-model="itemForm.ringkasan"
                                type="text"
                                maxlength="500"
                                placeholder="Ringkasan singkat yang disorot di bagian atas modal"
                                class="w-full rounded-xl border-slate-200 text-xs focus:border-primary focus:ring-primary"
                            />
                        </div>

                        <div class="space-y-1">
                            <label class="font-bold text-slate-700 block">Isi Berita / Informasi *</label>
                            <textarea
                                v-model="itemForm.konten"
                                required
                                rows="5"
                                maxlength="10000"
                                placeholder="Tulis detail informasi yang akan ditampilkan kepada pengguna di tampilan awal..."
                                class="w-full rounded-xl border-slate-200 text-xs focus:border-primary focus:ring-primary"
                            ></textarea>
                            <p v-if="itemForm.errors.konten" class="text-rose-600 text-[11px]">{{ itemForm.errors.konten }}</p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1">
                                <label class="font-bold text-slate-700 block">Label Tombol Tautan (Opsional)</label>
                                <input
                                    v-model="itemForm.tautan_label"
                                    type="text"
                                    maxlength="100"
                                    placeholder="Contoh: Baca Panduan Lengkap"
                                    class="w-full rounded-xl border-slate-200 text-xs focus:border-primary focus:ring-primary"
                                />
                            </div>
                            <div class="space-y-1">
                                <label class="font-bold text-slate-700 block">URL Tautan (Opsional)</label>
                                <input
                                    v-model="itemForm.tautan_url"
                                    type="url"
                                    maxlength="500"
                                    placeholder="https://contoh.com/informasi"
                                    class="w-full rounded-xl border-slate-200 text-xs focus:border-primary focus:ring-primary"
                                />
                                <p v-if="itemForm.errors.tautan_url" class="text-rose-600 text-[11px]">{{ itemForm.errors.tautan_url }}</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/60 space-y-2">
                                <span class="font-bold text-slate-800 block">Mulai Tayang</span>
                                <div class="grid grid-cols-2 gap-2">
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-semibold text-slate-600 block">Tanggal</label>
                                        <input
                                            v-model="itemForm.tanggal_mulai"
                                            type="date"
                                            class="w-full rounded-lg border-slate-200 bg-white text-xs focus:border-primary focus:ring-primary"
                                        />
                                    </div>
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-semibold text-slate-600 block">Waktu (WITA)</label>
                                        <input
                                            v-model="itemForm.waktu_mulai"
                                            type="time"
                                            class="w-full rounded-lg border-slate-200 bg-white text-xs focus:border-primary focus:ring-primary"
                                        />
                                        <p v-if="itemForm.errors.waktu_mulai" class="text-rose-600 text-[11px]">{{ itemForm.errors.waktu_mulai }}</p>
                                    </div>
                                </div>
                            </div>

                            <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/60 space-y-2">
                                <span class="font-bold text-slate-800 block">Selesai Tayang</span>
                                <div class="grid grid-cols-2 gap-2">
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-semibold text-slate-600 block">Tanggal</label>
                                        <input
                                            v-model="itemForm.tanggal_selesai"
                                            type="date"
                                            class="w-full rounded-lg border-slate-200 bg-white text-xs focus:border-primary focus:ring-primary"
                                        />
                                        <p v-if="itemForm.errors.tanggal_selesai" class="text-rose-600 text-[11px]">{{ itemForm.errors.tanggal_selesai }}</p>
                                    </div>
                                    <div class="space-y-1">
                                        <label class="text-[11px] font-semibold text-slate-600 block">Waktu (WITA)</label>
                                        <input
                                            v-model="itemForm.waktu_selesai"
                                            type="time"
                                            class="w-full rounded-lg border-slate-200 bg-white text-xs focus:border-primary focus:ring-primary"
                                        />
                                        <p v-if="itemForm.errors.waktu_selesai" class="text-rose-600 text-[11px]">{{ itemForm.errors.waktu_selesai }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-center pt-1">
                            <div class="space-y-1">
                                <label class="font-bold text-slate-700 block">Urutan Tampil *</label>
                                <input
                                    v-model.number="itemForm.urutan"
                                    type="number"
                                    required
                                    min="1"
                                    max="9999"
                                    class="w-full rounded-xl border-slate-200 text-xs focus:border-primary focus:ring-primary"
                                />
                                <p v-if="itemForm.errors.urutan" class="text-rose-600 text-[11px]">{{ itemForm.errors.urutan }}</p>
                            </div>
                            <label class="inline-flex items-center gap-2 cursor-pointer sm:pt-5">
                                <input
                                    type="checkbox"
                                    v-model="itemForm.is_active"
                                    class="rounded border-slate-300 text-primary focus:ring-primary"
                                />
                                <span class="font-bold text-slate-800">Aktifkan (Tayang)</span>
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer sm:pt-5">
                                <input
                                    type="checkbox"
                                    v-model="itemForm.is_pinned"
                                    class="rounded border-slate-300 text-primary focus:ring-primary"
                                />
                                <span class="font-bold text-slate-800">Sematkan di Urutan Pertama</span>
                            </label>
                        </div>
                    </div>

                    <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2 shrink-0">
                        <button
                            type="button"
                            @click="showItemModal = false"
                            class="px-4 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="itemForm.processing"
                            class="px-4 py-2 rounded-lg bg-primary hover:bg-primary/90 disabled:opacity-50 text-white text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer"
                        >
                            <Save class="h-3.5 w-3.5" />
                            <span>{{ editingItemId ? "Simpan Perubahan" : "Simpan" }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </Teleport>

        <!-- Modal Konfirmasi Hapus -->
        <Teleport to="body">
            <div
                v-if="showDeleteModal && itemToDelete"
                role="dialog"
                aria-modal="true"
                aria-labelledby="delete-berita-modal-title"
                @keydown.esc="!isDeleting && (showDeleteModal = false)"
                @click.self="!isDeleting && (showDeleteModal = false)"
                class="fixed inset-0 z-[99999] bg-slate-950/60 backdrop-blur-[2px] flex items-center justify-center p-3 sm:p-5 overflow-y-auto"
            >
                <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-md overflow-hidden my-auto">
                    <div class="px-5 py-4 border-b border-slate-200/80 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="h-10 w-10 rounded-xl bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center shrink-0">
                                <Trash2 class="h-5 w-5" />
                            </div>
                            <h3 id="delete-berita-modal-title" class="text-sm sm:text-base font-bold text-slate-900">
                                Konfirmasi Hapus
                            </h3>
                        </div>
                        <button
                            type="button"
                            :disabled="isDeleting"
                            @click="showDeleteModal = false"
                            class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer disabled:opacity-50"
                        >
                            <X class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="p-5 space-y-2 text-xs sm:text-sm text-slate-600">
                        <p>Apakah Anda yakin ingin menghapus berita &amp; informasi berikut?</p>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-slate-900 font-bold text-xs">
                            {{ itemToDelete.judul }}
                        </div>
                        <p class="text-[11px] text-rose-600">
                            Tindakan ini tidak dapat dibatalkan.
                        </p>
                    </div>

                    <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200/80 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            :disabled="isDeleting"
                            @click="showDeleteModal = false"
                            class="px-4 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-xs font-semibold cursor-pointer disabled:opacity-50"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            :disabled="isDeleting"
                            @click="confirmDeleteItem"
                            class="px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 disabled:opacity-50 text-white text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                            <span>{{ isDeleting ? "Menghapus..." : "Hapus" }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Pratinjau Modal -->
        <LandingBeritaModal
            :show="showPreviewModal"
            :modal-title="settingsForm.modal_title || 'Informasi & Berita Terkini'"
            :items="previewItemsForModal"
            @close="showPreviewModal = false"
        />
    </AppLayout>
</template>
