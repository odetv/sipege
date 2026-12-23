import { onBeforeUnmount, ref } from "vue";

/**
 * Composable untuk memeriksa ketersediaan NIK 16 digit secara realtime ke server.
 * Membatalkan request sebelumnya (AbortController) dan melakukan debounce agar tidak membebani server.
 */
export function useNikChecker({ getIgnoreUserId, onDuplicate, onAvailable } = {}) {
    const nikCheckStatus = ref("idle"); // 'idle' | 'checking' | 'available' | 'taken' | 'error'
    const nikCheckMessage = ref("");

    let debounceTimer = null;
    let activeController = null;

    function resetNikCheck() {
        if (debounceTimer) {
            clearTimeout(debounceTimer);
            debounceTimer = null;
        }
        if (activeController) {
            activeController.abort();
            activeController = null;
        }
        nikCheckStatus.value = "idle";
        nikCheckMessage.value = "";
    }

    function checkNikRealtime(rawValue) {
        const nik = String(rawValue || "").replace(/\D/g, "");

        if (debounceTimer) {
            clearTimeout(debounceTimer);
            debounceTimer = null;
        }
        if (activeController) {
            activeController.abort();
            activeController = null;
        }

        if (!/^\d{16}$/.test(nik)) {
            nikCheckStatus.value = "idle";
            nikCheckMessage.value = "";
            return;
        }

        nikCheckStatus.value = "checking";
        nikCheckMessage.value = "Memeriksa ketersediaan NIK...";

        debounceTimer = setTimeout(async () => {
            const controller = new AbortController();
            activeController = controller;

            try {
                const payload = { nik };
                const ignoreId = typeof getIgnoreUserId === "function" ? getIgnoreUserId() : null;
                if (ignoreId) {
                    payload.ignore_user_id = Number(ignoreId);
                }

                const response = await window.axios.post("/profil/cek-nik", payload, {
                    signal: controller.signal,
                });

                if (activeController !== controller) return;

                if (response?.data?.available === false) {
                    const msg = response.data?.message || "NIK ini sudah terdaftar pada akun lain.";
                    nikCheckStatus.value = "taken";
                    nikCheckMessage.value = msg;
                    if (typeof onDuplicate === "function") onDuplicate(msg);
                } else {
                    const msg = response?.data?.message || "NIK tersedia dan dapat digunakan.";
                    nikCheckStatus.value = "available";
                    nikCheckMessage.value = msg;
                    if (typeof onAvailable === "function") onAvailable(msg);
                }
            } catch (err) {
                if (controller.signal.aborted || err?.code === "ERR_CANCELED") {
                    return;
                }
                const serverNikMsg = err?.response?.data?.errors?.nik?.[0];
                if (serverNikMsg) {
                    nikCheckStatus.value = "taken";
                    nikCheckMessage.value = serverNikMsg;
                    if (typeof onDuplicate === "function") onDuplicate(serverNikMsg);
                } else {
                    nikCheckStatus.value = "error";
                    nikCheckMessage.value = "";
                }
            } finally {
                if (activeController === controller) {
                    activeController = null;
                }
            }
        }, 280);
    }

    onBeforeUnmount(() => {
        resetNikCheck();
    });

    return {
        nikCheckStatus,
        nikCheckMessage,
        checkNikRealtime,
        resetNikCheck,
    };
}
