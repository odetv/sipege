import { clsx } from "clsx";
import { twMerge } from "tailwind-merge";

export function cn(...inputs) {
    return twMerge(clsx(inputs));
}

export const WITA_TIMEZONE = "Asia/Makassar";

/**
 * Format tanggal ke standar Bahasa Indonesia lengkap dengan nama hari.
 * Contoh hasil: "Selasa, 18 Februari 2026"
 *
 * @param {string|number|Date} dateValue
 * @param {string} fallback
 * @returns {string}
 */
export function formatTanggalIndo(dateValue, fallback = "-") {
    if (!dateValue) return fallback;
    const date = new Date(dateValue);
    if (isNaN(date.getTime())) return String(dateValue);

    return date.toLocaleDateString("id-ID", {
        timeZone: WITA_TIMEZONE,
        weekday: "long",
        day: "numeric",
        month: "long",
        year: "numeric",
    });
}

/**
 * Format waktu ke standar WITA (24 jam dengan pemisah titik dua).
 * Contoh hasil: "14:30:45 WITA" atau "14:30 WITA"
 *
 * @param {string|number|Date} dateValue
 * @param {{ includeSeconds?: boolean, fallback?: string }} options
 * @returns {string}
 */
export function formatWaktuWita(dateValue, { includeSeconds = true, fallback = "-" } = {}) {
    if (!dateValue) return fallback;
    const date = new Date(dateValue);
    if (isNaN(date.getTime())) return String(dateValue);

    const timeOptions = {
        timeZone: WITA_TIMEZONE,
        hour12: false,
        hour: "2-digit",
        minute: "2-digit",
    };
    if (includeSeconds) {
        timeOptions.second = "2-digit";
    }

    const timeStr = date.toLocaleTimeString("id-ID", timeOptions).replace(/\./g, ":");
    return `${timeStr} WITA`;
}

/**
 * Format tanggal dan waktu ringkas Indonesia dengan zona waktu WITA.
 * Contoh hasil: "23 Des 2026, 14:30 WITA"
 *
 * @param {string|number|Date} dateValue
 * @param {string} fallback
 * @returns {string}
 */
export function formatTanggalWaktuRingkasWita(dateValue, fallback = "-") {
    if (!dateValue) return fallback;
    const date = new Date(dateValue);
    if (isNaN(date.getTime())) return String(dateValue);

    const formattedDate = date.toLocaleDateString("id-ID", {
        timeZone: WITA_TIMEZONE,
        day: "2-digit",
        month: "short",
        year: "numeric",
    });
    const formattedTime = formatWaktuWita(date, { includeSeconds: false, fallback });

    return `${formattedDate}, ${formattedTime}`;
}

/**
 * Format tanggal dan waktu ke standar Bahasa Indonesia lengkap dengan zona waktu WITA.
 * Contoh hasil: "Sabtu, 22 Agustus 2026, 14:30:45 WITA"
 *
 * @param {string|number|Date} dateValue
 * @param {string} fallback
 * @returns {string}
 */
export function formatTanggalWaktuIndo(dateValue, fallback = "-") {
    if (!dateValue) return fallback;
    const date = new Date(dateValue);
    if (isNaN(date.getTime())) return String(dateValue);

    const formattedDate = date.toLocaleDateString("id-ID", {
        timeZone: WITA_TIMEZONE,
        weekday: "long",
        day: "numeric",
        month: "long",
        year: "numeric",
    });

    const formattedTime = formatWaktuWita(date, { includeSeconds: true, fallback });

    return `${formattedDate}, ${formattedTime}`;
}
