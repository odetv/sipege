<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick } from "vue";
import L from "leaflet";
import "leaflet/dist/leaflet.css";
import { Building2, LocateFixed, MapPin, Maximize2, Minimize2, User } from "lucide-vue-next";

const props = defineProps({
    units: {
        type: Array,
        default: () => [],
    },
});

const mapEl = ref(null);
const mapSectionRef = ref(null);
const isFullscreen = ref(false);
const showUnitMarkers = ref(true);
const showKepalaMarkers = ref(true);
const showConnectorLines = ref(true);

let mapInstance = null;
let unitLayerGroup = null;
let kepalaLayerGroup = null;
let lineLayerGroup = null;
let resizeObserver = null;

function isValidCoord(lat, lng) {
    const la = Number(lat);
    const ln = Number(lng);
    return (
        lat !== null &&
        lat !== "" &&
        lng !== null &&
        lng !== "" &&
        Number.isFinite(la) &&
        Number.isFinite(ln) &&
        la >= -90 &&
        la <= 90 &&
        ln >= -180 &&
        ln <= 180 &&
        !(la === 0 && ln === 0)
    );
}

function escapeHtml(val) {
    return String(val ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#39;");
}

function calcDistanceKm(lat1, lon1, lat2, lon2) {
    const R = 6371;
    const dLat = ((lat2 - lat1) * Math.PI) / 180;
    const dLon = ((lon2 - lon1) * Math.PI) / 180;
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos((lat1 * Math.PI) / 180) *
            Math.cos((lat2 * Math.PI) / 180) *
            Math.sin(dLon / 2) *
            Math.sin(dLon / 2);
    return R * (2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)));
}

const mappedStats = computed(() => {
    let unitCount = 0;
    let kepalaCount = 0;
    for (const u of props.units) {
        if (isValidCoord(u.latitude, u.longitude)) unitCount++;
        if (u.user && isValidCoord(u.user.latitude_domisili, u.user.longitude_domisili)) {
            kepalaCount++;
        }
    }
    return {
        total: props.units.length,
        unitCount,
        kepalaCount,
    };
});

function createPinIcon(bgHex, labelChar) {
    return L.divIcon({
        className: "sipege-map-pin",
        html: `<div style="width:28px;height:28px;border-radius:8px;background:${bgHex};border:2px solid #ffffff;box-shadow:0 2px 6px rgba(15,23,42,0.28);display:flex;align-items:center;justify-content:center;color:#ffffff;font-weight:700;font-size:11px;font-family:system-ui,sans-serif;">${labelChar}</div>`,
        iconSize: [28, 28],
        iconAnchor: [14, 14],
        popupAnchor: [0, -14],
    });
}

function fitAllMarkers() {
    if (!mapInstance) return;
    const points = [];
    for (const u of props.units) {
        if (showUnitMarkers.value && isValidCoord(u.latitude, u.longitude)) {
            points.push([Number(u.latitude), Number(u.longitude)]);
        }
        if (
            showKepalaMarkers.value &&
            u.user &&
            isValidCoord(u.user.latitude_domisili, u.user.longitude_domisili)
        ) {
            points.push([Number(u.user.latitude_domisili), Number(u.user.longitude_domisili)]);
        }
    }

    if (points.length === 0) {
        mapInstance.setView([-2.5, 118.0], 5);
        return;
    }

    if (points.length === 1) {
        mapInstance.setView(points[0], 13);
        return;
    }

    const bounds = L.latLngBounds(points);
    mapInstance.fitBounds(bounds, { padding: [56, 56], maxZoom: 14 });
}

function toggleFullscreen() {
    const el = mapSectionRef.value;
    if (!el) return;
    if (!document.fullscreenElement) {
        el.requestFullscreen?.().catch(() => {});
    } else {
        document.exitFullscreen?.().catch(() => {});
    }
}

function handleFullscreenChange() {
    isFullscreen.value = Boolean(document.fullscreenElement && document.fullscreenElement === mapSectionRef.value);
    nextTick(() => {
        setTimeout(() => mapInstance?.invalidateSize(), 100);
        setTimeout(() => mapInstance?.invalidateSize(), 300);
    });
}

