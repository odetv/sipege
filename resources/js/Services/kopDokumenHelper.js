import { getPlaceholderLogoSvgDataUrl, getResolvedLogoUrl } from "@/Services/unitLogoResolver";
/**
 * Service & Helper Terpusat untuk Kop Dokumen Kedinasan SPPG (Universal Letterhead)
 * Digunakan oleh seluruh modul aplikasi (Aset Digital, Work Order, PO, Laporan, dsb)
 */

export const STORAGE_KEY_KOP = 'sipege_active_kop_dokumen';

export function syncKopConfigForUnit(unitSppg = null) {
    if (typeof window === 'undefined') return;
    if (!unitSppg || !unitSppg.id) {
        window.__SIPEGE_UNIT_ID__ = null;
        window.__SIPEGE_UNIT__ = null;
        window.__KOP_CONFIG__ = null;
        try {
            localStorage.removeItem(STORAGE_KEY_KOP);
        } catch (e) {
            // ignore
        }
        return;
    }

    window.__SIPEGE_UNIT_ID__ = unitSppg.id;
    window.__SIPEGE_UNIT__ = unitSppg;
    const conf = getDefaultKopConfig(unitSppg);
    conf.unit_id = unitSppg.id;
    saveKopConfigToLocal(conf);
}

/**
 * Konfigurasi Default Kop Dokumen Resmi SPPG
 */
export function getDefaultKopConfig(unitSppg = null) {
    const setting = unitSppg?.setting_kop_dokumen || unitSppg?.settingKopDokumen || null;
    const nama1 = setting?.nama_instansi_1
        || (unitSppg?.nama ? String(unitSppg.nama).toUpperCase() : '');
    const nama2 = setting?.nama_instansi_2
        || (unitSppg?.nama_yayasan ? String(unitSppg.nama_yayasan).toUpperCase() : '');
    const alamat = setting?.alamat_lengkap
        || unitSppg?.alamat_lengkap
        || '';
    const email = setting?.email
        || unitSppg?.email
        || '';
    const telepon = setting?.telepon || unitSppg?.telepon || '';
    const whatsapp = setting?.whatsapp || unitSppg?.whatsapp || '';
    const website = setting?.website || unitSppg?.website || '';
    const logoKiri = getResolvedLogoUrl('kop_kiri');
    const logoKanan = getResolvedLogoUrl('kop_kanan');

    return {
        unit_id: unitSppg?.id || setting?.unit_sppg_id || null,
        nama_instansi_1: nama1,
        nama_instansi_2: nama2,
        nama_unit: unitSppg?.nama || setting?.nama_unit || '',
        kode_unit: unitSppg?.kode_sppg || setting?.kode_unit || '',
        id_sppg: unitSppg?.id_sppg || setting?.id_sppg || '',
        alamat_lengkap: alamat,
        desa_kelurahan: unitSppg?.desa_kelurahan || setting?.desa_kelurahan || '',
        kecamatan: unitSppg?.kecamatan || setting?.kecamatan || '',
        kabupaten: unitSppg?.kabupaten || setting?.kabupaten || '',
        provinsi: unitSppg?.provinsi || setting?.provinsi || '',
        kode_pos: unitSppg?.kode_pos || setting?.kode_pos || '',
        telepon: telepon,
        whatsapp: whatsapp,
        email: email,
        website: website,
        logo_kiri_url: logoKiri,
        logo_kanan_url: logoKanan,
        layout_logo: setting?.layout_logo || 'dual', // 'dual' | 'kiri' | 'tengah'
        gaya_garis: setting?.gaya_garis || 'ganda_kedinasan', // 'ganda_kedinasan' | 'tunggal_tebal' | 'modern_aksen' | 'minimalis'
        template_style: setting?.template_style || 'klasik_formal', // 'klasik_formal' (Times New Roman) | 'kedinasan_resmi' (Arial) | 'modern_sppg'
        is_aktif: true,
    };
}

/**
 * Mengambil Konfigurasi Kop Dokumen yang Aktif
 * Memprioritaskan data dari initialServerConfig, window.__KOP_CONFIG__, props server, atau localStorage
 */
