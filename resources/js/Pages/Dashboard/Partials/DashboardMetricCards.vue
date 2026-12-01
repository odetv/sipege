<script setup>
import Card from "@/Components/ui/Card.vue";
import CardContent from "@/Components/ui/CardContent.vue";
import Badge from "@/Components/ui/Badge.vue";
import { FileBadge, MapPin, Activity, Shield } from "lucide-vue-next";
import { formatTanggalIndo } from "@/lib/utils";

defineProps({
    user: {
        type: Object,
        required: true,
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    statusVariant: {
        type: String,
        default: "secondary",
    },
});
</script>

<template>
    <!-- Metric Stat Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-6">
        <!-- Metric 1: ID SPPG -->
        <Card
            className="bg-white border-slate-200/80 h-full flex flex-col justify-center shadow-xs"
        >
            <CardContent
                className="p-3.5 sm:p-4.5 h-full flex items-center justify-between gap-2.5"
            >
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-medium text-slate-500">ID SPPG</p>
                    <h3
                        class="text-base sm:text-lg xl:text-xl font-bold font-mono text-primary mt-0.5 truncate"
                        :title="unitSppg?.id_sppg || '-'"
                    >
                        {{ unitSppg?.id_sppg || "-" }}
                    </h3>
                    <p
                        class="text-[11px] text-slate-400 mt-0.5 truncate"
                        :title="unitSppg?.kode_sppg ? `Kode: ${unitSppg.kode_sppg}` : '-'"
                    >
                        Kode: {{ unitSppg?.kode_sppg || "-" }}
                    </p>
                </div>
                <div
                    class="h-9 w-9 sm:h-10 sm:w-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0"
                >
                    <FileBadge class="h-4.5 w-4.5 sm:h-5 sm:w-5" />
                </div>
            </CardContent>
        </Card>

        <!-- Metric 2: Lokasi SPPG -->
        <Card
            className="bg-white border-slate-200/80 h-full flex flex-col justify-center shadow-xs"
        >
            <CardContent
                className="p-3.5 sm:p-4.5 h-full flex items-center justify-between gap-2.5"
            >
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-medium text-slate-500">
                        Lokasi SPPG
                    </p>
                    <h3
                        class="text-sm font-bold text-slate-900 mt-0.5 truncate leading-snug"
                        :title="
                            [
                                unitSppg?.desa_kelurahan,
                                unitSppg?.kecamatan,
                                unitSppg?.kabupaten,
                                unitSppg?.provinsi,
                            ]
                                .filter(Boolean)
                                .join(', ') || '-'
                        "
                    >
                        {{ unitSppg?.desa_kelurahan || unitSppg?.kecamatan || "-" }}
                    </h3>
                    <p
                        class="text-[11px] text-slate-400 mt-0.5 truncate"
                        :title="[unitSppg?.kecamatan, unitSppg?.kabupaten, unitSppg?.provinsi].filter(Boolean).join(', ')"
                    >
                        {{
                            [
                                unitSppg?.kecamatan,
                                unitSppg?.kabupaten,
                            ]
                                .filter(Boolean)
                                .join(', ') || unitSppg?.provinsi || "-"
                        }}
                    </p>
                </div>
                <div
                    class="h-9 w-9 sm:h-10 sm:w-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0"
                >
                    <MapPin class="h-4.5 w-4.5 sm:h-5 sm:w-5" />
                </div>
            </CardContent>
        </Card>

        <!-- Metric 3: Status Operasional -->
        <Card
            className="bg-white border-slate-200/80 h-full flex flex-col justify-center shadow-xs"
        >
            <CardContent
                className="p-3.5 sm:p-4.5 h-full flex items-center justify-between gap-2.5"
            >
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-medium text-slate-500">
                        Status Operasional
                    </p>
                    <div class="mt-1 flex items-center">
                        <Badge
                            :variant="statusVariant"
                            className="text-xs font-bold px-2 py-0.5 max-w-full truncate whitespace-nowrap"
                        >
                            {{ unitSppg?.status || "Belum Operasional" }}
                        </Badge>
                    </div>
                    <p
                        class="text-[11px] text-slate-400 mt-1 truncate"
                        :title="
                            unitSppg?.tanggal_operasional
                                ? `Mulai: ${formatTanggalIndo(
                                      unitSppg.tanggal_operasional,
                                  )}`
                                : '-'
                        "
                    >
                        {{
                            unitSppg?.tanggal_operasional
                                ? `Mulai: ${formatTanggalIndo(
                                      unitSppg.tanggal_operasional,
                                  )}`
                                : "-"
                        }}
                    </p>
                </div>
                <div
                    class="h-9 w-9 sm:h-10 sm:w-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0"
                >
                    <Activity class="h-4.5 w-4.5 sm:h-5 sm:w-5" />
                </div>
            </CardContent>
        </Card>

        <!-- Metric 4: Kepala SPPG -->
        <Card
            className="bg-white border-slate-200/80 h-full flex flex-col justify-center shadow-xs"
        >
            <CardContent
                className="p-3.5 sm:p-4.5 h-full flex items-center justify-between gap-2.5"
            >
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-medium text-slate-500">
                        Kepala SPPG
                    </p>
                    <h3
                        class="text-sm font-bold text-slate-900 mt-0.5 line-clamp-2 leading-tight"
                        :title="user.nama_lengkap || user.nama"
                    >
                        {{ user.nama_lengkap || user.nama }}
                    </h3>
                    <div class="text-[11px] text-slate-400 mt-0.5 leading-tight space-y-0.5">
                        <p class="truncate" :title="`NIK: ${user.nik || '-'}`">
                            <span class="text-slate-400">NIK:</span>
                            <span class="font-mono text-slate-600 ml-1">{{ user.nik || "-" }}</span>
                        </p>
                        <p v-if="user.nip" class="truncate" :title="`NIP: ${user.nip}`">
                            <span class="text-slate-400">NIP:</span>
                            <span class="font-mono text-slate-600 ml-1">{{ user.nip }}</span>
                        </p>
                    </div>
                </div>
                <div
                    class="h-9 w-9 sm:h-10 sm:w-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0"
                >
                    <Shield class="h-4.5 w-4.5 sm:h-5 sm:w-5" />
                </div>
            </CardContent>
        </Card>
    </div>
</template>