function renderMarkers(shouldFit = false) {
    if (!mapInstance || !unitLayerGroup || !kepalaLayerGroup || !lineLayerGroup) return;

    unitLayerGroup.clearLayers();
    kepalaLayerGroup.clearLayers();
    lineLayerGroup.clearLayers();

    for (const u of props.units) {
        const hasUnitCoord = isValidCoord(u.latitude, u.longitude);
        const hasKepalaCoord =
            u.user && isValidCoord(u.user.latitude_domisili, u.user.longitude_domisili);

        const unitStatus = String(u.status || "Belum Operasional");
        const isOperasional = unitStatus === "Operasional";
        const unitPinColor = isOperasional ? "#2563EB" : "#D97706";
        const kepalaPinColor = "#047857";

        const distText =
            hasUnitCoord && hasKepalaCoord
                ? `${calcDistanceKm(
                      Number(u.latitude),
                      Number(u.longitude),
                      Number(u.user.latitude_domisili),
                      Number(u.user.longitude_domisili),
                  ).toFixed(2)} km dari Unit SPPG`
                : null;

        if (showConnectorLines.value && hasUnitCoord && hasKepalaCoord) {
            const line = L.polyline(
                [
                    [Number(u.latitude), Number(u.longitude)],
                    [Number(u.user.latitude_domisili), Number(u.user.longitude_domisili)],
                ],
                {
                    color: "#64748B",
                    weight: 2,
                    opacity: 0.75,
                    dashArray: "5, 6",
                },
            );
            lineLayerGroup.addLayer(line);
        }

        if (showUnitMarkers.value && hasUnitCoord) {
            const wilayah = [u.kabupaten, u.provinsi].filter(Boolean).join(", ") || "-";
            const detailUrl = u.uuid
                ? typeof route === "function"
                    ? route("admin.sppg.show", u.uuid)
                    : `/admin/kelola-sppg/${encodeURIComponent(u.uuid)}`
                : "";
            const popupHtml = `
                <div style="min-width:210px;font-family:system-ui,sans-serif;font-size:12px;line-height:1.45;color:#0f172a;">
                    <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:${unitPinColor};margin-bottom:2px;">Unit SPPG</div>
                    <div style="font-weight:700;font-size:13px;margin-bottom:4px;">${escapeHtml(u.nama)}</div>
                    <div style="font-size:11px;color:#475569;margin-bottom:6px;">
                        ID: <strong style="font-family:monospace;color:#0f172a;">${escapeHtml(u.id_sppg || u.kode_sppg || "-")}</strong>
                        &bull; Status: <strong>${escapeHtml(unitStatus)}</strong>
                    </div>
                    <div style="font-size:11px;color:#334155;margin-bottom:4px;">Wilayah: ${escapeHtml(wilayah)}</div>
                    <div style="font-size:11px;color:#334155;margin-bottom:4px;">Kepala SPPG: <strong>${escapeHtml(u.user?.nama || "Belum ditetapkan")}</strong></div>
                    <div style="font-size:11px;color:#475569;">${Number(u.petugas_count || 0)} petugas &bull; ${Number(u.kpm_count || 0)} KPM</div>
                    ${detailUrl ? `<div style="margin-top:8px;"><a href="${detailUrl}" style="color:#2563eb;font-weight:600;text-decoration:underline;font-size:11px;">Kelola Unit SPPG</a></div>` : ""}
                </div>
            `;
            const marker = L.marker([Number(u.latitude), Number(u.longitude)], {
                icon: createPinIcon(unitPinColor, "S"),
            }).bindPopup(popupHtml);
            unitLayerGroup.addLayer(marker);
        }

        if (showKepalaMarkers.value && hasKepalaCoord) {
            const domisili =
                [u.user.kabupaten_domisili, u.user.provinsi_domisili].filter(Boolean).join(", ") ||
                "-";
            const popupHtml = `
                <div style="min-width:210px;font-family:system-ui,sans-serif;font-size:12px;line-height:1.45;color:#0f172a;">
                    <div style="font-size:10px;font-weight:700;text-transform:uppercase;color:${kepalaPinColor};margin-bottom:2px;">Kepala SPPG</div>
                    <div style="font-weight:700;font-size:13px;margin-bottom:2px;">${escapeHtml(u.user.nama)}</div>
                    <div style="font-size:11px;color:#475569;margin-bottom:6px;">${escapeHtml(u.user.email || "-")}</div>
                    <div style="font-size:11px;color:#334155;margin-bottom:4px;">Unit: <strong>${escapeHtml(u.nama)}</strong></div>
                    <div style="font-size:11px;color:#334155;">Domisili: ${escapeHtml(domisili)}</div>
                    ${distText ? `<div style="font-size:11px;color:#047857;font-weight:600;margin-top:4px;">Jarak: ${escapeHtml(distText)}</div>` : ""}
                </div>
            `;
            const marker = L.marker(
                [Number(u.user.latitude_domisili), Number(u.user.longitude_domisili)],
                {
                    icon: createPinIcon(kepalaPinColor, "K"),
                },
            ).bindPopup(popupHtml);
            kepalaLayerGroup.addLayer(marker);
        }
    }

    if (shouldFit) {
        fitAllMarkers();
    }
}