export function getActiveKopConfig(initialServerConfig = null) {
    const activeUnitId = typeof window !== 'undefined' ? (window.__SIPEGE_UNIT_ID__ ?? null) : null;

    if (initialServerConfig && typeof initialServerConfig === 'object') {
        if (initialServerConfig.nama_instansi_1) {
            const conf = {
                ...initialServerConfig,
                unit_id: initialServerConfig.unit_id || initialServerConfig.unit_sppg_id || activeUnitId,
            };
            saveKopConfigToLocal(conf);
            return conf;
        }
        if (initialServerConfig.nama || initialServerConfig.nama_yayasan || initialServerConfig.email || initialServerConfig.setting_kop_dokumen || initialServerConfig.settingKopDokumen) {
            const conf = getDefaultKopConfig(initialServerConfig);
            saveKopConfigToLocal(conf);
            return conf;
        }
    }

    if (typeof window !== 'undefined') {
        if (window.__KOP_CONFIG__ && (!activeUnitId || !window.__KOP_CONFIG__.unit_id || window.__KOP_CONFIG__.unit_id === activeUnitId)) {
            return window.__KOP_CONFIG__;
        }
        if (window.__SIPEGE_UNIT__) {
            const conf = getDefaultKopConfig(window.__SIPEGE_UNIT__);
            saveKopConfigToLocal(conf);
            return conf;
        }
        try {
            const raw = localStorage.getItem(STORAGE_KEY_KOP);
            if (raw) {
                const parsed = JSON.parse(raw);
                const matchesUnit = !activeUnitId || !parsed?.unit_id || parsed.unit_id === activeUnitId;
                if (parsed && matchesUnit && (parsed.nama_instansi_1 || parsed.nama_unit)) {
                    window.__KOP_CONFIG__ = parsed;
                    return parsed;
                }
            }
        } catch (e) {
            console.warn('Gagal membaca kop config dari localStorage:', e);
        }
    }

    return getDefaultKopConfig();
}

/**
 * Simpan konfigurasi kop ke localStorage untuk akses cepat lintas halaman
 */
export function saveKopConfigToLocal(config) {
    if (typeof window !== 'undefined') {
        window.__KOP_CONFIG__ = config;
        try {
            localStorage.setItem(STORAGE_KEY_KOP, JSON.stringify(config));
        } catch (e) {
            console.warn('Gagal menyimpan kop config ke localStorage:', e);
        }
    }
}

/**
 * Generate CSS Style untuk Garis Pembatas Kop Dokumen
 */
export function getKopBorderStyle(gayaGaris = 'ganda_kedinasan', isForWord = false) {
    switch (gayaGaris) {
        case 'ganda_kedinasan':
            return 'border-top: 3px solid #000; border-bottom: 1px solid #000; height: 2px; margin-top: 6px; margin-bottom: 14px;';
        case 'tunggal_tebal':
            return 'border-bottom: 2.5px solid #0f172a; margin-top: 6px; margin-bottom: 14px;';
        case 'modern_aksen':
            return 'border-bottom: 3.5px solid #0f766e; margin-top: 6px; margin-bottom: 14px;';
        case 'minimalis':
            return 'border-bottom: 1px solid #94a3b8; margin-top: 6px; margin-bottom: 14px;';
        default:
            return 'border-top: 3px solid #000; border-bottom: 1px solid #000; height: 2px; margin-top: 6px; margin-bottom: 14px;';
    }
}

/**
 * Menghasilkan HTML Lengkap Kop Dokumen Resmi
 * Mendukung mode 'print', 'word', 'preview'
 * DENGAN JAMINAN TULISAN TIDAK TER-WRAP (SINGLE LINE CLEAN)
 */
function escapeKopHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function isSafeLogoSrc(url) {
    if (typeof url !== 'string') return false;
    const trimmed = url.trim();
    if (!trimmed || /[\s"'<>]/.test(trimmed)) return false;
    return (
        /^data:image\/(png|jpeg|jpg|webp|gif);base64,[a-z0-9+/=]+$/i.test(trimmed) ||
        trimmed.startsWith('/files/') ||
        trimmed.startsWith('/aset-digital/') ||
        trimmed.startsWith('/images/logo/') ||
        /^https?:\/\/[^\s"'<>]+$/i.test(trimmed)
    );
}

export function generateKopHtml(customConfig = null, options = {}) {
    const config = customConfig || getActiveKopConfig();
    const {
        mode = 'print', // 'print' | 'word' | 'preview'
        isForWord = false,
        showBorder = true,
        logoKiriSize = 75,
        logoKananSize = 75,
        compact = false,
    } = options;

    const instansi1 = escapeKopHtml((config.nama_instansi_1 || config.nama_unit || 'SATUAN PELAYANAN PEMENUHAN GIZI (SPPG)').toUpperCase());
    const instansi2 = escapeKopHtml((config.nama_instansi_2 || '').toUpperCase());
    const namaUnit = escapeKopHtml((config.nama_unit || '').toUpperCase());
    const alamat = escapeKopHtml(config.alamat_lengkap || '');

    // Cek apakah nama unit perlu ditampilkan sebagai baris tambahan
    const showUnitLine = Boolean(
        namaUnit &&
        namaUnit !== instansi1 &&
        namaUnit !== instansi2 &&
        !instansi1.includes(namaUnit)
    );

    // Format kontak baris 4 (E-mail dan kontak lain jika diisi)
    const contactParts = [];
    if (config.telepon) contactParts.push(`Telp: ${escapeKopHtml(config.telepon)}`);
    if (config.whatsapp) contactParts.push(`WA: ${escapeKopHtml(config.whatsapp)}`);
    if (config.email) contactParts.push(`E-mail: ${escapeKopHtml(config.email)}`);
    if (config.website) contactParts.push(`Web: ${escapeKopHtml(config.website)}`);

    const kontakStr = contactParts.length > 0 ? contactParts.join(' | ') : (config.email ? `E-mail: ${escapeKopHtml(config.email)}` : '');

    const resolvedKiri = getResolvedLogoUrl('kop_kiri');
    const resolvedKanan = getResolvedLogoUrl('kop_kanan');
    const logoKiriUrl = escapeKopHtml(isSafeLogoSrc(resolvedKiri) ? resolvedKiri : getPlaceholderLogoSvgDataUrl('kop_kiri'));
    const logoKananUrl = escapeKopHtml(isSafeLogoSrc(resolvedKanan) ? resolvedKanan : getPlaceholderLogoSvgDataUrl('kop_kanan'));
    const layout = config.layout_logo || 'dual';
    const hasRightLogo = layout === 'dual' && Boolean(logoKananUrl);

    // Tipografi berdasarkan template_style
    const isSans = config.template_style === 'modern_sppg';
    const fontFamily = isSans ? "'Segoe UI', Arial, sans-serif" : "'Times New Roman', Times, serif";

    const titleSize1 = compact ? '12pt' : '14pt';
    const titleSize2 = compact ? '11pt' : '13pt';
    const unitSize = compact ? '10pt' : '11.5pt';
    const addrSize = compact ? '8.5pt' : '10pt';
    const contactSize = compact ? '8.5pt' : '10pt';

    // Double border HTML kompatibel Word & Browser
    let borderHtml = '';
    if (showBorder) {
        if (isForWord || mode === 'word') {
            borderHtml = `
            <table style="width: 100%; border-collapse: collapse; margin-top: 6px; margin-bottom: 12px; border: none;">
                <tr><td style="border-bottom: 3pt solid #000000; padding: 0; height: 1px; font-size: 1pt; line-height: 1pt;">&nbsp;</td></tr>
                <tr><td style="border-bottom: 0.75pt solid #000000; padding: 0; height: 2px; font-size: 1pt; line-height: 1pt;">&nbsp;</td></tr>
            </table>
            `;
        } else {
            borderHtml = `
            <div class="kop-border-line" style="margin-top: 8px; margin-bottom: 14px; width: 100%;">
                <div style="border-bottom: 3px solid #000000; height: 1px; line-height: 1px; font-size: 1px;">&nbsp;</div>
                <div style="border-bottom: 1px solid #000000; height: 2px; line-height: 1px; font-size: 1px; margin-top: 2px;">&nbsp;</div>
            </div>
            `;
        }
    }

    return `
    <div class="kop-surat-wrapper" style="width: 100%; font-family: ${fontFamily}; color: #000000;">
        <table style="width: 100%; border-collapse: collapse; border: none; margin-bottom: 2px;">
            <tr style="border: none;">
                <td style="width: ${logoKiriSize + 10}px; text-align: center; vertical-align: middle; border: none; padding: 0;">
                    <img src="${logoKiriUrl}" style="max-height: ${logoKiriSize}px; max-width: ${logoKiriSize}px; height: auto; width: auto; object-fit: contain;" alt="Logo BGN" />
                </td>
                <td style="text-align: center; vertical-align: middle; border: none; padding: 0 10px; white-space: nowrap;">
                    <div style="font-size: ${titleSize1}; font-weight: bold; letter-spacing: 0.5px; line-height: 1.25; text-transform: uppercase; margin: 0; color: #000000; white-space: nowrap;">
                        ${instansi1}
                    </div>
                    <div style="font-size: ${titleSize2}; font-weight: bold; letter-spacing: 0.5px; line-height: 1.25; text-transform: uppercase; margin-top: 3px; color: #000000; white-space: nowrap;">
                        ${instansi2}
                    </div>
                    ${showUnitLine ? `
                    <div style="font-size: ${unitSize}; font-weight: bold; letter-spacing: 0.5px; line-height: 1.25; text-transform: uppercase; margin-top: 2px; color: #000000; white-space: nowrap;">
                        ${namaUnit}
                    </div>
                    ` : ''}
                    ${alamat ? `<div style="font-size: ${addrSize}; margin-top: 4px; line-height: 1.35; color: #000000; white-space: nowrap;">${alamat}</div>` : ''}
                    ${kontakStr ? `<div style="font-size: ${contactSize}; margin-top: 2px; line-height: 1.35; color: #000000; white-space: nowrap;">${kontakStr}</div>` : ''}
                </td>
                ${hasRightLogo ? `
                <td style="width: ${logoKananSize + 10}px; text-align: center; vertical-align: middle; border: none; padding: 0;">
                    <img src="${logoKananUrl}" style="max-height: ${logoKananSize}px; max-width: ${logoKananSize}px; height: auto; width: auto; object-fit: contain;" alt="Logo SPPG" />
                </td>
                ` : `
                <td style="width: ${layout === 'dual' ? (logoKiriSize + 10) + 'px' : '10px'}; border: none; padding: 0;"></td>
                `}
            </tr>
        </table>
        ${borderHtml}
    </div>
    `;
}
