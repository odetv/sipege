import axios from "axios";

export function getSipgnOptionsForKpm(kpm) {
    const kat = String(kpm?.kategori || "").toLowerCase();
    const isPosyandu =
        kpm?.satuan_type === "posyandu" ||
        kat.includes("posyandu") ||
        kat === "pos";

    if (isPosyandu) {
        return [
            {
                id: "t3-pm",
                templateKey: "template-03",
                scope: "posyandu_pm",
                label: "Template 03 — Ibu Hamil, Menyusui & Balita",
            },
            {
                id: "t2-staff",
                templateKey: "template-02",
                scope: "staff",
                label: "Template 02 — Pendukung / Kader (Wajib NIK)",
            },
        ];
    }

    return [
        {
            id: "t1-student",
            templateKey: "template-01",
            scope: "student",
            label: "Template 01 — Peserta Didik (Wajib NISN)",
        },
        {
            id: "t2-student",
            templateKey: "template-02",
            scope: "student",
            label: "Template 02 — Peserta Didik (Berbasis NIK)",
        },
        {
            id: "t2-staff",
            templateKey: "template-02",
            scope: "staff",
            label: "Template 02 — Pendukung (Guru & Tendik)",
        },
    ];
}

export function downloadSipgnExport(exportSipgnUrl) {
    const a = document.createElement("a");
    a.href = exportSipgnUrl;
    a.rel = "noopener";
    document.body.appendChild(a);
    a.click();
    a.remove();
}

export async function checkAndDownloadSipgn(checkUrl, downloadUrl) {
    const { data } = await axios.get(checkUrl);
    if (data?.ok) {
        downloadSipgnExport(downloadUrl);
        return { ok: true };
    }
    return data || { ok: false, message: "Data belum memenuhi syarat template SIPGN." };
}