onMounted(() => {
    if (!mapEl.value) return;

    mapInstance = L.map(mapEl.value, {
        center: [-2.5, 118.0],
        zoom: 5,
        scrollWheelZoom: true,
        dragging: true,
        touchZoom: true,
        doubleClickZoom: true,
        boxZoom: true,
        keyboard: true,
        zoomControl: true,
    });

    L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
        attribution: "&copy; OpenStreetMap contributors",
        maxZoom: 19,
    }).addTo(mapInstance);

    lineLayerGroup = L.layerGroup().addTo(mapInstance);
    unitLayerGroup = L.layerGroup().addTo(mapInstance);
    kepalaLayerGroup = L.layerGroup().addTo(mapInstance);

    document.addEventListener("fullscreenchange", handleFullscreenChange);
    if (typeof ResizeObserver !== "undefined" && mapEl.value) {
        resizeObserver = new ResizeObserver(() => {
            mapInstance?.invalidateSize();
        });
        resizeObserver.observe(mapEl.value);
    }

    nextTick(() => {
        mapInstance?.invalidateSize();
        renderMarkers(true);
    });
});

onBeforeUnmount(() => {
    document.removeEventListener("fullscreenchange", handleFullscreenChange);
    if (resizeObserver) {
        resizeObserver.disconnect();
        resizeObserver = null;
    }
    if (mapInstance) {
        mapInstance.remove();
        mapInstance = null;
    }
});

watch(
    () => props.units,
    () => {
        renderMarkers(true);
    },
    { deep: true },
);

watch(
    () => [showUnitMarkers.value, showKepalaMarkers.value, showConnectorLines.value],
    () => {
        renderMarkers(false);
    },
);
</script>

<template>
    <section
        ref="mapSectionRef"
        aria-label="Peta Sebaran Unit SPPG dan Kepala SPPG"
        class="bg-white border border-slate-200 rounded-xl overflow-hidden flex flex-col h-full"
    >
        <div class="px-5 py-4 border-b border-slate-200 flex flex-col xl:flex-row xl:items-center justify-between gap-3 shrink-0">
            <div class="min-w-0">
                <h2 class="text-sm sm:text-base font-bold text-slate-900">
                    Peta Sebaran SPPG &amp; Kepala SPPG
                </h2>
                <p class="text-xs text-slate-600 mt-0.5">
                    {{ mappedStats.unitCount }} titik Unit SPPG dan {{ mappedStats.kepalaCount }} domisili Kepala SPPG (gulir/seret untuk zoom &amp; geser).
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                <button
                    type="button"
                    @click="showUnitMarkers = !showUnitMarkers"
                    :aria-pressed="showUnitMarkers"
                    class="inline-flex items-center gap-1.5 min-h-[34px] px-2.5 py-1 rounded-lg text-xs font-semibold border transition-colors cursor-pointer"
                    :class="showUnitMarkers ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                >
                    <Building2 class="w-3.5 h-3.5" aria-hidden="true" />
                    <span>Unit ({{ mappedStats.unitCount }})</span>
                </button>

                <button
                    type="button"
                    @click="showKepalaMarkers = !showKepalaMarkers"
                    :aria-pressed="showKepalaMarkers"
                    class="inline-flex items-center gap-1.5 min-h-[34px] px-2.5 py-1 rounded-lg text-xs font-semibold border transition-colors cursor-pointer"
                    :class="showKepalaMarkers ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                >
                    <User class="w-3.5 h-3.5" aria-hidden="true" />
                    <span>Kepala ({{ mappedStats.kepalaCount }})</span>
                </button>

                <button
                    type="button"
                    @click="showConnectorLines = !showConnectorLines"
                    :aria-pressed="showConnectorLines"
                    class="inline-flex items-center gap-1.5 min-h-[34px] px-2.5 py-1 rounded-lg text-xs font-semibold border transition-colors cursor-pointer"
                    :class="showConnectorLines ? 'bg-slate-100 text-slate-800 border-slate-300' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                >
                    <span>Garis</span>
                </button>

                <button
                    type="button"
                    @click="fitAllMarkers"
                    class="inline-flex items-center gap-1 min-h-[34px] px-2.5 py-1 rounded-lg text-xs font-semibold border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 transition-colors cursor-pointer"
                    title="Pusatkan peta ke semua titik"
                >
                    <LocateFixed class="w-3.5 h-3.5 text-slate-600" aria-hidden="true" />
                    <span>Pusatkan</span>
                </button>

                <button
                    type="button"
                    @click="toggleFullscreen"
                    class="inline-flex items-center justify-center min-h-[34px] w-[34px] rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 transition-colors cursor-pointer"
                    :title="isFullscreen ? 'Keluar layar penuh' : 'Tampilkan peta layar penuh'"
                    :aria-label="isFullscreen ? 'Keluar layar penuh' : 'Tampilkan peta layar penuh'"
                >
                    <Minimize2 v-if="isFullscreen" class="w-3.5 h-3.5" aria-hidden="true" />
                    <Maximize2 v-else class="w-3.5 h-3.5" aria-hidden="true" />
                </button>
            </div>
        </div>

        <div class="relative w-full flex-1 min-h-[380px] bg-slate-100">
            <div ref="mapEl" class="w-full h-full z-0"></div>

            <div
                v-if="mappedStats.unitCount === 0 && mappedStats.kepalaCount === 0"
                class="absolute inset-0 z-10 flex flex-col items-center justify-center bg-slate-50/90 p-6 text-center pointer-events-none"
            >
                <MapPin class="w-7 h-7 text-slate-500 mb-2" aria-hidden="true" />
                <p class="text-sm font-semibold text-slate-900">
                    Belum ada titik koordinat peta
                </p>
                <p class="text-xs text-slate-600 mt-1 max-w-md">
                    Titik lokasi akan tampil otomatis setelah Unit SPPG dan Kepala SPPG melengkapi koordinat lintang dan bujur pada profil masing-masing.
                </p>
            </div>
        </div>

        <div class="px-5 py-2.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-xs text-slate-700 shrink-0">
            <span class="inline-flex items-center gap-1.5">
                <span class="inline-flex items-center justify-center w-4 h-4 rounded bg-blue-600 text-white text-[9px] font-bold">S</span>
                <span>Unit SPPG Operasional</span>
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="inline-flex items-center justify-center w-4 h-4 rounded bg-amber-600 text-white text-[9px] font-bold">S</span>
                <span>Unit Belum Operasional / Suspend</span>
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="inline-flex items-center justify-center w-4 h-4 rounded bg-emerald-700 text-white text-[9px] font-bold">K</span>
                <span>Domisili Kepala SPPG</span>
            </span>
            <span class="inline-flex items-center gap-1.5">
                <span class="inline-block w-5 border-t-2 border-dashed border-slate-500"></span>
                <span>Relasi Kepala ke Unit SPPG</span>
            </span>
        </div>
    </section>
</template>
