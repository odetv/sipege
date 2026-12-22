<script setup>
import { ref, computed, watch, onMounted, nextTick } from "vue";
import { Head, useForm, usePage } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import axios from "axios";
import {
    Server,
    Database,
    HardDrive,
    Mail,
    KeyRound,
    CheckCircle2,
    AlertCircle,
    Loader2,
    ExternalLink,
    Eye,
    EyeOff,
    ShieldCheck,
    RefreshCw,
    HelpCircle,
    Layers,
    Check,
    Clock,
    Activity,
    Save,
    Sliders,
    FolderKanban,
    FileCheck,
    Send,
    Terminal,
    Info,
    ArrowUpRight,
    Flame,
    Radio,
    CircleCheck,
    CircleAlert,
    Cloud,
    Globe,
    Lock,
    MailCheck,
    UploadCloud,
    ShieldAlert,
    RotateCcw,
    Palette,
    FileText,
    Download,
    Upload,
    Utensils,
    X,
} from "lucide-vue-next";
import ServiceLimitCard from "@/Components/Layanan/ServiceLimitCard.vue";

const props = defineProps({
    databaseInfo: {
        type: Object,
        default: () => ({}),
    },
    storageInfo: {
        type: Object,
        default: () => ({}),
    },
    mailInfo: {
        type: Object,
        default: () => ({}),
    },
    fatsecretInfo: {
        type: Object,
        default: () => ({}),
    },
    supportedProviders: {
        type: Array,
        default: () => [],
    },
    savedConfigs: {
        type: Object,
        default: () => ({}),
    },
    aiUsageByProvider: {
        type: Object,
        default: () => ({}),
    },
    defaultActiveProvider: {
        type: String,
        default: "gemini",
    },
    unitSppg: {
        type: Object,
        default: null,
    },
    initialTab: {
        type: String,
        default: "database",
    },
});

const page = usePage();

// ═══════════════════════════════════════════════════════════════════════════
// ACTIVE TAB STATE
// ═══════════════════════════════════════════════════════════════════════════
const activeTab = ref(props.initialTab || "database");

function setActiveTab(tab) {
    activeTab.value = tab;
    const url = new URL(window.location.href);
    url.searchParams.set("tab", tab);
    window.history.replaceState({}, "", url.toString());
}

// ═══════════════════════════════════════════════════════════════════════════
// TAB 1: DATABASE STATE, FORM & TESTING (Lokal vs Cloud Supabase)
// ═══════════════════════════════════════════════════════════════════════════
const selectedDbTab = ref(
    props.databaseInfo?.active_target === "local" ? "local" : "cloud"
); // 'cloud' | 'local'
const showDbPassword = ref(false);

const formDatabase = useForm({
    active_target: props.databaseInfo?.active_target === "local" ? "local" : "cloud",
    cloud: {
        driver: props.databaseInfo?.cloud?.driver || "pgsql",
        host: props.databaseInfo?.cloud?.host || "aws-0-ap-southeast-1.pooler.supabase.com",
        port: props.databaseInfo?.cloud?.port || 6543,
        database: props.databaseInfo?.cloud?.database || "postgres",
        username: props.databaseInfo?.cloud?.username || "",
        password: props.databaseInfo?.cloud?.password || "",
        sslmode: props.databaseInfo?.cloud?.sslmode || "prefer",
    },
    local: {
        driver: props.databaseInfo?.local?.driver || "pgsql",
        host: props.databaseInfo?.local?.host || "127.0.0.1",
        port: props.databaseInfo?.local?.port || 5432,
        database: props.databaseInfo?.local?.database || "sipege",
        username: props.databaseInfo?.local?.username || "postgres",
        password: props.databaseInfo?.local?.password || "",
        sslmode: props.databaseInfo?.local?.sslmode || "prefer",
    },
});

const activeDbConfig = computed(() => {
    return formDatabase[selectedDbTab.value] || formDatabase.cloud;
});

const isDbTesting = ref(false);
const dbTestResult = ref(null);
const liveDbLatency = ref(props.databaseInfo?.latency_ms || 0);

async function runTestDatabase() {
    isDbTesting.value = true;
    dbTestResult.value = null;
    try {
        const targetConfig = formDatabase[selectedDbTab.value] || formDatabase.cloud;
        const res = await axios.post(route("admin.pengaturan.layanan.test-database"), targetConfig);
        dbTestResult.value = res.data;
        if (res.data?.latency_ms) {
            liveDbLatency.value = res.data.latency_ms;
        }
    } catch (err) {
        dbTestResult.value = {
            success: false,
            message: err.response?.data?.message || err.message || "Gagal menghubungi database.",
        };
    } finally {
        isDbTesting.value = false;
    }
}

function submitFormDatabase() {
    formDatabase.post(route("admin.pengaturan.layanan.update-database"), {
        preserveScroll: true,
        onSuccess: () => {
            dbTestResult.value = null;
        },
    });
}

// ═══════════════════════════════════════════════════════════════════════════
// TAB 2: STORAGE STATE, FORM & TESTING (Lokal vs Cloudflare R2)
// ═══════════════════════════════════════════════════════════════════════════
const formStorage = useForm({
    driver: props.storageInfo.active_driver || "local", // 'local' | 'cloud'
    account_id: props.storageInfo.r2_config?.account_id || "",
    access_key_id: props.storageInfo.r2_config?.access_key_id || "",
    secret_access_key: props.storageInfo.r2_config?.secret_access_key || "",
    bucket: props.storageInfo.r2_config?.bucket || "",
    region: props.storageInfo.r2_config?.region || "auto",
    endpoint: props.storageInfo.r2_config?.endpoint || "",
    public_domain: props.storageInfo.r2_config?.public_domain || "",
    status_koneksi: props.storageInfo.status_koneksi || "belum_dites",
    pesan_koneksi: props.storageInfo.pesan_koneksi || "",
});

const showR2Secret = ref(false);
const isStorageTesting = ref(false);
const storageTestResult = ref(
    props.storageInfo.pesan_koneksi
        ? {
              success: props.storageInfo.status_koneksi === "terhubung",
              message: props.storageInfo.pesan_koneksi,
              tested_at: props.storageInfo.last_tested_at,
          }
        : null
);

async function runTestStorage() {
    isStorageTesting.value = true;
    storageTestResult.value = null;
    try {
        const payload = {
            driver: formStorage.driver,
            account_id: formStorage.account_id,
            access_key_id: formStorage.access_key_id,
            secret_access_key: formStorage.secret_access_key,
            bucket: formStorage.bucket,
            region: formStorage.region,
            endpoint: formStorage.endpoint,
            public_domain: formStorage.public_domain,
        };
        const res = await axios.post(route("admin.pengaturan.layanan.test-storage"), payload);
        storageTestResult.value = res.data;
        formStorage.status_koneksi = res.data.status;
        formStorage.pesan_koneksi = res.data.message;
    } catch (err) {
        let errMsg = err.response?.data?.message || err.message || "Gagal melakukan uji storage.";
        if (err.response?.status === 401 || errMsg === "Unauthenticated.") {
            errMsg = "Sesi login Anda telah kedaluwarsa (Unauthenticated). Silakan simpan salinan kunci rahasia Anda, lalu login kembali.";
        }
        storageTestResult.value = {
            success: false,
            message: errMsg,
        };
        formStorage.status_koneksi = "gagal";
        formStorage.pesan_koneksi = errMsg;
    } finally {
        isStorageTesting.value = false;
    }
}

function submitFormStorage() {
    formStorage.post(route("admin.pengaturan.layanan.update-storage"), {
        preserveScroll: true,
        onSuccess: () => {
            // Berhasil disimpan
        },
    });
}

// ═══════════════════════════════════════════════════════════════════════════
// TAB 3: MAIL STATE, FORM & TESTING (Google SMTP vs Local Log)
// ═══════════════════════════════════════════════════════════════════════════
const defaultEmailTemplates = {
    verification: {
        subject: "Verifikasi Alamat Email Akun SIPEGE Anda",
        heading: "Verifikasi Alamat Email",
        subheading: "Sistem Pengelolaan SPPG - Badan Gizi Nasional",
        greeting: "Halo {nama},",
        body: "Terima kasih telah mendaftar di SIPEGE. Untuk mengaktifkan akun dan mulai mengakses layanan operasional SPPG, silakan verifikasi alamat email Anda dengan menekan tombol di bawah ini:",
        button_text: "Verifikasi Email Sekarang",
        footer_note: "Tautan verifikasi ini berlaku selama {waktu_kedaluwarsa}. Jika Anda tidak merasa mendaftar di SIPEGE, abaikan email ini dengan aman.",
    },
    reset_password: {
        subject: "Permintaan Atur Ulang Kata Sandi SIPEGE",
        heading: "Atur Ulang Kata Sandi",
        subheading: "Sistem Pengelolaan SPPG - Badan Gizi Nasional",
        greeting: "Halo {nama},",
        body: "Kami menerima permintaan untuk mengatur ulang kata sandi akun SIPEGE Anda. Silakan klik tombol di bawah ini untuk membuat kata sandi baru akun Anda:",
        button_text: "Atur Ulang Kata Sandi",
        footer_note: "Tautan ini akan kedaluwarsa dalam waktu {waktu_kedaluwarsa}. Jika Anda tidak meminta pengaturan ulang kata sandi, abaikan email ini.",
    },
};

const formMail = useForm({
    driver: props.mailInfo.active_driver || "log", // 'smtp' | 'log'
    host: props.mailInfo.smtp_config?.host || "smtp.gmail.com",
    port: props.mailInfo.smtp_config?.port || 587,
    encryption: props.mailInfo.smtp_config?.encryption || "tls",
    username: props.mailInfo.smtp_config?.username || "",
    password: props.mailInfo.smtp_config?.password || "",
    from_address: props.mailInfo.smtp_config?.from_address || "",
    from_name: props.mailInfo.smtp_config?.from_name || "SIPEGE SPPG",
    send_real_email: false,
    status_koneksi: props.mailInfo.status_koneksi || "belum_dites",
    pesan_koneksi: props.mailInfo.pesan_koneksi || "",
    templates: props.mailInfo.templates
        ? JSON.parse(JSON.stringify(props.mailInfo.templates))
        : JSON.parse(JSON.stringify(defaultEmailTemplates)),
});

const showMailPassword = ref(false);
const isMailTesting = ref(false);
const mailTestResult = ref(
    props.mailInfo.pesan_koneksi
        ? {
              success: props.mailInfo.status_koneksi === "terhubung",
              message: props.mailInfo.pesan_koneksi,
              tested_at: props.mailInfo.last_tested_at,
          }
        : null
);

// State Pengaturan Template Email Pengguna
const activeTemplateTab = ref("verification"); // 'verification' | 'reset_password'
const previewTargetEmail = ref(
    formMail.username || usePage().props.auth?.user?.email || ""
);
const isSendingTemplatePreview = ref(false);
const templatePreviewResult = ref(null);

async function runSendTemplatePreview() {
    if (!previewTargetEmail.value) {
        templatePreviewResult.value = {
            success: false,
            message: "Silakan masukkan alamat email tujuan uji pratinjau.",
        };
        return;
    }
    isSendingTemplatePreview.value = true;
    templatePreviewResult.value = null;
    try {
        const payload = {
            type: activeTemplateTab.value,
            target_email: previewTargetEmail.value,
            template: formMail.templates[activeTemplateTab.value],
        };
        const res = await axios.post(
            route("admin.pengaturan.layanan.test-mail-template"),
            payload
        );
        templatePreviewResult.value = res.data;
    } catch (err) {
        templatePreviewResult.value = {
            success: false,
            message:
                err.response?.data?.message ||
                err.message ||
                "Gagal mengirim email uji pratinjau.",
        };
    } finally {
        isSendingTemplatePreview.value = false;
    }
}

function resetTemplateToDefault(type) {
    if (defaultEmailTemplates[type]) {
        formMail.templates[type] = JSON.parse(
            JSON.stringify(defaultEmailTemplates[type])
        );
    }
}

async function runTestMail() {
    isMailTesting.value = true;
    mailTestResult.value = null;
    try {
        const payload = {
            driver: formMail.driver,
            host: formMail.host,
            port: formMail.port,
            encryption: formMail.encryption,
            username: formMail.username,
            password: formMail.password,
            from_address: formMail.from_address || formMail.username,
            from_name: formMail.from_name,
            send_real_email: formMail.send_real_email,
        };
        const res = await axios.post(route("admin.pengaturan.layanan.test-mail"), payload);
        mailTestResult.value = res.data;
        formMail.status_koneksi = res.data.status;
        formMail.pesan_koneksi = res.data.message;
    } catch (err) {
        const errMsg = err.response?.data?.message || err.message || "Gagal menguji koneksi mailer.";
        mailTestResult.value = {
            success: false,
            message: errMsg,
        };
        formMail.status_koneksi = "gagal";
        formMail.pesan_koneksi = errMsg;
    } finally {
        isMailTesting.value = false;
    }
}

function submitFormMail() {
    formMail.post(route("admin.pengaturan.layanan.update-mail"), {
        preserveScroll: true,
        onSuccess: () => {
            // Berhasil disimpan
        },
    });
}

// ═══════════════════════════════════════════════════════════════════════════
// TAB 5: FATSECRET PLATFORM API (GIZI) STATE, FORM & TESTING
// ═══════════════════════════════════════════════════════════════════════════
const formFatsecret = useForm({
    is_active: Boolean(props.fatsecretInfo?.is_active ?? false),
    client_id: props.fatsecretInfo?.client_id || "",
    client_secret: props.fatsecretInfo?.client_secret || "",
    status_koneksi: props.fatsecretInfo?.status_koneksi || "belum_dites",
    pesan_koneksi: props.fatsecretInfo?.pesan_koneksi || "",
});

const showFatsecretSecret = ref(false);
const isFatsecretTesting = ref(false);
const fatsecretTestResult = ref(
    props.fatsecretInfo?.pesan_koneksi
        ? {
              success: props.fatsecretInfo.status_koneksi === "terhubung",
              message: props.fatsecretInfo.pesan_koneksi,
              tested_at: props.fatsecretInfo.last_tested_at,
          }
        : null
);

async function runTestFatsecret() {
    isFatsecretTesting.value = true;
    fatsecretTestResult.value = null;
    try {
        const res = await axios.post(route("admin.pengaturan.layanan.test-fatsecret"), {
            client_id: formFatsecret.client_id,
            client_secret: formFatsecret.client_secret,
        });
        fatsecretTestResult.value = res.data;
        formFatsecret.status_koneksi = res.data.status;
        formFatsecret.pesan_koneksi = res.data.message;
    } catch (err) {
        const errMsg = err.response?.data?.message || err.message || "Gagal menguji koneksi FatSecret API.";
        fatsecretTestResult.value = {
            success: false,
            message: errMsg,
            tested_at: err.response?.data?.tested_at || null,
        };
        formFatsecret.status_koneksi = "gagal";
        formFatsecret.pesan_koneksi = errMsg;
    } finally {
        isFatsecretTesting.value = false;
    }
}

function submitFormFatsecret() {
    formFatsecret.post(route("admin.pengaturan.layanan.update-fatsecret"), {
        preserveScroll: true,
    });
}

// ═══════════════════════════════════════════════════════════════════════════
// TAB 4: AI PLATFORM & API KEY STATE & LOGIC
// ═══════════════════════════════════════════════════════════════════════════
const selectedProviderId = ref(props.defaultActiveProvider || "gemini");

const selectedProviderMeta = computed(() => {
    return (
        props.supportedProviders.find((p) => p.id === selectedProviderId.value) ||
        props.supportedProviders[0] || {
            id: "gemini",
            name: "Google Gemini",
            company: "Google",
            default_model: "gemini-2.0-flash",
            recommended_models: [],
            docs_url: "https://aistudio.google.com/app/apikey",
            key_placeholder: "AIzaSy...",
        }
    );
});

const formAi = useForm({
    provider: selectedProviderId.value,
    api_key: "",
    model: "auto",
    is_active: true,
    status_koneksi: "belum_dites",
    pesan_koneksi: "",
});

const showApiKey = ref(false);
const modelMode = ref("auto"); // 'auto' | 'custom'
const isAiTesting = ref(false);
const aiTestResult = ref(null);
const liveModels = ref([]);
const isDebouncing = ref(false);
const isSyncingProvider = ref(false);
let debounceTimeout = null;

function syncFormWithProvider(providerId) {
    isSyncingProvider.value = true;
    selectedProviderId.value = providerId;
    const existing = props.savedConfigs[providerId];

    formAi.provider = providerId;
    formAi.api_key = existing?.api_key || "";
    formAi.is_active = existing ? existing.is_active : false;
    formAi.status_koneksi = existing?.status_koneksi || "belum_dites";
    formAi.pesan_koneksi = existing?.pesan_koneksi || "";

    const savedModel = existing?.model || "auto";
    if (savedModel === "auto" || !savedModel) {
        modelMode.value = "auto";
        formAi.model = "auto";
    } else {
        modelMode.value = "custom";
        formAi.model = savedModel;
    }

    if (existing?.status_koneksi === "terhubung") {
        aiTestResult.value = {
            success: true,
            status: "terhubung",
            message: existing.pesan_koneksi || "Koneksi token API aktif & terverifikasi.",
        };
    } else if (existing?.status_koneksi === "gagal") {
        aiTestResult.value = {
            success: false,
            status: "gagal",
            message: existing.pesan_koneksi || "Koneksi API gagal dihubungi.",
        };
    } else {
        aiTestResult.value = null;
    }

    liveModels.value = [];

    nextTick(() => {
        isSyncingProvider.value = false;
    });
}

// ═══════════════════════════════════════════════════════════════════════════
// EXPORT & IMPORT KONFIGURASI SEMUA LAYANAN (JSON)
// ═══════════════════════════════════════════════════════════════════════════
const isImportModalOpen = ref(false);
const importFileInputRef = ref(null);
const importPreview = ref(null);
const importParseError = ref("");
const importForm = useForm({
    file: null,
});

function openImportModal() {
    importPreview.value = null;
    importParseError.value = "";
    importForm.reset();
    importForm.clearErrors();
    isImportModalOpen.value = true;
}

function closeImportModal() {
    if (importForm.processing) return;
    isImportModalOpen.value = false;
}

function handleImportFileChange(e) {
    const file = e.target?.files?.[0] || null;
    importPreview.value = null;
    importParseError.value = "";
    importForm.clearErrors();

    if (!file) {
        importForm.file = null;
        return;
    }

    importForm.file = file;
    const reader = new FileReader();
    reader.onload = () => {
        try {
            const parsed = JSON.parse(String(reader.result || "{}"));
            const sections = [];
            if (parsed?.database && typeof parsed.database === "object") {
                sections.push(`Database (${parsed.database.active_target === "local" ? "Lokal" : "Cloud"})`);
            }
            if (parsed?.storage && typeof parsed.storage === "object") {
                sections.push(`Storage (${parsed.storage.driver === "cloud" ? "Cloudflare R2" : "Lokal"})`);
            }
            if (parsed?.mail && typeof parsed.mail === "object") {
                sections.push(`Mail (${parsed.mail.driver === "smtp" ? "Google SMTP" : "Log"})`);
            }
            if (parsed?.fatsecret && typeof parsed.fatsecret === "object") {
                sections.push(`FatSecret (${parsed.fatsecret.is_active ? "Aktif" : "Nonaktif"})`);
            }
            if (Array.isArray(parsed?.ai) && parsed.ai.length > 0) {
                sections.push(`AI (${parsed.ai.length} provider)`);
            }
            if (sections.length === 0) {
                importParseError.value = "File JSON tidak memiliki bagian konfigurasi Database, Storage, Mail, FatSecret, atau AI.";
                return;
            }
            importPreview.value = {
                fileName: file.name,
                exportedAt: parsed?.meta?.exported_at || "",
                sections,
            };
        } catch {
            importParseError.value = "Format file bukan JSON yang valid.";
        }
    };
    reader.readAsText(file);
}

function submitImportConfig() {
    if (!importForm.file || importParseError.value) return;
    importForm.post(route("admin.pengaturan.layanan.import"), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            isImportModalOpen.value = false;
            importForm.reset();
            importPreview.value = null;
        },
    });
}

watch(
    () => [props.databaseInfo, props.storageInfo, props.mailInfo, props.fatsecretInfo, props.savedConfigs],
    () => {
        formDatabase.active_target = props.databaseInfo?.active_target === "local" ? "local" : "cloud";
        if (props.databaseInfo?.cloud) {
            Object.assign(formDatabase.cloud, props.databaseInfo.cloud);
        }
        if (props.databaseInfo?.local) {
            Object.assign(formDatabase.local, props.databaseInfo.local);
        }

        formStorage.driver = props.storageInfo?.active_driver || "local";
        if (props.storageInfo?.r2_config) {
            formStorage.account_id = props.storageInfo.r2_config.account_id || "";
            formStorage.access_key_id = props.storageInfo.r2_config.access_key_id || "";
            formStorage.secret_access_key = props.storageInfo.r2_config.secret_access_key || "";
            formStorage.bucket = props.storageInfo.r2_config.bucket || "";
            formStorage.region = props.storageInfo.r2_config.region || "auto";
            formStorage.endpoint = props.storageInfo.r2_config.endpoint || "";
            formStorage.public_domain = props.storageInfo.r2_config.public_domain || "";
        }

        formMail.driver = props.mailInfo?.active_driver || "log";
        if (props.mailInfo?.smtp_config) {
            formMail.host = props.mailInfo.smtp_config.host || "smtp.gmail.com";
            formMail.port = props.mailInfo.smtp_config.port || 587;
            formMail.encryption = props.mailInfo.smtp_config.encryption || "tls";
            formMail.username = props.mailInfo.smtp_config.username || "";
            formMail.password = props.mailInfo.smtp_config.password || "";
            formMail.from_address = props.mailInfo.smtp_config.from_address || "";
            formMail.from_name = props.mailInfo.smtp_config.from_name || "SIPEGE SPPG";
        }
        if (props.mailInfo?.templates) {
            formMail.templates = JSON.parse(JSON.stringify(props.mailInfo.templates));
        }

        if (props.fatsecretInfo) {
            formFatsecret.is_active = Boolean(props.fatsecretInfo.is_active);
            formFatsecret.client_id = props.fatsecretInfo.client_id || "";
            formFatsecret.client_secret = props.fatsecretInfo.client_secret || "";
            formFatsecret.status_koneksi = props.fatsecretInfo.status_koneksi || "belum_dites";
            formFatsecret.pesan_koneksi = props.fatsecretInfo.pesan_koneksi || "";
        }

        syncFormWithProvider(selectedProviderId.value);
    },
    { deep: true }
);

const isAiActiveAndConnected = computed(() => {
    return Object.values(props.savedConfigs).some(
        (cfg) => cfg.is_active && (cfg.has_api_key || cfg.api_key) && cfg.status_koneksi === "terhubung"
    );
});

const isStorageActiveAndConnected = computed(() => {
    if (formStorage.driver === "cloud") {
        return formStorage.status_koneksi === "terhubung";
    }
    return Boolean(props.storageInfo.is_app_writable);
});

const isMailActiveAndConnected = computed(() => {
    if (formMail.driver === "smtp") {
        return formMail.status_koneksi === "terhubung";
    }
    return true; // Mode simulasi log selalu ON/siap
});

const isFatsecretActiveAndConnected = computed(() => {
    return Boolean(
        formFatsecret.is_active &&
        formFatsecret.client_id &&
        (formFatsecret.client_secret || props.fatsecretInfo?.has_client_secret)
    );
});

const activeConfigSummary = computed(() => {
    const activeEntry = Object.values(props.savedConfigs).find((c) => c.is_active && (c.has_api_key || c.api_key));
    if (!activeEntry) {
        return {
            platformName: "Google Gemini (Bawaan)",
            company: "Google",
            activeModel: "gemini-2.0-flash",
            lastTested: "Belum Dites",
        };
    }

    const provMeta = props.supportedProviders.find((p) => p.id === activeEntry.provider);
    return {
        platformName: provMeta?.name || activeEntry.provider.toUpperCase(),
        company: provMeta?.company || "AI Provider",
        activeModel: activeEntry.model === "auto" ? `${provMeta?.default_model || "auto"} (Auto)` : activeEntry.model,
        lastTested: activeEntry.last_tested_at || "Belum Dites",
    };
});

watch(
    () => formAi.api_key,
    (newVal) => {
        if (isSyncingProvider.value) {
            return;
        }
        if (debounceTimeout) {
            clearTimeout(debounceTimeout);
        }

        if (!newVal || newVal.trim().length < 12) {
            aiTestResult.value = null;
            return;
        }

        isDebouncing.value = true;
        debounceTimeout = setTimeout(() => {
            isDebouncing.value = false;
            runTestAiConnection(false);
        }, 800);
    }
);

async function runTestAiConnection(isManual = true) {
    const hasSavedKey = Boolean(props.savedConfigs[formAi.provider]?.has_api_key);
    if ((!formAi.api_key || formAi.api_key.trim().length < 6) && !hasSavedKey) {
        if (isManual) {
            aiTestResult.value = {
                success: false,
                status: "gagal",
                message: "Harap masukkan API Key terlebih dahulu untuk diuji.",
            };
        }
        return;
    }

    isAiTesting.value = true;
    if (isManual) {
        aiTestResult.value = null;
    }

    try {
        const response = await axios.post(
            route("admin.pengaturan.layanan.test-koneksi-ai"),
            {
                provider: formAi.provider,
                api_key: formAi.api_key.trim(),
                model: formAi.model,
            }
        );

        if (response.data.success) {
            aiTestResult.value = {
                success: true,
                status: "terhubung",
                message: response.data.message,
            };
            liveModels.value = response.data.models || [];
            formAi.status_koneksi = "terhubung";
            formAi.pesan_koneksi = response.data.message;

            if (modelMode.value === "custom" && (!formAi.model || formAi.model === "auto")) {
                if (liveModels.value.length > 0) {
                    formAi.model = liveModels.value[0].id;
                }
            }
        } else {
            aiTestResult.value = {
                success: false,
                status: "gagal",
                message: response.data.message || "Gagal menghubungkan ke platform AI.",
            };
            formAi.status_koneksi = "gagal";
            formAi.pesan_koneksi = response.data.message;
        }
    } catch (err) {
        const errMsg =
            err.response?.data?.message ||
            err.message ||
            "Terjadi kesalahan saat menghubungi API server platform AI.";

        aiTestResult.value = {
            success: false,
            status: "gagal",
            message: errMsg,
        };
        formAi.status_koneksi = "gagal";
        formAi.pesan_koneksi = errMsg;
    } finally {
        isAiTesting.value = false;
    }
}

function submitFormAi() {
    formAi.post(route("admin.pengaturan.layanan.update-ai"), {
        preserveScroll: true,
        onSuccess: () => {
            // Berhasil disimpan
        },
    });
}

// ═══════════════════════════════════════════════════════════════════════════
// RINGKASAN LIMIT, TERPAKAI & PERSENTASE PER LAYANAN
// ═══════════════════════════════════════════════════════════════════════════
function fmtNum(val) {
    return Number(val ?? 0).toLocaleString("id-ID");
}

const databaseQuotaMetrics = computed(() => {
    const q = props.databaseInfo?.quota || {};
    const list = [
        {
            label: "Penyimpanan Database",
            periodBadge: "Kapasitas Total (Permanen)",
            usedLabel: q.used_formatted || "0 B",
            limitLabel: q.limit_formatted || "500 MB",
            remainingLabel: `Sisa ${q.remaining_formatted || "0 B"}`,
            percent: Number(q.percent ?? 0),
            subtext: `${q.limit_source || "Batas penyimpanan RDBMS"} • Khusus tabel data (file di Cloudflare R2)`,
        },
        {
            label: "Koneksi Database Aktif",
            periodBadge: "Real-time / Saat Ini",
            usedLabel: `${fmtNum(q.connections_active)} koneksi`,
            limitLabel: q.connections_max ? `${fmtNum(q.connections_max)} maks` : "Tidak tersedia",
            remainingLabel: q.connections_max
                ? `Sisa ${fmtNum(Math.max(0, q.connections_max - (q.connections_active || 0)))}`
                : "",
            percent: Number(q.connections_percent ?? 0),
            subtext: `Latency ping: ${liveDbLatency.value} ms • ${props.databaseInfo?.tables_count || 0} tabel • Batas koneksi bersamaan`,
        },
    ];

    if (q.disk_total_formatted && q.disk_total_formatted !== "0 B") {
        list.push({
            label: "Kapasitas Disk Server",
            periodBadge: "Kapasitas Total (Permanen)",
            usedLabel: q.disk_used_formatted || "0 B",
            limitLabel: q.disk_total_formatted || "0 B",
            remainingLabel: props.storageInfo?.free_space_gb != null ? `Sisa ${props.storageInfo.free_space_gb} GB` : "",
            percent: Number(q.disk_percent ?? 0),
            subtext: "Partisi disk host (tidak reset harian/mingguan/bulanan)",
        });
    }

    return list;
});

const storageQuotaMetrics = computed(() => {
    const q = props.storageInfo?.quota || {};
    const r2 = q.cloud_r2 || {};
    const local = q.local_disk || {};
    const unit = q.unit_quota;
    const isCloud = formStorage.driver === "cloud";
    const bucketName = q.cloud_bucket_name || formStorage.bucket || "sipege-bucket";

    const list = isCloud
        ? [
              {
                  label: `Cloudflare R2 (${bucketName})`,
                  periodBadge: "Siklus Bulanan (Free Tier)",
                  usedLabel: r2.used_formatted || "0 B",
                  limitLabel: `${r2.limit_formatted || "10 GB"}/bln`,
                  remainingLabel: `Sisa ${r2.remaining_formatted || "10 GB"}`,
                  percent: Number(r2.percent ?? 0),
                  subtext: `${fmtNum(r2.files_count)} berkas aktif (foto WO, lampiran & file migrasi) • Bukan Supabase`,
              },
              {
                  label: "Disk Server Lokal",
                  periodBadge: "Kapasitas Total (Permanen)",
                  usedLabel: local.used_formatted || "0 B",
                  limitLabel: local.limit_formatted || "0 B",
                  remainingLabel: `Sisa ${local.remaining_formatted || "0 B"}`,
                  percent: Number(local.percent ?? 0),
                  subtext: `Berkas lokal tersisa: ${local.app_files_formatted || "0 B"} (${fmtNum(local.app_files_count)} file)`,
              },
          ]
        : [
              {
                  label: "Kapasitas Disk Server Lokal",
                  periodBadge: "Kapasitas Total (Permanen)",
                  usedLabel: local.used_formatted || "0 B",
                  limitLabel: local.limit_formatted || "0 B",
                  remainingLabel: `Sisa ${local.remaining_formatted || "0 B"}`,
                  percent: Number(local.percent ?? 0),
                  subtext: `Berkas terkelola: ${local.app_files_formatted || "0 B"} (${fmtNum(local.app_files_count)} file) • Tidak reset periodik`,
              },
              {
                  label: `Cloudflare R2 (${bucketName})`,
                  periodBadge: "Siklus Bulanan (Free Tier)",
                  usedLabel: r2.used_formatted || "0 B",
                  limitLabel: `${r2.limit_formatted || "10 GB"}/bln`,
                  remainingLabel: `Sisa ${r2.remaining_formatted || "10 GB"}`,
                  percent: Number(r2.percent ?? 0),
                  subtext: `${fmtNum(r2.files_count)} berkas di Cloudflare R2 (eksternal dari Supabase)`,
              },
          ];

    if (unit) {
        list.push({
            label: "Kuota Unit SPPG Aktif",
            periodBadge: "Total Akumulasi Paket",
            usedLabel: unit.used_formatted || "0 B",
            limitLabel: unit.quota_formatted || "5 GB",
            remainingLabel: `${fmtNum(unit.total_files)} berkas`,
            percent: Number(unit.usage_percent ?? 0),
            subtext: "Total pemakaian berkas unit SPPG pada Cloudflare R2 / Lokal",
        });
    }

    return list;
});

const mailQuotaMetrics = computed(() => {
    const q = props.mailInfo?.quota || {};
    const isSmtp = formMail.driver === "smtp";
    const limitVal = isSmtp ? (q.daily_limit || 500) : null;
    const isUnlimited = !isSmtp;
    const pct = !isUnlimited && limitVal > 0 ? Math.min(100, Number((((q.daily_used || 0) / limitVal) * 100).toFixed(2))) : 0;

    return [
        {
            label: isSmtp ? "Kuota Email Harian" : "Email Hari Ini (Log)",
            periodBadge: isUnlimited ? "Tanpa Batas" : "Reset Harian (24 Jam)",
            usedLabel: `${fmtNum(q.daily_used)} email`,
            limitLabel: isUnlimited ? "Tanpa Batas" : `${fmtNum(limitVal)}/hari`,
            remainingLabel: isUnlimited
                ? "Simulasi Log"
                : `Sisa ${fmtNum(Math.max(0, limitVal - (q.daily_used || 0)))} email`,
            percent: pct,
            unlimited: isUnlimited,
            subtext: q.last_sent_at ? `Terakhir kirim: ${q.last_sent_at} • Kuota Gmail reset tiap 24 jam` : "Kuota Gmail berlaku harian (reset per 24 jam)",
        },
        {
            label: "Rekap Mingguan, Bulanan & Total",
            periodBadge: "Harian / Mingguan / Bulanan",
            usedLabel: `Mg ${fmtNum(q.weekly_used)} • Bln ${fmtNum(q.monthly_used)}`,
            limitLabel: `${fmtNum(q.total_sent)} total`,
            remainingLabel: `Lampiran maks ${q.max_attachment_mb || 25} MB`,
            percent: !isUnlimited && limitVal > 0 ? Math.min(100, Number((((q.monthly_used || 0) / (limitVal * 30)) * 100).toFixed(2))) : 0,
            unlimited: isUnlimited,
            subtext: isSmtp
                ? (limitVal === 2000 ? "Google Workspace SMTP (maks 2.000/hari, ~60.000/bln)" : "Gmail SMTP Gratis (maks 500/hari, tanpa batas mingguan/bulanan terpisah)")
                : "Mode Simulasi Log Lokal (Tanpa Kuota Eksternal)",
        },
    ];
});

const selectedAiProviderObj = computed(() => {
    return props.supportedProviders.find((p) => p.id === selectedProviderId.value) || props.supportedProviders[0] || {};
});

const aiQuotaMetrics = computed(() => {
    const pid = selectedProviderId.value || "gemini";
    const usage = props.aiUsageByProvider?.[pid] || props.savedConfigs?.[pid]?.usage || {};
    return [
        {
            label: `Request Harian (${selectedAiProviderObj.value?.name || pid.toUpperCase()})`,
            periodBadge: "Reset Harian (24 Jam)",
            usedLabel: `${fmtNum(usage.rpd_used)} req`,
            limitLabel: `${fmtNum(usage.rpd_limit || 1500)}/hari`,
            remainingLabel: `Sisa ${fmtNum(usage.rpd_remaining ?? 1500)}`,
            percent: Number(usage.rpd_percent ?? 0),
            subtext: `Minggu ini: ${fmtNum(usage.weekly_requests)} • Bulan ini: ${fmtNum(usage.monthly_requests)} • Total: ${fmtNum(usage.total_requests)} req`,
        },
        {
            label: "Rate Limit Per Menit (RPM)",
            periodBadge: "Reset Per Menit (60 Detik)",
            usedLabel: `${fmtNum(usage.rpm_used)} rpm`,
            limitLabel: `${fmtNum(usage.rpm_limit || 15)}/mnt`,
            remainingLabel: `Sisa ${fmtNum(Math.max(0, (usage.rpm_limit || 15) - (usage.rpm_used || 0)))} rpm`,
            percent: Number(usage.rpm_percent ?? 0),
            subtext: usage.last_used_at ? `Terakhir dipakai: ${usage.last_used_at}` : "Limit kecepatan request per 60 detik",
        },
        {
            label: "Pemakaian Token / Menit (TPM)",
            periodBadge: "Reset Per Menit (60 Detik)",
            usedLabel: `${fmtNum(usage.tpm_used)} tpm`,
            limitLabel: `${fmtNum(usage.tpm_limit || 1000000)}/mnt`,
            remainingLabel: `Konteks ${usage.context_window || "-"}`,
            percent: Number(usage.tpm_percent ?? 0),
            subtext: `Hari ini: ${fmtNum(usage.daily_tokens)} • Minggu: ${fmtNum(usage.weekly_tokens)} • Bulan: ${fmtNum(usage.monthly_tokens)} token`,
        },
    ];
});

onMounted(() => {
    syncFormWithProvider(selectedProviderId.value);
});
</script>

<template>
    <Head title="Layanan - Admin SIPEGE" />

    <AppLayout title="Layanan - Admin SIPEGE">
        <!-- Kontainer Mengikuti Whitespace Penuh Sesuai Rekap Kehadiran -->
        <div class="space-y-3.5 sm:space-y-4 w-full min-w-0 overflow-x-hidden">
            
            <!-- ─── HEADER SECTION (Bersih & Rata Kiri Kanan Tanpa Unit SPPG) ─── -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs w-full min-w-0 overflow-hidden">
                <div class="flex items-start sm:items-center gap-2.5 sm:gap-3 min-w-0 flex-1">
                    <div class="p-2 sm:p-2.5 rounded-xl bg-emerald-50 text-emerald-600 border border-emerald-100 shadow-2xs shrink-0">
                        <Server class="h-5 w-5 sm:h-6 sm:w-6" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-base sm:text-xl font-bold text-slate-900 tracking-tight leading-tight break-words">
                                Layanan Sistem & Integrasi
                            </h1>
                            <span class="px-2 py-0.5 rounded-md text-[10px] sm:text-[11px] font-semibold bg-emerald-100 text-emerald-800 border border-emerald-200 shrink-0">
                                Global Database
                            </span>
                        </div>
                        <p class="text-[11px] sm:text-xs text-slate-600 mt-0.5 break-words sm:truncate">
                            Kelola konfigurasi layanan terpadu: Database RDBMS, Penyimpanan (Lokal / Cloudflare R2), Mail Server (Google SMTP), FatSecret (API Gizi), dan AI
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0 flex-wrap">
                    <a
                        :href="route('admin.pengaturan.layanan.export')"
                        class="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-bold text-xs shadow-2xs transition-colors cursor-pointer"
                        title="Unduh semua konfigurasi layanan sebagai file JSON"
                    >
                        <Download class="h-3.5 w-3.5 text-emerald-600" aria-hidden="true" />
                        <span>Ekspor Layanan</span>
                    </a>
                    <button
                        type="button"
                        @click="openImportModal"
                        class="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-2xs transition-colors cursor-pointer"
                        title="Impor semua konfigurasi layanan dari file JSON"
                    >
                        <Upload class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Impor Layanan</span>
                    </button>
                </div>
            </div>

            <!-- ─── TAB NAVIGASI UTAMA (Database, Storage, Mail, FatSecret, AI) ───────── -->
            <div class="p-1 sm:p-1.5 rounded-xl bg-white border border-slate-200 shadow-2xs grid grid-cols-2 sm:grid-cols-5 gap-1.5 w-full select-none">
                <!-- Tab 1: Database -->
                <button
                    type="button"
                    @click="setActiveTab('database')"
                    :class="[
                        'w-full flex items-center justify-between px-3 py-2 sm:px-3.5 sm:py-2.5 rounded-lg text-xs font-bold transition-all cursor-pointer',
                        activeTab === 'database'
                            ? 'bg-emerald-600 text-white shadow-xs'
                            : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100',
                    ]"
                >
                    <div class="flex items-center gap-2 truncate">
                        <Database class="h-3.5 w-3.5 shrink-0" />
                        <span class="truncate">Database</span>
                    </div>
                    <span
                        :class="[
                            'text-[10px] px-1.5 py-0.5 rounded font-mono font-black shrink-0 tracking-wider',
                            databaseInfo.status === 'terhubung'
                                ? (activeTab === 'database' ? 'bg-white/20 text-white border border-white/30' : 'bg-emerald-100 text-emerald-800 border border-emerald-200')
                                : (activeTab === 'database' ? 'bg-rose-500/30 text-white border border-white/30' : 'bg-rose-100 text-rose-800 border border-rose-200'),
                        ]"
                    >
                        {{ databaseInfo.status === 'terhubung' ? 'ON' : 'OFF' }}
                    </span>
                </button>

                <!-- Tab 2: Storage -->
                <button
                    type="button"
                    @click="setActiveTab('storage')"
                    :class="[
                        'w-full flex items-center justify-between px-3 py-2 sm:px-3.5 sm:py-2.5 rounded-lg text-xs font-bold transition-all cursor-pointer',
                        activeTab === 'storage'
                            ? 'bg-emerald-600 text-white shadow-xs'
                            : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100',
                    ]"
                >
                    <div class="flex items-center gap-2 truncate">
                        <HardDrive class="h-3.5 w-3.5 shrink-0" />
                        <span class="truncate">Storage</span>
                    </div>
                    <span
                        :class="[
                            'text-[10px] px-1.5 py-0.5 rounded font-mono font-black shrink-0 tracking-wider',
                            isStorageActiveAndConnected
                                ? (activeTab === 'storage' ? 'bg-white/20 text-white border border-white/30' : 'bg-emerald-100 text-emerald-800 border border-emerald-200')
                                : (activeTab === 'storage' ? 'bg-rose-500/30 text-white border border-white/30' : 'bg-rose-100 text-rose-800 border border-rose-200'),
                        ]"
                    >
                        {{ isStorageActiveAndConnected ? 'ON' : 'OFF' }}
                    </span>
                </button>

                <!-- Tab 3: Mail -->
                <button
                    type="button"
                    @click="setActiveTab('mail')"
                    :class="[
                        'w-full flex items-center justify-between px-3 py-2 sm:px-3.5 sm:py-2.5 rounded-lg text-xs font-bold transition-all cursor-pointer',
                        activeTab === 'mail'
                            ? 'bg-emerald-600 text-white shadow-xs'
                            : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100',
                    ]"
                >
                    <div class="flex items-center gap-2 truncate">
                        <Mail class="h-3.5 w-3.5 shrink-0" />
                        <span class="truncate">Mail</span>
                    </div>
                    <span
                        :class="[
                            'text-[10px] px-1.5 py-0.5 rounded font-mono font-black shrink-0 tracking-wider',
                            isMailActiveAndConnected
                                ? (activeTab === 'mail' ? 'bg-white/20 text-white border border-white/30' : 'bg-emerald-100 text-emerald-800 border border-emerald-200')
                                : (activeTab === 'mail' ? 'bg-rose-500/30 text-white border border-white/30' : 'bg-rose-100 text-rose-800 border border-rose-200'),
                        ]"
                    >
                        {{ isMailActiveAndConnected ? 'ON' : 'OFF' }}
                    </span>
                </button>

                <!-- Tab 4: FatSecret (API Gizi) -->
                <button
                    type="button"
                    @click="setActiveTab('fatsecret')"
                    :class="[
                        'w-full flex items-center justify-between px-3 py-2 sm:px-3.5 sm:py-2.5 rounded-lg text-xs font-bold transition-all cursor-pointer',
                        activeTab === 'fatsecret'
                            ? 'bg-emerald-600 text-white shadow-xs'
                            : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100',
                    ]"
                >
                    <div class="flex items-center gap-2 truncate">
                        <Utensils class="h-3.5 w-3.5 shrink-0" />
                        <span class="truncate">FatSecret</span>
                    </div>
                    <span
                        :class="[
                            'text-[10px] px-1.5 py-0.5 rounded font-mono font-black shrink-0 tracking-wider',
                            isFatsecretActiveAndConnected
                                ? (activeTab === 'fatsecret' ? 'bg-white/20 text-white border border-white/30' : 'bg-emerald-100 text-emerald-800 border border-emerald-200')
                                : (activeTab === 'fatsecret' ? 'bg-rose-500/30 text-white border border-white/30' : 'bg-slate-100 text-slate-600 border border-slate-200'),
                        ]"
                    >
                        {{ isFatsecretActiveAndConnected ? 'ON' : 'OFF' }}
                    </span>
                </button>

                <!-- Tab 5: AI -->
                <button
                    type="button"
                    @click="setActiveTab('ai')"
                    :class="[
                        'w-full flex items-center justify-between px-3 py-2 sm:px-3.5 sm:py-2.5 rounded-lg text-xs font-bold transition-all cursor-pointer',
                        activeTab === 'ai'
                            ? 'bg-emerald-600 text-white shadow-xs'
                            : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100',
                    ]"
                >
                    <div class="flex items-center gap-2 truncate">
                        <Server class="h-3.5 w-3.5 shrink-0" />
                        <span class="truncate">AI</span>
                    </div>
                    <span
                        :class="[
                            'text-[10px] px-1.5 py-0.5 rounded font-mono font-black shrink-0 tracking-wider',
                            isAiActiveAndConnected
                                ? (activeTab === 'ai' ? 'bg-white/20 text-white border border-white/30' : 'bg-emerald-100 text-emerald-800 border border-emerald-200')
                                : (activeTab === 'ai' ? 'bg-rose-500/30 text-white border border-white/30' : 'bg-slate-100 text-slate-600 border border-slate-200'),
                        ]"
                    >
                        {{ isAiActiveAndConnected ? 'ON' : 'OFF' }}
                    </span>
                </button>
            </div>

            <!-- ═══════════════════════════════════════════════════════════════ -->
            <!-- CONTENT TAB 1: DATABASE                                         -->
            <!-- ═══════════════════════════════════════════════════════════════ -->
            <div v-if="activeTab === 'database'" class="space-y-3 sm:space-y-3.5 animate-in fade-in duration-150 w-full min-w-0">
                <!-- KPI Status Database (Rata Penuh 2 Kolom HP & 4 Kolom Desktop) -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 sm:gap-3 w-full min-w-0">
                    <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0 overflow-hidden">
                        <div class="flex items-center justify-between gap-1.5">
                            <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider truncate min-w-0">Status Koneksi</p>
                            <Database class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                        </div>
                        <div class="flex items-center gap-2 mt-1 min-w-0">
                            <span class="w-2.5 h-2.5 rounded-xs bg-emerald-500 shrink-0"></span>
                            <span class="text-sm sm:text-lg font-bold text-slate-900 capitalize truncate">{{ databaseInfo.status }}</span>
                        </div>
                        <p class="text-[10px] text-emerald-600 font-semibold mt-0.5 truncate">
                            Koneksi RDBMS aktif & stabil
                        </p>
                    </div>

                    <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0 overflow-hidden">
                        <div class="flex items-center justify-between gap-1.5">
                            <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider truncate min-w-0">Latency Respon</p>
                            <Activity class="h-3.5 w-3.5 text-indigo-600 shrink-0" />
                        </div>
                        <p class="text-sm sm:text-lg font-bold text-indigo-600 font-mono mt-1 truncate">
                            {{ liveDbLatency }} <span class="text-xs font-normal text-slate-500">ms</span>
                        </p>
                        <p class="text-[10px] text-indigo-600 font-medium mt-0.5 truncate">
                            Latency ping PDO roundtrip
                        </p>
                    </div>

                    <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0 overflow-hidden">
                        <div class="flex items-center justify-between gap-1.5">
                            <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider truncate min-w-0">Engine / Provider</p>
                            <Server class="h-3.5 w-3.5 text-amber-600 shrink-0" />
                        </div>
                        <p class="text-sm sm:text-base font-bold text-slate-900 mt-1 truncate">
                            {{ databaseInfo.driver_label }}
                        </p>
                        <p class="text-[10px] text-slate-500 font-mono mt-0.5 truncate">
                            Driver: {{ databaseInfo.driver }} • Port {{ databaseInfo.port }}
                        </p>
                    </div>

                    <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0 overflow-hidden">
                        <div class="flex items-center justify-between gap-1.5">
                            <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider truncate min-w-0">Tabel Terdaftar</p>
                            <Layers class="h-3.5 w-3.5 text-blue-600 shrink-0" />
                        </div>
                        <p class="text-sm sm:text-lg font-bold text-slate-900 font-mono mt-1 truncate">
                            {{ databaseInfo.tables_count }} <span class="text-xs font-normal text-slate-500">Tabel</span>
                        </p>
                        <p class="text-[10px] text-blue-600 font-medium mt-0.5 truncate">
                            Skema public aktif
                        </p>
                    </div>
                </div>

                <!-- PILIH TARGET DATABASE (Lokal vs Cloud) -->
                <ServiceLimitCard
                    title="Limit & Pemakaian Layanan Database"
                    :badge="databaseInfo.quota?.limit_source || databaseInfo.driver_label"
                    :metrics="databaseQuotaMetrics"
                />

                <!-- PILIH TARGET DATABASE (Lokal vs Cloud) -->
                <div class="p-2 sm:p-2.5 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-1.5 w-full min-w-0 overflow-hidden">
                    <span class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider px-1 break-words">
                        PILIH KONEKSI DATABASE (RDBMS TARGET):
                    </span>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 w-full min-w-0">
                        <!-- Opsi 1: Cloud Database (Supabase) -->
                        <button
                            type="button"
                            @click="selectedDbTab = 'cloud'"
                            :class="[
                                'p-3 rounded-lg border text-left transition-all flex items-start gap-3 relative cursor-pointer min-w-0 w-full',
                                selectedDbTab === 'cloud'
                                    ? 'border-emerald-600 bg-emerald-50/70 text-emerald-950 font-medium ring-1 ring-emerald-600 shadow-2xs'
                                    : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50 text-slate-700',
                            ]"
                        >
                            <div class="p-2 rounded-lg bg-white border border-slate-200 shadow-2xs shrink-0 text-amber-600 mt-0.5">
                                <Cloud class="h-4 w-4" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center justify-between gap-1.5">
                                    <span class="text-xs font-bold text-slate-900 break-words">Database Cloud (Supabase)</span>
                                    <span
                                        v-if="formDatabase.active_target === 'cloud'"
                                        class="text-[9px] px-1.5 py-0.5 rounded font-mono font-bold bg-emerald-100 text-emerald-800 border border-emerald-300 shrink-0"
                                    >
                                        AKTIF DIGUNAKAN
                                    </span>
                                    <span v-else class="text-[9px] px-1.5 py-0.5 rounded font-mono font-bold bg-slate-100 text-slate-600 shrink-0">
                                        Cloud
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5 line-clamp-2">
                                    PostgreSQL terkelola di cloud Supabase dengan pooler port 6543 dan enkripsi SSL end-to-end.
                                </p>
                            </div>
                        </button>

                        <!-- Opsi 2: Database Lokal -->
                        <button
                            type="button"
                            @click="selectedDbTab = 'local'"
                            :class="[
                                'p-3 rounded-lg border text-left transition-all flex items-start gap-3 relative cursor-pointer min-w-0 w-full',
                                selectedDbTab === 'local'
                                    ? 'border-emerald-600 bg-emerald-50/70 text-emerald-950 font-medium ring-1 ring-emerald-600 shadow-2xs'
                                    : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50 text-slate-700',
                            ]"
                        >
                            <div class="p-2 rounded-lg bg-white border border-slate-200 shadow-2xs shrink-0 text-blue-600 mt-0.5">
                                <Server class="h-4 w-4" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center justify-between gap-1.5">
                                    <span class="text-xs font-bold text-slate-900 break-words">Database Lokal (Server / Localhost)</span>
                                    <span
                                        v-if="formDatabase.active_target === 'local'"
                                        class="text-[9px] px-1.5 py-0.5 rounded font-mono font-bold bg-emerald-100 text-emerald-800 border border-emerald-300 shrink-0"
                                    >
                                        AKTIF DIGUNAKAN
                                    </span>
                                    <span v-else class="text-[9px] px-1.5 py-0.5 rounded font-mono font-bold bg-slate-100 text-slate-600 shrink-0">
                                        Lokal
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5 line-clamp-2">
                                    Instance PostgreSQL atau MySQL di localhost (127.0.0.1) untuk server lokal atau pengujian mandiri.
                                </p>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- Kartu Parameter Database & Form Input Langsung -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 w-full min-w-0">
                    <div class="lg:col-span-2 p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-3.5 min-w-0 overflow-hidden">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                            <div class="flex items-center gap-2">
                                <component :is="selectedDbTab === 'cloud' ? Cloud : Server" :class="['h-4 w-4', selectedDbTab === 'cloud' ? 'text-amber-600' : 'text-blue-600']" />
                                <h3 class="font-bold text-xs sm:text-sm text-slate-900">
                                    Parameter {{ selectedDbTab === 'cloud' ? 'Database Cloud (Supabase)' : 'Database Lokal (Server)' }}
                                </h3>
                            </div>

                            <!-- Tombol Jadikan Database Aktif -->
                            <button
                                type="button"
                                @click="formDatabase.active_target = selectedDbTab"
                                :class="[
                                    'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold transition-all cursor-pointer',
                                    formDatabase.active_target === selectedDbTab
                                        ? 'bg-emerald-100 text-emerald-800 border border-emerald-300 shadow-2xs'
                                        : 'bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200',
                                ]"
                            >
                                <Check v-if="formDatabase.active_target === selectedDbTab" class="h-3.5 w-3.5 text-emerald-700" />
                                <span>{{ formDatabase.active_target === selectedDbTab ? 'Koneksi Ini Aktif Dipakai' : 'Jadikan Database Aktif' }}</span>
                            </button>
                        </div>

                        <!-- Form Input Parameter Database -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs w-full">
                            <!-- Driver / Engine -->
                            <div class="space-y-1">
                                <label class="block text-[11px] font-bold text-slate-700">
                                    Driver / Engine RDBMS <span class="text-rose-500">*</span>
                                </label>
                                <select
                                    v-model="activeDbConfig.driver"
                                    class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-bold bg-white cursor-pointer"
                                >
                                    <option value="pgsql">PostgreSQL (pgsql)</option>
                                    <option value="mysql">MySQL / MariaDB (mysql)</option>
                                </select>
                            </div>

                            <!-- Port Koneksi -->
                            <div class="space-y-1">
                                <label class="block text-[11px] font-bold text-slate-700">
                                    Port Koneksi <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    v-model="activeDbConfig.port"
                                    type="number"
                                    placeholder="5432"
                                    class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                                />
                            </div>

                            <!-- Database Host -->
                            <div class="space-y-1 sm:col-span-2">
                                <label class="block text-[11px] font-bold text-slate-700">
                                    Database Host / Alamat Server <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    v-model="activeDbConfig.host"
                                    type="text"
                                    placeholder="Contoh: aws-0-ap-southeast-1.pooler.supabase.com atau 127.0.0.1"
                                    class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                                />
                            </div>

                            <!-- Nama Database -->
                            <div class="space-y-1">
                                <label class="block text-[11px] font-bold text-slate-700">
                                    Nama Database <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    v-model="activeDbConfig.database"
                                    type="text"
                                    placeholder="postgres"
                                    class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                                />
                            </div>

                            <!-- Username Pengguna -->
                            <div class="space-y-1">
                                <label class="block text-[11px] font-bold text-slate-700">
                                    Username Database
                                </label>
                                <input
                                    v-model="activeDbConfig.username"
                                    type="text"
                                    placeholder="postgres"
                                    class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                                />
                            </div>

                            <!-- Password / Sandi Database -->
                            <div class="space-y-1">
                                <label class="block text-[11px] font-bold text-slate-700">
                                    Password Database
                                </label>
                                <div class="relative">
                                    <input
                                        v-model="activeDbConfig.password"
                                        :type="showDbPassword ? 'text' : 'password'"
                                        placeholder="••••••••••••••••"
                                        class="w-full pl-3 pr-9 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                                    />
                                    <button
                                        type="button"
                                        @click="showDbPassword = !showDbPassword"
                                        :aria-label="showDbPassword ? 'Sembunyikan password database' : 'Tampilkan password database'"
                                        class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-600 hover:text-slate-800 cursor-pointer"
                                    >
                                        <EyeOff v-if="showDbPassword" class="h-3.5 w-3.5" aria-hidden="true" />
                                        <Eye v-else class="h-3.5 w-3.5" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>

                            <!-- SSL Mode -->
                            <div class="space-y-1">
                                <label class="block text-[11px] font-bold text-slate-700">
                                    SSL Mode
                                </label>
                                <select
                                    v-model="activeDbConfig.sslmode"
                                    class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono bg-white cursor-pointer"
                                >
                                    <option value="prefer">PREFER (Rekomendasi Cloud)</option>
                                    <option value="require">REQUIRE (Enkripsi Penuh)</option>
                                    <option value="disable">DISABLE (Tanpa SSL / Lokal)</option>
                                    <option value="allow">ALLOW</option>
                                </select>
                            </div>
                        </div>

                        <!-- Bar Tombol Aksi: Uji Ping & Simpan -->
                        <div class="pt-3 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-2.5">
                            <button
                                type="button"
                                @click="runTestDatabase"
                                :disabled="isDbTesting"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="isDbTesting" class="h-3.5 w-3.5 animate-spin" />
                                <Activity v-else class="h-3.5 w-3.5 text-emerald-600" />
                                <span>{{ isDbTesting ? 'Menguji Koneksi...' : 'Uji Koneksi (' + (selectedDbTab === 'cloud' ? 'Cloud' : 'Lokal') + ')' }}</span>
                            </button>

                            <button
                                type="button"
                                @click="submitFormDatabase"
                                :disabled="formDatabase.processing"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="formDatabase.processing" class="h-3.5 w-3.5 animate-spin" />
                                <Save v-else class="h-3.5 w-3.5" />
                                <span>Simpan & Terapkan Konfigurasi</span>
                            </button>
                        </div>

                        <!-- Hasil Uji Ping Live -->
                        <div
                            v-if="dbTestResult"
                            :class="[
                                'p-2.5 rounded-lg border text-xs animate-in fade-in',
                                dbTestResult.success ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900',
                            ]"
                        >
                            <div class="flex items-center gap-1.5 font-bold mb-0.5">
                                <CheckCircle2 v-if="dbTestResult.success" class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                                <AlertCircle v-else class="h-3.5 w-3.5 text-rose-600 shrink-0" />
                                <span>{{ dbTestResult.message }}</span>
                            </div>
                            <p v-if="dbTestResult.tested_at" class="text-[10px] text-slate-500">
                                Waktu tes: {{ dbTestResult.tested_at }} • Latency: {{ dbTestResult.latency_ms }} ms
                                <template v-if="dbTestResult.tables_count !== undefined">
                                    • Total Tabel: {{ dbTestResult.tables_count }}
                                </template>
                            </p>
                        </div>
                    </div>

                    <!-- Panel Informasi Keamanan Database -->
                    <div class="p-3.5 sm:p-4 rounded-xl bg-slate-900 text-white shadow-2xs space-y-3 flex flex-col justify-between min-w-0 overflow-hidden">
                        <div class="space-y-2.5">
                            <div class="flex items-center gap-2 text-emerald-400">
                                <ShieldCheck class="h-4 w-4" />
                                <span class="font-bold text-xs uppercase tracking-wider">Keamanan & Koneksi</span>
                            </div>
                            <p class="text-xs text-slate-300 leading-relaxed">
                                {{ selectedDbTab === 'cloud'
                                    ? 'Database SIPEGE beroperasi menggunakan PostgreSQL di cloud Supabase dengan pooler port 6543 dan enkripsi SSL/TLS secara end-to-end.'
                                    : 'Database lokal beroperasi langsung di server/localhost Anda, cocok untuk lingkungan pengujian terisolasi atau jaringan internal.' }}
                            </p>
                            <div class="space-y-1.5 text-xs text-slate-300 pt-2 border-t border-slate-800">
                                <div class="flex items-start gap-1.5">
                                    <Check class="h-3.5 w-3.5 text-emerald-400 shrink-0 mt-0.5" />
                                    <span>Pencadangan rutin otomatis via modul Cadangkan & Pulihkan</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <Check class="h-3.5 w-3.5 text-emerald-400 shrink-0 mt-0.5" />
                                    <span>Peralihan cepat antara Server Lokal & Cloud tanpa perlu edit berkas manual</span>
                                </div>
                                <div class="flex items-start gap-1.5">
                                    <Check class="h-3.5 w-3.5 text-emerald-400 shrink-0 mt-0.5" />
                                    <span>Integritas relasi kunci asing (Foreign Key) terverifikasi</span>
                                </div>
                            </div>
                        </div>

                        <div class="pt-3 border-t border-slate-800 min-w-0">
                            <span class="text-[10px] font-mono text-emerald-400 bg-emerald-950/60 px-2 py-1 rounded block text-center border border-emerald-800/60 break-all">
                                {{ activeDbConfig.driver }}://{{ activeDbConfig.host }}:{{ activeDbConfig.port }}/{{ activeDbConfig.database }}
                            </span>
                        </div>
                    </div>
                </div></div>

            <!-- ═══════════════════════════════════════════════════════════════ -->
            <!-- CONTENT TAB 2: STORAGE (Lokal vs Cloudflare R2)                  -->
            <!-- ═══════════════════════════════════════════════════════════════ -->
            <div v-if="activeTab === 'storage'" class="space-y-3 sm:space-y-3.5 animate-in fade-in duration-150 w-full min-w-0">
                <ServiceLimitCard
                    title="Limit & Pemakaian Layanan Storage (File & Migrasi)"
                    :badge="formStorage.driver === 'cloud' ? 'Cloudflare R2 • Siklus Bulanan (10 GB Free Tier)' : 'Disk Server Lokal • Kapasitas Total'"
                    :metrics="storageQuotaMetrics"
                />

                <!-- PILIH MODE STORAGE (Lokal vs Cloudflare R2) - Rata Penuh Kiri-Kanan -->
                <div class="p-2 sm:p-2.5 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-1.5 w-full min-w-0 overflow-hidden">
                    <span class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider px-1 break-words">
                        PILIH METODE PENYIMPANAN BERKAS (STORAGE ENGINE):
                    </span>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 w-full min-w-0">
                        <!-- Opsi 1: Penyimpanan Lokal -->
                        <button
                            type="button"
                            @click="formStorage.driver = 'local'"
                            :class="[
                                'p-3 rounded-lg border text-left transition-all flex items-start gap-3 relative cursor-pointer min-w-0 w-full',
                                formStorage.driver === 'local'
                                    ? 'border-emerald-600 bg-emerald-50/70 text-emerald-950 font-medium ring-1 ring-emerald-600 shadow-2xs'
                                    : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50 text-slate-700',
                            ]"
                        >
                            <div class="p-2 rounded-lg bg-white border border-slate-200 shadow-2xs shrink-0 text-blue-600 mt-0.5">
                                <HardDrive class="h-4 w-4" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center justify-between gap-1.5">
                                    <span class="text-xs font-bold text-slate-900 break-words">Penyimpanan Lokal (Server)</span>
                                    <span class="text-[9px] px-1.5 py-0.5 rounded font-mono font-bold bg-slate-100 text-slate-600 shrink-0">Lokal</span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5 line-clamp-2">
                                    Menyimpan foto, kwitansi, dan berkas langsung ke dalam storage hard disk server.
                                </p>
                            </div>
                        </button>

                        <!-- Opsi 2: Cloud Storage (Cloudflare R2) -->
                        <button
                            type="button"
                            @click="formStorage.driver = 'cloud'"
                            :class="[
                                'p-3 rounded-lg border text-left transition-all flex items-start gap-3 relative cursor-pointer min-w-0 w-full',
                                formStorage.driver === 'cloud'
                                    ? 'border-emerald-600 bg-emerald-50/70 text-emerald-950 font-medium ring-1 ring-emerald-600 shadow-2xs'
                                    : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50 text-slate-700',
                            ]"
                        >
                            <div class="p-2 rounded-lg bg-white border border-slate-200 shadow-2xs shrink-0 text-amber-600 mt-0.5">
                                <Cloud class="h-4 w-4" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center justify-between gap-1.5">
                                    <span class="text-xs font-bold text-slate-900 break-words">Cloudflare R2 (Cloud Storage)</span>
                                    <span class="text-[9px] px-1.5 py-0.5 rounded font-mono font-bold bg-amber-100 text-amber-800 shrink-0">S3-Compatible</span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5 line-clamp-2">
                                    Object storage cloud cepat tanpa biaya bandwidth/egress dengan protokol standar S3.
                                </p>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- ── KONTEN STORAGE CLOUD: FORM VARIABEL CLOUDFLARE R2 ── -->
                <div v-if="formStorage.driver === 'cloud'" class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-3.5 w-full min-w-0 overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                        <div class="flex items-center gap-2 min-w-0">
                            <Cloud class="h-4 w-4 text-amber-600 shrink-0" />
                            <h3 class="font-bold text-xs sm:text-sm text-slate-900 break-words">
                                Konfigurasi Variabel Cloudflare R2
                            </h3>
                        </div>
                        <span class="text-[10px] px-2 py-0.5 rounded-md font-bold bg-amber-50 text-amber-700 border border-amber-200 shrink-0">
                            Global Sistem
                        </span>
                    </div>

                    <!-- Input Grid Variabel R2 -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs w-full">
                        <!-- Cloudflare Account ID -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-700">
                                Cloudflare Account ID <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="formStorage.account_id"
                                type="text"
                                placeholder="Contoh: d3b84f3ab9128cd..."
                                class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                            />
                            <p class="text-[10px] text-slate-400">
                                ID Akun Cloudflare (bisa dilihat di dashboard overview R2)
                            </p>
                        </div>

                        <!-- Bucket Name -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-700">
                                Nama Bucket R2 <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="formStorage.bucket"
                                type="text"
                                placeholder="Contoh: sipege-storage"
                                class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                            />
                            <p class="text-[10px] text-slate-400">
                                Nama ember bucket R2 yang telah dibuat di Cloudflare
                            </p>
                        </div>

                        <!-- Access Key ID -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-700">
                                R2 Access Key ID <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="formStorage.access_key_id"
                                type="text"
                                placeholder="Contoh: 9a8f4c..."
                                class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                            />
                            <p class="text-[10px] text-slate-400">
                                Kunci akses API token Cloudflare R2
                            </p>
                        </div>

                        <!-- Secret Access Key -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-700">
                                R2 Secret Access Key <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <input
                                    v-model="formStorage.secret_access_key"
                                    :type="showR2Secret ? 'text' : 'password'"
                                    placeholder="••••••••••••••••••••••••••••••••"
                                    class="w-full pl-3 pr-9 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                                />
                                <button
                                    type="button"
                                    @click="showR2Secret = !showR2Secret"
                                    :aria-label="showR2Secret ? 'Sembunyikan Secret Access Key R2' : 'Tampilkan Secret Access Key R2'"
                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-600 hover:text-slate-800 cursor-pointer"
                                >
                                    <EyeOff v-if="showR2Secret" class="h-3.5 w-3.5" aria-hidden="true" />
                                    <Eye v-else class="h-3.5 w-3.5" aria-hidden="true" />
                                </button>
                            </div>
                            <p class="text-[10px] text-slate-400">
                                Kunci rahasia API token Cloudflare R2
                            </p>
                        </div>

                        <!-- Wilayah / Region -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-700">
                                Wilayah (Region)
                            </label>
                            <input
                                v-model="formStorage.region"
                                type="text"
                                placeholder="auto"
                                class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                            />
                            <p class="text-[10px] text-slate-400">
                                Default: <code>auto</code> (Cloudflare otomatis memilih lokasi terdekat)
                            </p>
                        </div>

                        <!-- Public Domain / Custom URL -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-700">
                                Public Domain / URL Akses Berkas (Opsional)
                            </label>
                            <input
                                v-model="formStorage.public_domain"
                                type="text"
                                placeholder="Contoh: https://pub-xxx.r2.dev atau https://media.sipege.id"
                                class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                            />
                            <p class="text-[10px] text-slate-400">
                                Domain publik atau R2.dev untuk URL preview dokumen langsung
                            </p>
                        </div>
                    </div>

                    <!-- Panduan Singkat Cloudflare R2 -->
                    <div class="p-3 bg-amber-50/60 rounded-lg border border-amber-200/80 text-[11px] text-amber-900 space-y-1.5">
                        <div class="flex items-center gap-1.5 font-bold text-amber-950">
                            <Info class="h-3.5 w-3.5 text-amber-700 shrink-0" />
                            <span>Cara Mendapatkan Token API Cloudflare R2:</span>
                        </div>
                        <ol class="list-decimal list-inside space-y-0.5 text-amber-900/90 pl-1 text-[11px]">
                            <li>Buka <strong>Cloudflare Dashboard</strong> &gt; menu <strong>R2</strong>.</li>
                            <li>Klik tombol <strong>"Manage R2 API Tokens"</strong> di sisi kanan &gt; <strong>Create API Token</strong>.</li>
                            <li>Pilih izin <strong>Object Read &amp; Write</strong> dan tentukan bucket Anda.</li>
                            <li>Salin <strong>Account ID</strong>, <strong>Access Key ID</strong>, dan <strong>Secret Access Key</strong> ke dalam kolom di atas.</li>
                        </ol>
                    </div>

                    <!-- Hasil Uji R2 -->
                    <div
                        v-if="storageTestResult"
                        :class="[
                            'p-2.5 rounded-lg border text-xs animate-in fade-in',
                            storageTestResult.success ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900',
                        ]"
                    >
                        <div class="flex items-center gap-1.5 font-bold mb-0.5">
                            <CheckCircle2 v-if="storageTestResult.success" class="h-3.5 w-3.5 text-emerald-600" />
                            <AlertCircle v-else class="h-3.5 w-3.5 text-rose-600" />
                            <span>{{ storageTestResult.message }}</span>
                        </div>
                        <p v-if="storageTestResult.tested_at" class="text-[10px] text-slate-500">
                            Waktu verifikasi: {{ storageTestResult.tested_at }} • Waktu eksekusi: {{ storageTestResult.duration_ms }} ms
                        </p>
                    </div>

                    <!-- Tombol Aksi Storage Cloud -->
                    <div class="pt-3 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-2.5">
                        <button
                            type="button"
                            @click="runTestStorage"
                            :disabled="isStorageTesting"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="isStorageTesting" class="h-3.5 w-3.5 animate-spin" />
                            <FileCheck v-else class="h-3.5 w-3.5" />
                            <span>{{ isStorageTesting ? 'Menguji I/O R2 Cloud...' : 'Uji Koneksi & I/O R2' }}</span>
                        </button>

                        <button
                            type="button"
                            @click="submitFormStorage"
                            :disabled="formStorage.processing"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="formStorage.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>Simpan Konfigurasi Storage R2</span>
                        </button>
                    </div>
                </div>

                <!-- ── KONTEN STORAGE LOKAL: STATISTIK & UJI DISK LOKAL ── -->
                <div v-else class="space-y-3 sm:space-y-3.5 w-full min-w-0">
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 sm:gap-3 w-full min-w-0">
                        <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0 overflow-hidden">
                            <div class="flex items-center justify-between gap-1.5">
                                <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider truncate min-w-0">Driver Storage</p>
                                <HardDrive class="h-3.5 w-3.5 text-blue-600 shrink-0" />
                            </div>
                            <p class="text-sm sm:text-lg font-bold text-slate-900 uppercase font-mono mt-1 truncate">
                                {{ storageInfo.default_disk }}
                            </p>
                            <p class="text-[10px] text-blue-600 font-medium mt-0.5 truncate">
                                Disk lokal terkonfigurasi
                            </p>
                        </div>

                        <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0 overflow-hidden">
                            <div class="flex items-center justify-between gap-1.5">
                                <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider truncate min-w-0">Izin Tulis</p>
                                <CheckCircle2 class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                            </div>
                            <p :class="['text-sm sm:text-lg font-bold mt-1 truncate', storageInfo.is_app_writable ? 'text-emerald-700' : 'text-rose-700']">
                                {{ storageInfo.is_app_writable ? 'Tersedia' : 'Terkunci' }}
                            </p>
                            <p class="text-[10px] text-emerald-600 font-medium mt-0.5 truncate">
                                storage/app writable
                            </p>
                        </div>

                        <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0 overflow-hidden">
                            <div class="flex items-center justify-between gap-1.5">
                                <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider truncate min-w-0">Batas Unggah</p>
                                <Sliders class="h-3.5 w-3.5 text-amber-600 shrink-0" />
                            </div>
                            <p class="text-sm sm:text-lg font-bold text-slate-900 font-mono mt-1 truncate">
                                {{ storageInfo.upload_max_filesize }}
                            </p>
                            <p class="text-[10px] text-slate-500 font-medium mt-0.5 truncate">
                                PHP upload_max_filesize
                            </p>
                        </div>

                        <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0 overflow-hidden">
                            <div class="flex items-center justify-between gap-1.5">
                                <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider truncate min-w-0">Sisa Ruang</p>
                                <HardDrive class="h-3.5 w-3.5 text-purple-600 shrink-0" />
                            </div>
                            <p class="text-sm sm:text-lg font-bold text-purple-700 font-mono mt-1 truncate">
                                {{ storageInfo.free_space_gb ? `${storageInfo.free_space_gb} GB` : 'Tersedia' }}
                            </p>
                            <p class="text-[10px] text-purple-600 font-medium mt-0.5 truncate">
                                Kapasitas hard disk lokal
                            </p>
                        </div>
                    </div>

                    <!-- Kartu Detail Direktori & Uji I/O -->
                    <div class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-3 w-full min-w-0 overflow-hidden">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                            <h3 class="font-bold text-xs sm:text-sm text-slate-900 flex items-center gap-2 min-w-0">
                                <FolderKanban class="h-4 w-4 text-blue-600 shrink-0" />
                                <span class="break-words">Status Kesehatan Direktori Storage Lokal</span>
                            </h3>
                            <span class="text-[10px] px-2 py-0.5 rounded-md font-bold bg-blue-50 text-blue-700 border border-blue-200 shrink-0">
                                Mode Lokal Aktif
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 text-xs w-full min-w-0">
                            <div class="p-2.5 sm:p-3 bg-slate-50 rounded-lg border border-slate-200 flex items-center justify-between gap-2 min-w-0">
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-800 text-[11px] truncate">storage/app</p>
                                    <p class="text-[10px] text-slate-500 break-words">Arsip data, cadangan, database pangan</p>
                                </div>
                                <span :class="['px-1.5 py-0.5 rounded text-[10px] font-bold shrink-0', storageInfo.is_app_writable ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800']">
                                    {{ storageInfo.is_app_writable ? 'Writable' : 'Locked' }}
                                </span>
                            </div>

                            <div class="p-2.5 sm:p-3 bg-slate-50 rounded-lg border border-slate-200 flex items-center justify-between gap-2 min-w-0">
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-800 text-[11px] truncate">storage/logs</p>
                                    <p class="text-[10px] text-slate-500 break-words">Log aplikasi, transaksi & AI prompt</p>
                                </div>
                                <span :class="['px-1.5 py-0.5 rounded text-[10px] font-bold shrink-0', storageInfo.is_logs_writable ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800']">
                                    {{ storageInfo.is_logs_writable ? 'Writable' : 'Locked' }}
                                </span>
                            </div>

                            <div class="p-2.5 sm:p-3 bg-slate-50 rounded-lg border border-slate-200 flex items-center justify-between gap-2 min-w-0">
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-800 text-[11px] truncate">storage/framework</p>
                                    <p class="text-[10px] text-slate-500 break-words">Cache sesi, view & struktur internal</p>
                                </div>
                                <span :class="['px-1.5 py-0.5 rounded text-[10px] font-bold shrink-0', storageInfo.is_framework_writable ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800']">
                                    {{ storageInfo.is_framework_writable ? 'Writable' : 'Locked' }}
                                </span>
                            </div>
                        </div>

                        <!-- Hasil Uji I/O Lokal -->
                        <div
                            v-if="storageTestResult"
                            :class="[
                                'p-2.5 rounded-lg border text-xs animate-in fade-in',
                                storageTestResult.success ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900',
                            ]"
                        >
                            <div class="flex items-center gap-1.5 font-bold mb-0.5">
                                <CheckCircle2 v-if="storageTestResult.success" class="h-3.5 w-3.5 text-emerald-600" />
                                <AlertCircle v-else class="h-3.5 w-3.5 text-rose-600" />
                                <span>{{ storageTestResult.message }}</span>
                            </div>
                            <p v-if="storageTestResult.tested_at" class="text-[10px] text-slate-500">
                                Waktu uji: {{ storageTestResult.tested_at }} • Waktu eksekusi: {{ storageTestResult.duration_ms }} ms
                            </p>
                        </div>

                        <!-- Tombol Uji I/O & Simpan Lokal -->
                        <div class="pt-2 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-2.5">
                            <button
                                type="button"
                                @click="runTestStorage"
                                :disabled="isStorageTesting"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="isStorageTesting" class="h-3.5 w-3.5 animate-spin" />
                                <FileCheck v-else class="h-3.5 w-3.5" />
                                <span>{{ isStorageTesting ? 'Menguji Disk Lokal...' : 'Uji Baca & Tulis Disk Lokal' }}</span>
                            </button>

                            <button
                                type="button"
                                @click="submitFormStorage"
                                :disabled="formStorage.processing"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="formStorage.processing" class="h-3.5 w-3.5 animate-spin" />
                                <Save v-else class="h-3.5 w-3.5" />
                                <span>Simpan & Aktifkan Penyimpanan Lokal</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ═══════════════════════════════════════════════════════════════ -->
            <!-- CONTENT TAB 3: MAIL (Google SMTP vs Simulasi Log)                -->
            <!-- ═══════════════════════════════════════════════════════════════ -->
            <div v-if="activeTab === 'mail'" class="space-y-3 sm:space-y-3.5 animate-in fade-in duration-150 w-full min-w-0">
                <ServiceLimitCard
                    title="Limit & Pemakaian Layanan Mail"
                    :badge="formMail.driver === 'smtp' ? (mailInfo.quota?.daily_limit === 2000 ? 'Google Workspace SMTP (2.000/hari)' : 'Gmail SMTP Gratis (500/hari)') : 'Mode Simulasi Log Lokal'"
                    :metrics="mailQuotaMetrics"
                />

                <!-- PILIH MODE MAIL (Google SMTP vs Simulasi Log) -->
                <div class="p-2 sm:p-2.5 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-1.5 w-full min-w-0 overflow-hidden">
                    <span class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider px-1 break-words">
                        PILIH LAYANAN PENGIRIMAN EMAIL (MAIL DRIVER):
                    </span>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 w-full min-w-0">
                        <!-- Opsi 1: Google Mail (SMTP Gratis) -->
                        <button
                            type="button"
                            @click="formMail.driver = 'smtp'"
                            :class="[
                                'p-3 rounded-lg border text-left transition-all flex items-start gap-3 relative cursor-pointer min-w-0 w-full',
                                formMail.driver === 'smtp'
                                    ? 'border-emerald-600 bg-emerald-50/70 text-emerald-950 font-medium ring-1 ring-emerald-600 shadow-2xs'
                                    : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50 text-slate-700',
                            ]"
                        >
                            <div class="p-2 rounded-lg bg-white border border-slate-200 shadow-2xs shrink-0 text-amber-600 mt-0.5">
                                <Mail class="h-4 w-4" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center justify-between gap-1.5">
                                    <span class="text-xs font-bold text-slate-900 break-words">Google Mail (SMTP Gratis)</span>
                                    <span class="text-[9px] px-1.5 py-0.5 rounded font-mono font-bold bg-emerald-100 text-emerald-800 shrink-0">Gmail SMTP</span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5 line-clamp-2">
                                    Kirim notifikasi email otomatis ke petugas & penerima manfaat menggunakan akun Google/Gmail.
                                </p>
                            </div>
                        </button>

                        <!-- Opsi 2: Simulasi Log Lokal -->
                        <button
                            type="button"
                            @click="formMail.driver = 'log'"
                            :class="[
                                'p-3 rounded-lg border text-left transition-all flex items-start gap-3 relative cursor-pointer min-w-0 w-full',
                                formMail.driver === 'log'
                                    ? 'border-emerald-600 bg-emerald-50/70 text-emerald-950 font-medium ring-1 ring-emerald-600 shadow-2xs'
                                    : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50 text-slate-700',
                            ]"
                        >
                            <div class="p-2 rounded-lg bg-white border border-slate-200 shadow-2xs shrink-0 text-slate-600 mt-0.5">
                                <Terminal class="h-4 w-4" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center justify-between gap-1.5">
                                    <span class="text-xs font-bold text-slate-900 break-words">Simulasi Lokal (Log Driver)</span>
                                    <span class="text-[9px] px-1.5 py-0.5 rounded font-mono font-bold bg-slate-100 text-slate-600 shrink-0">Simulasi</span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5 line-clamp-2">
                                    Email tidak dikirim ke internet, melainkan dicatat ke berkas log server untuk keperluan debugging aman.
                                </p>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- ── KONTEN GOOGLE MAIL SMTP FORM ── -->
                <div v-if="formMail.driver === 'smtp'" class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-3.5 w-full min-w-0 overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                        <div class="flex items-center gap-2 min-w-0">
                            <Mail class="h-4 w-4 text-emerald-600 shrink-0" />
                            <h3 class="font-bold text-xs sm:text-sm text-slate-900 break-words">
                                Konfigurasi Google Mail SMTP (Gratis)
                            </h3>
                        </div>
                        <span class="text-[10px] px-2 py-0.5 rounded-md font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0">
                            Global Sistem
                        </span>
                    </div>

                    <!-- Input Grid Variabel Google SMTP -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs w-full">
                        <!-- Host SMTP -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-700">
                                Host SMTP Server <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="formMail.host"
                                type="text"
                                placeholder="smtp.gmail.com"
                                class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                            />
                            <p class="text-[10px] text-slate-400">
                                Server SMTP resmi Google: <code>smtp.gmail.com</code>
                            </p>
                        </div>

                        <!-- Port & Enkripsi -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 min-w-0">
                            <div class="space-y-1 min-w-0">
                                <label class="block text-[11px] font-bold text-slate-700">
                                    Port SMTP <span class="text-rose-500">*</span>
                                </label>
                                <select
                                    v-model="formMail.port"
                                    @change="formMail.encryption = Number(formMail.port) === 465 ? 'ssl' : 'tls'"
                                    class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono bg-white"
                                >
                                    <option :value="587">587 (TLS / Rekomendasi)</option>
                                    <option :value="465">465 (SSL)</option>
                                </select>
                            </div>
                            <div class="space-y-1 min-w-0">
                                <label class="block text-[11px] font-bold text-slate-700">
                                    Protokol Enkripsi
                                </label>
                                <select
                                    v-model="formMail.encryption"
                                    @change="formMail.port = formMail.encryption === 'ssl' ? 465 : 587"
                                    class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono bg-white"
                                >
                                    <option value="tls">TLS (STARTTLS)</option>
                                    <option value="ssl">SSL</option>
                                </select>
                            </div>
                        </div>

                        <!-- Alamat Akun Gmail -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-700">
                                Alamat Email Akun Google (Gmail) <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="formMail.username"
                                type="email"
                                placeholder="Contoh: admin.sppg@gmail.com"
                                class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                            />
                            <p class="text-[10px] text-slate-400">
                                Akun Gmail yang digunakan untuk autentikasi pengiriman
                            </p>
                        </div>

                        <!-- Sandi Aplikasi Google (App Password) -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-700">
                                Sandi Aplikasi Google (App Password) <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <input
                                    v-model="formMail.password"
                                    :type="showMailPassword ? 'text' : 'password'"
                                    :placeholder="
                                        props.mailInfo?.smtp_config?.has_password
                                            ? `Tersimpan (${props.mailInfo.smtp_config.password_masked}) - kosongkan jika tidak diubah`
                                            : 'Contoh: abcd efgh ijkl mnop (16 karakter)'
                                    "
                                    class="w-full pl-3 pr-9 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                                />
                                <button
                                    type="button"
                                    @click="showMailPassword = !showMailPassword"
                                    :aria-label="showMailPassword ? 'Sembunyikan sandi SMTP' : 'Tampilkan sandi SMTP'"
                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-600 hover:text-slate-800 cursor-pointer"
                                >
                                    <EyeOff v-if="showMailPassword" class="h-3.5 w-3.5" aria-hidden="true" />
                                    <Eye v-else class="h-3.5 w-3.5" aria-hidden="true" />
                                </button>
                            </div>
                            <p class="text-[10px] text-slate-400">
                                Sandi 16 karakter yang dibuat di menu Keamanan Akun Google
                            </p>
                        </div>

                        <!-- Nama Pengirim (From Name) -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-700">
                                Nama Pengirim (From Name)
                            </label>
                            <input
                                v-model="formMail.from_name"
                                type="text"
                                placeholder="SIPEGE SPPG"
                                class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-medium"
                            />
                            <p class="text-[10px] text-slate-400">
                                Nama instansi/aplikasi yang tertera pada email penerima
                            </p>
                        </div>

                        <!-- Alamat Email Pengirim (From Address) -->
                        <div class="space-y-1">
                            <label class="block text-[11px] font-bold text-slate-700">
                                Alamat Email Pengirim (From Address)
                            </label>
                            <input
                                v-model="formMail.from_address"
                                type="email"
                                placeholder="Sama dengan akun Gmail"
                                class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                            />
                            <p class="text-[10px] text-slate-400">
                                Kosongkan jika ingin sama dengan Alamat Akun Gmail di atas
                            </p>
                        </div>
                    </div>

                    <!-- Opsi Kirim Real Email Saat Test -->
                    <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200 flex items-center gap-2">
                        <input
                            id="check-send-real"
                            v-model="formMail.send_real_email"
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 cursor-pointer"
                        />
                        <label for="check-send-real" class="text-xs text-slate-700 cursor-pointer select-none">
                            <strong>Kirim email uji nyata</strong> ke alamat email Google tersebut saat menekan tombol uji koneksi
                        </label>
                    </div>

                    <!-- Panduan Resmi Google App Password -->
                    <div class="p-3 bg-emerald-50/70 rounded-lg border border-emerald-200/90 text-[11px] text-emerald-950 space-y-1.5">
                        <div class="flex items-center gap-1.5 font-bold text-emerald-900">
                            <ShieldCheck class="h-3.5 w-3.5 text-emerald-700 shrink-0" />
                            <span>Panduan Membuat Sandi Aplikasi (App Password) Akun Google:</span>
                        </div>
                        <ol class="list-decimal list-inside space-y-0.5 text-emerald-900/90 pl-1 text-[11px]">
                            <li>Pastikan Akun Google Anda telah mengaktifkan <strong>Verifikasi 2 Langkah (2-Step Verification)</strong>.</li>
                            <li>Buka tautan resmi Google: <a href="https://myaccount.google.com/apppasswords" target="_blank" class="underline font-bold text-emerald-800 hover:text-emerald-950 inline-flex items-center gap-0.5">myaccount.google.com/apppasswords <ExternalLink class="h-3 w-3" /></a>.</li>
                            <li>Beri nama aplikasi, misal <strong>"SIPEGE"</strong>, lalu klik <strong>Buat (Create)</strong>.</li>
                            <li>Salin <strong>16 karakter sandi aplikasi</strong> yang muncul dan tempelkan ke kolom <em>Sandi Aplikasi Google</em> di atas.</li>
                        </ol>
                    </div>

                    <!-- Hasil Uji Mail -->
                    <div
                        v-if="mailTestResult"
                        :class="[
                            'p-2.5 rounded-lg border text-xs animate-in fade-in',
                            mailTestResult.success ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900',
                        ]"
                    >
                        <div class="flex items-center gap-1.5 font-bold mb-0.5">
                            <CheckCircle2 v-if="mailTestResult.success" class="h-3.5 w-3.5 text-emerald-600" />
                            <AlertCircle v-else class="h-3.5 w-3.5 text-rose-600" />
                            <span>{{ mailTestResult.message }}</span>
                        </div>
                        <p v-if="mailTestResult.tested_at" class="text-[10px] text-slate-500">
                            Waktu verifikasi: {{ mailTestResult.tested_at }} • Latency handshake: {{ mailTestResult.latency_ms }} ms
                        </p>
                    </div>

                    <!-- Tombol Aksi Google Mail -->
                    <div class="pt-3 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-2.5">
                        <button
                            type="button"
                            @click="runTestMail"
                            :disabled="isMailTesting"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="isMailTesting" class="h-3.5 w-3.5 animate-spin" />
                            <Send v-else class="h-3.5 w-3.5" />
                            <span>{{ isMailTesting ? 'Menguji Google SMTP...' : 'Uji Koneksi Google SMTP' }}</span>
                        </button>

                        <button
                            type="button"
                            @click="submitFormMail"
                            :disabled="formMail.processing"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="formMail.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>Simpan Konfigurasi Google Mail</span>
                        </button>
                    </div>
                </div>

                <!-- ── KONTEN SIMULASI LOG LOKAL ── -->
                <div v-else class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-3.5 w-full min-w-0 overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                        <div class="flex items-center gap-2 min-w-0">
                            <Terminal class="h-4 w-4 text-slate-700 shrink-0" />
                            <h3 class="font-bold text-xs sm:text-sm text-slate-900 break-words">
                                Mode Simulasi Log Lokal (Development & Testing)
                            </h3>
                        </div>
                        <span class="text-[10px] px-2 py-0.5 rounded-md font-bold bg-slate-100 text-slate-700 border border-slate-200 shrink-0">
                            Driver: Log
                        </span>
                    </div>

                    <p class="text-xs text-slate-600 leading-relaxed">
                        Dalam mode simulasi, sistem tidak akan mengirimkan email secara riil melalui internet. Seluruh isi email notifikasi (subjek, penerima, dan pesan) akan dicatat ke dalam berkas <code>storage/logs/laravel.log</code>. Cocok digunakan saat dalam tahap pengembangan atau jika tidak memiliki akun email SMTP.
                    </p>

                    <!-- Hasil Uji Log -->
                    <div
                        v-if="mailTestResult"
                        :class="[
                            'p-2.5 rounded-lg border text-xs animate-in fade-in',
                            mailTestResult.success ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900',
                        ]"
                    >
                        <div class="flex items-center gap-1.5 font-bold mb-0.5">
                            <CheckCircle2 v-if="mailTestResult.success" class="h-3.5 w-3.5 text-emerald-600" />
                            <AlertCircle v-else class="h-3.5 w-3.5 text-rose-600" />
                            <span>{{ mailTestResult.message }}</span>
                        </div>
                        <p v-if="mailTestResult.tested_at" class="text-[10px] text-slate-500">
                            Waktu verifikasi: {{ mailTestResult.tested_at }}
                        </p>
                    </div>

                    <!-- Tombol Aksi Mode Log -->
                    <div class="pt-2 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-2.5">
                        <button
                            type="button"
                            @click="runTestMail"
                            :disabled="isMailTesting"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-700 hover:bg-slate-800 text-white font-semibold text-xs shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="isMailTesting" class="h-3.5 w-3.5 animate-spin" />
                            <Terminal v-else class="h-3.5 w-3.5" />
                            <span>{{ isMailTesting ? 'Menguji Log...' : 'Uji Tulis Log Mailer' }}</span>
                        </button>

                        <button
                            type="button"
                            @click="submitFormMail"
                            :disabled="formMail.processing"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="formMail.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>Simpan & Aktifkan Mode Simulasi Log</span>
                        </button>
                    </div>
                </div>

                <!-- ── KONTEN KUSTOMISASI TEMPLATE & PESAN EMAIL PENGGUNA ── -->
                <div class="p-3.5 sm:p-5 rounded-2xl bg-white border border-slate-200 shadow-2xs space-y-4 w-full min-w-0 overflow-hidden">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between border-b border-slate-100 pb-3 gap-3 min-w-0">
                        <div class="flex items-start sm:items-center gap-2.5 min-w-0 flex-1">
                            <div class="h-9 w-9 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-600 flex items-center justify-center shrink-0">
                                <Palette class="h-4.5 w-4.5" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <h3 class="font-bold text-xs sm:text-sm text-slate-900 flex items-center gap-1.5 flex-wrap">
                                    <span>Kustomisasi Format &amp; Isi Pesan Email Pengguna</span>
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase bg-indigo-100 text-indigo-700 shrink-0">HTML Modern</span>
                                </h3>
                                <p class="text-[11px] text-slate-500 break-words">
                                    Atur subjek, teks pembuka, tombol, dan gaya pesan email resmi yang diterima pengguna saat mendaftar atau lupa sandi.
                                </p>
                            </div>
                        </div>

                        <!-- Segmented Switch Tab Template -->
                        <div class="grid grid-cols-2 sm:inline-flex w-full sm:w-auto p-1 rounded-xl bg-slate-100 border border-slate-200 text-[11px] sm:text-xs font-semibold shrink-0">
                            <button
                                type="button"
                                @click="activeTemplateTab = 'verification'"
                                :class="[
                                    'px-2.5 sm:px-3 py-1.5 rounded-lg transition-all flex items-center justify-center gap-1.5 cursor-pointer min-w-0',
                                    activeTemplateTab === 'verification'
                                        ? 'bg-white text-indigo-700 shadow-xs font-bold'
                                        : 'text-slate-600 hover:text-slate-900',
                                ]"
                            >
                                <MailCheck class="h-3.5 w-3.5 shrink-0" />
                                <span class="truncate">Verifikasi</span>
                            </button>
                            <button
                                type="button"
                                @click="activeTemplateTab = 'reset_password'"
                                :class="[
                                    'px-2.5 sm:px-3 py-1.5 rounded-lg transition-all flex items-center justify-center gap-1.5 cursor-pointer min-w-0',
                                    activeTemplateTab === 'reset_password'
                                        ? 'bg-white text-indigo-700 shadow-xs font-bold'
                                        : 'text-slate-600 hover:text-slate-900',
                                ]"
                            >
                                <KeyRound class="h-3.5 w-3.5 shrink-0" />
                                <span class="truncate">Reset Sandi</span>
                            </button>
                        </div>
                    </div>

                    <!-- Layout 2 Kolom: Kiri Editor Form, Kanan Live Pratinjau Tampilan Email -->
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
                        <!-- Kolom Kiri: Form Editor Pesan (7 Kolom) -->
                        <div class="lg:col-span-7 space-y-3.5 min-w-0 w-full">
                            <!-- Info Tag Variabel -->
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/90 text-xs space-y-1.5">
                                <span class="font-bold text-slate-700 flex items-center gap-1.5 text-[11px]">
                                    <Info class="h-3.5 w-3.5 text-amber-600" />
                                    <span>Variabel Tag Dinamis (Otomatis Diisi Sistem):</span>
                                </span>
                                <div class="flex flex-wrap gap-1.5">
                                    <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[10.5px] font-mono font-bold text-indigo-600 select-all">{nama}</span>
                                    <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[10.5px] font-mono font-bold text-indigo-600 select-all">{email}</span>
                                    <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[10.5px] font-mono font-bold text-indigo-600 select-all">{link_aksi}</span>
                                    <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[10.5px] font-mono font-bold text-indigo-600 select-all">{nama_aplikasi}</span>
                                    <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[10.5px] font-mono font-bold text-indigo-600 select-all">{waktu_kedaluwarsa}</span>
                                </div>
                            </div>

                            <!-- Subjek Email -->
                            <div class="space-y-1">
                                <label class="block text-[11px] font-bold text-slate-700">Subjek Email (Email Subject)</label>
                                <input
                                    v-model="formMail.templates[activeTemplateTab].subject"
                                    type="text"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 text-xs font-semibold text-slate-800"
                                />
                            </div>

                            <!-- Judul Header Kartu -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div class="space-y-1">
                                    <label class="block text-[11px] font-bold text-slate-700">Judul Header Email</label>
                                    <input
                                        v-model="formMail.templates[activeTemplateTab].heading"
                                        type="text"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 text-xs font-semibold text-slate-800"
                                    />
                                </div>
                                <div class="space-y-1">
                                    <label class="block text-[11px] font-bold text-slate-700">Sub-Judul Instansi / Banner</label>
                                    <input
                                        v-model="formMail.templates[activeTemplateTab].subheading"
                                        type="text"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 text-xs font-medium text-slate-800"
                                    />
                                </div>
                            </div>

                            <!-- Salam Pembuka -->
                            <div class="space-y-1">
                                <label class="block text-[11px] font-bold text-slate-700">Salam Pembuka</label>
                                <input
                                    v-model="formMail.templates[activeTemplateTab].greeting"
                                    type="text"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 text-xs font-semibold text-slate-800"
                                />
                            </div>

                            <!-- Isi Pesan Utama -->
                            <div class="space-y-1">
                                <label class="block text-[11px] font-bold text-slate-700">Isi Pesan Utama</label>
                                <textarea
                                    v-model="formMail.templates[activeTemplateTab].body"
                                    rows="3"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 text-xs font-normal text-slate-800 leading-relaxed resize-y"
                                ></textarea>
                            </div>

                            <!-- Teks Tombol Aksi (CTA) -->
                            <div class="space-y-1">
                                <label class="block text-[11px] font-bold text-slate-700">Teks Tombol Aksi (Tombol Verifikasi / Reset)</label>
                                <input
                                    v-model="formMail.templates[activeTemplateTab].button_text"
                                    type="text"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 text-xs font-bold text-indigo-700"
                                />
                            </div>

                            <!-- Catatan Keamanan / Kadaluwarsa -->
                            <div class="space-y-1">
                                <label class="block text-[11px] font-bold text-slate-700">Catatan Keamanan & Masa Berlaku Tautan</label>
                                <textarea
                                    v-model="formMail.templates[activeTemplateTab].footer_note"
                                    rows="2"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 text-xs text-amber-900 bg-amber-50/40 leading-relaxed resize-y"
                                ></textarea>
                            </div>

                            <div class="pt-2 flex flex-col-reverse sm:flex-row sm:items-center justify-between gap-2.5">
                                <button
                                    type="button"
                                    @click="resetTemplateToDefault(activeTemplateTab)"
                                    class="w-full sm:w-auto justify-center text-xs font-semibold text-slate-500 hover:text-slate-800 flex items-center gap-1 py-2 sm:py-0 cursor-pointer"
                                >
                                    <RotateCcw class="h-3.5 w-3.5 shrink-0" />
                                    <span>Kembalikan Teks ke Standar</span>
                                </button>

                                <button
                                    type="button"
                                    @click="submitFormMail"
                                    :disabled="formMail.processing"
                                    class="w-full sm:w-auto justify-center inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-md shadow-emerald-600/20 cursor-pointer disabled:opacity-50"
                                >
                                    <Loader2 v-if="formMail.processing" class="h-3.5 w-3.5 animate-spin" />
                                    <Save v-else class="h-3.5 w-3.5" />
                                    <span>Simpan Format Template Ini</span>
                                </button>
                            </div>
                        </div>

                        <!-- Kolom Kanan: Pratinjau Tampilan Email Nyata (5 Kolom) -->
                        <div class="lg:col-span-5 space-y-3.5 lg:sticky lg:top-4 min-w-0 w-full">
                            <div class="flex flex-wrap items-center justify-between gap-1.5">
                                <span class="text-xs font-bold text-slate-700 flex items-center gap-1.5 min-w-0">
                                    <Eye class="h-3.5 w-3.5 text-indigo-600 shrink-0" />
                                    <span class="truncate">Pratinjau Tampilan Email Pengguna:</span>
                                </span>
                                <span class="text-[10px] text-slate-400 font-mono shrink-0">Live HTML Preview</span>
                            </div>

                            <!-- Simulated Real HTML Email Card -->
                            <div class="rounded-2xl border border-slate-200 shadow-md overflow-hidden bg-slate-50 text-slate-800 text-xs w-full min-w-0">
                                <!-- Email Top Info Header (Subject & Sender) -->
                                <div class="bg-slate-100 p-2.5 border-b border-slate-200 text-[10.5px] space-y-0.5 font-mono">
                                    <div class="text-slate-500 truncate"><strong>Dari:</strong> {{ formMail.from_name || 'SIPEGE SPPG' }} &lt;{{ formMail.from_address || formMail.username || 'admin@sppg.id' }}&gt;</div>
                                    <div class="text-slate-800 font-bold truncate"><strong>Subjek:</strong> {{ formMail.templates[activeTemplateTab].subject }}</div>
                                </div>

                                <!-- Email Body Container -->
                                <div class="p-3 bg-slate-100/60">
                                    <div class="rounded-xl overflow-hidden bg-white border border-slate-200/90 shadow-2xs">
                                        <!-- Header Email -->
                                        <div class="bg-indigo-700 p-4 text-center text-white">
                                            <div class="inline-block px-3 py-1 rounded-xl bg-white/20 border border-white/30 text-xs font-black tracking-wider uppercase mb-1">
                                                SIPEGE
                                            </div>
                                            <div class="text-[10px] text-indigo-100 font-medium">
                                                {{ formMail.templates[activeTemplateTab].subheading }}
                                            </div>
                                            <div class="text-sm font-bold mt-1 text-white">
                                                {{ formMail.templates[activeTemplateTab].heading }}
                                            </div>
                                        </div>

                                        <!-- Content Body -->
                                        <div class="p-4 space-y-3">
                                            <div class="font-bold text-slate-900 text-xs">
                                                {{ formMail.templates[activeTemplateTab].greeting.replace('{nama}', $page.props.auth?.user?.nama || 'Budi Santoso') }}
                                            </div>
                                            <p class="text-[11.5px] text-slate-600 leading-relaxed whitespace-pre-line">
                                                {{ formMail.templates[activeTemplateTab].body }}
                                            </p>

                                            <!-- CTA Button -->
                                            <div class="text-center py-2">
                                                <span class="inline-block px-5 py-2.5 rounded-xl bg-indigo-600 text-white font-bold text-xs shadow-sm cursor-pointer">
                                                    {{ formMail.templates[activeTemplateTab].button_text }}
                                                </span>
                                            </div>

                                            <!-- Fallback Box -->
                                            <div class="p-2 rounded-lg bg-slate-50 border border-slate-200 text-[10px] text-slate-500 break-all leading-tight">
                                                Tautan cadangan: <span class="text-indigo-600 underline cursor-pointer">https://dev.sipege.site/auth/link-sample</span>
                                            </div>

                                            <!-- Notice Box -->
                                            <div class="p-2.5 rounded-lg bg-amber-50 border border-amber-200 text-[10.5px] text-amber-900 leading-tight">
                                                <strong>Catatan:</strong> {{ formMail.templates[activeTemplateTab].footer_note.replace('{waktu_kedaluwarsa}', '60 menit') }}
                                            </div>
                                        </div>

                                        <!-- Footer Note -->
                                        <div class="p-3 bg-slate-50 border-t border-slate-100 text-center text-[9.5px] text-slate-400">
                                            Email ini dikirim otomatis oleh <strong>SIPEGE</strong>.<br>
                                            &copy; {{ new Date().getFullYear() }} Badan Gizi Nasional Republik Indonesia.
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Box Uji Kirim Pratinjau Email Nyata ke Inbox Admin -->
                            <div class="p-3.5 rounded-xl bg-indigo-50/60 border border-indigo-100 space-y-2 min-w-0">
                                <span class="text-[11px] font-bold text-indigo-950 flex items-center gap-1.5">
                                    <Send class="h-3.5 w-3.5 text-indigo-600 shrink-0" />
                                    <span class="break-words">Uji Kirim Email Pratinjau Ini ke Inbox:</span>
                                </span>
                                <div class="flex flex-col sm:flex-row gap-1.5 min-w-0">
                                    <input
                                        v-model="previewTargetEmail"
                                        type="email"
                                        placeholder="Ketik email penerima uji..."
                                        aria-label="Email penerima uji pratinjau"
                                        class="w-full min-w-0 sm:flex-1 px-2.5 py-1.5 rounded-lg border border-indigo-200 bg-white text-xs font-mono text-slate-800 focus-visible:outline-none focus:ring-1 focus:ring-indigo-500"
                                    />
                                    <button
                                        type="button"
                                        @click="runSendTemplatePreview"
                                        :disabled="isSendingTemplatePreview"
                                        class="w-full sm:w-auto justify-center px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs flex items-center gap-1 shadow-xs cursor-pointer disabled:opacity-50 shrink-0"
                                    >
                                        <Loader2 v-if="isSendingTemplatePreview" class="h-3.5 w-3.5 animate-spin" />
                                        <Send v-else class="h-3.5 w-3.5" />
                                        <span>Kirim Uji</span>
                                    </button>
                                </div>

                                <div
                                    v-if="templatePreviewResult"
                                    :class="[
                                        'p-2 rounded-lg text-[11px] border',
                                        templatePreviewResult.success ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-rose-50 text-rose-800 border-rose-200',
                                    ]"
                                >
                                    {{ templatePreviewResult.message }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ═══════════════════════════════════════════════════════════════ -->
            <!-- CONTENT TAB 4: AI PLATFORM & API KEY                            -->
            <!-- ═══════════════════════════════════════════════════════════════ -->
            <div v-if="activeTab === 'ai'" class="space-y-3 sm:space-y-3.5 animate-in fade-in duration-150 w-full min-w-0">
                <!-- 4 KARTU METRIK KPI RINGKASAN STATUS AI (2 Kolom di HP, 4 Kolom di Desktop) -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 sm:gap-3 w-full min-w-0">
                    <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0 overflow-hidden">
                        <div class="flex items-center justify-between gap-1.5">
                            <p class="text-[10px] sm:text-[11px] font-medium text-slate-600 uppercase tracking-wider truncate min-w-0">Platform AI Aktif</p>
                            <Server class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                        </div>
                        <p class="text-sm sm:text-lg font-bold text-slate-900 mt-1 truncate">
                            {{ activeConfigSummary.platformName }}
                        </p>
                        <p class="text-[10px] text-emerald-700 font-medium mt-0.5 truncate">
                            Oleh {{ activeConfigSummary.company }}
                        </p>
                    </div>

                    <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0 overflow-hidden">
                        <div class="flex items-center justify-between gap-1.5">
                            <p class="text-[10px] sm:text-[11px] font-medium text-slate-600 uppercase tracking-wider truncate min-w-0">Status Koneksi</p>
                            <Activity class="h-3.5 w-3.5 text-amber-600 shrink-0" />
                        </div>
                        <div class="flex items-center gap-1.5 mt-1 min-w-0">
                            <span
                                :class="[
                                    'h-2 w-2 rounded-xs shrink-0',
                                    isAiActiveAndConnected ? 'bg-emerald-500' : 'bg-amber-500',
                                ]"
                            ></span>
                            <span class="text-sm sm:text-lg font-bold text-slate-900 truncate">
                                {{ isAiActiveAndConnected ? "Terhubung" : "Belum Dites" }}
                            </span>
                        </div>
                        <p class="text-[10px] text-slate-600 font-medium mt-0.5 truncate">
                            Validasi token &amp; respon endpoint
                        </p>
                    </div>

                    <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0 overflow-hidden">
                        <div class="flex items-center justify-between gap-1.5">
                            <p class="text-[10px] sm:text-[11px] font-medium text-slate-600 uppercase tracking-wider truncate min-w-0">Model LLM</p>
                            <Sliders class="h-3.5 w-3.5 text-indigo-600 shrink-0" />
                        </div>
                        <p class="text-xs sm:text-sm font-bold text-slate-900 truncate font-mono mt-1">
                            {{ activeConfigSummary.activeModel }}
                        </p>
                        <p class="text-[10px] text-indigo-600 font-medium mt-0.5 truncate">
                            Target eksekusi inferensi
                        </p>
                    </div>

                    <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0 overflow-hidden">
                        <div class="flex items-center justify-between gap-1.5">
                            <p class="text-[10px] sm:text-[11px] font-medium text-slate-500 uppercase tracking-wider truncate min-w-0">Verifikasi Akhir</p>
                            <Clock class="h-3.5 w-3.5 text-slate-600 shrink-0" />
                        </div>
                        <p class="text-xs sm:text-sm font-bold text-slate-900 mt-1 truncate">
                            {{ activeConfigSummary.lastTested }}
                        </p>
                        <p class="text-[10px] text-slate-500 font-medium mt-0.5 truncate">
                            Riwayat pengujian koneksi live
                        </p>
                    </div>
                </div>

                <ServiceLimitCard
                    :title="`Limit & Pemakaian AI (${selectedAiProviderObj.name || 'Platform AI'})`"
                    :badge="aiUsageByProvider?.[selectedProviderId]?.tier_label || 'Standar API'"
                    :metrics="aiQuotaMetrics"
                />

                <!-- TAB SELECTOR PLATFORM AI (Rata Kiri Kanan Penuh, Tanpa Ada yang Berdiri Sendiri) -->
                <div class="p-2 sm:p-2.5 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-1.5 w-full min-w-0 overflow-hidden">
                    <span class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider px-1 break-words">
                        Pilih Penyedia Layanan Kecerdasan Buatan (AI Provider):
                    </span>

                    <div class="flex flex-wrap gap-1.5 w-full min-w-0">
                        <button
                            v-for="prov in supportedProviders"
                            :key="prov.id"
                            type="button"
                            @click="syncFormWithProvider(prov.id)"
                            :class="[
                                'p-2 sm:p-2.5 rounded-lg border text-center transition-all flex flex-col items-center justify-center gap-0.5 relative cursor-pointer text-xs flex-1 min-w-[calc(50%-0.375rem)] lg:min-w-0 overflow-hidden',
                                selectedProviderId === prov.id
                                    ? 'border-emerald-600 bg-emerald-50/70 text-emerald-900 font-bold ring-1 ring-emerald-600 shadow-2xs'
                                    : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50 text-slate-700',
                            ]"
                        >
                            <span
                                v-if="savedConfigs[prov.id]?.is_active"
                                class="absolute top-1 right-1 h-1.5 w-1.5 rounded-xs bg-emerald-500 ring-1 ring-white"
                                title="Platform Aktif"
                            ></span>

                            <span class="text-xs font-bold leading-tight truncate w-full">
                                {{ prov.name }}
                            </span>
                            <span class="text-[10px] text-slate-600 font-normal leading-tight truncate w-full">
                                {{ prov.company }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- KARTU FORM KONFIGURASI API KEY -->
                <form @submit.prevent="submitFormAi" class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-3.5 w-full min-w-0 overflow-hidden">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3 min-w-0">
                        <div class="flex items-start sm:items-center gap-2.5 min-w-0 flex-1">
                            <div class="p-1.5 rounded-lg bg-emerald-50 text-emerald-600 border border-emerald-100 shrink-0">
                                <KeyRound class="h-4 w-4" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <h3 class="font-bold text-xs sm:text-sm text-slate-900 break-words">
                                    Konfigurasi Token API: {{ selectedProviderMeta.name }}
                                </h3>
                                <p class="text-[11px] text-slate-500 break-words">
                                    Token API disimpan di database secara global untuk semua pengguna SIPEGE.
                                </p>
                            </div>
                        </div>

                        <a
                            :href="selectedProviderMeta.docs_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-600 hover:text-emerald-700 hover:underline shrink-0 max-w-full break-words"
                        >
                            <span>Dapatkan API Key {{ selectedProviderMeta.name }}</span>
                            <ExternalLink class="h-3.5 w-3.5 shrink-0" />
                        </a>
                    </div>

                    <!-- Input API Key -->
                    <div class="space-y-1.5">
                        <label class="block text-xs font-bold text-slate-700">
                            Kunci API (API Key / Token)
                        </label>
                        <div class="relative">
                            <input
                                v-model="formAi.api_key"
                                :type="showApiKey ? 'text' : 'password'"
                                :placeholder="savedConfigs[selectedProviderId]?.has_api_key ? `Tersimpan (${savedConfigs[selectedProviderId].api_key_masked}) - kosongkan jika tidak diubah` : selectedProviderMeta.key_placeholder"
                                class="w-full pl-3 pr-20 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                            />
                            <div class="absolute right-2 top-1/2 -translate-y-1/2 flex items-center gap-1">
                                <span v-if="isDebouncing" class="text-[10px] text-slate-500 flex items-center gap-1">
                                    <Loader2 class="h-3 w-3 animate-spin" />
                                </span>
                                <button
                                    type="button"
                                    @click="showApiKey = !showApiKey"
                                    aria-label="Tampilkan atau sembunyikan kunci API"
                                    class="p-1 text-slate-500 hover:text-slate-700 cursor-pointer"
                                >
                                    <EyeOff v-if="showApiKey" class="h-3.5 w-3.5" />
                                    <Eye v-else class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Pilihan Model Mode -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <div class="space-y-1.5 min-w-0">
                            <label class="block text-xs font-bold text-slate-700">
                                Mode Pemilihan Model AI
                            </label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs min-w-0">
                                <button
                                    type="button"
                                    @click="modelMode = 'auto'; formAi.model = 'auto'"
                                    :class="[
                                        'px-3 py-2 rounded-lg border text-center font-semibold transition-all cursor-pointer leading-snug',
                                        modelMode === 'auto'
                                            ? 'bg-emerald-50 border-emerald-500 text-emerald-900 shadow-2xs'
                                            : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50',
                                    ]"
                                >
                                    Otomatis (Direkomendasikan)
                                </button>
                                <button
                                    type="button"
                                    @click="modelMode = 'custom'"
                                    :class="[
                                        'px-3 py-2 rounded-lg border text-center font-semibold transition-all cursor-pointer leading-snug',
                                        modelMode === 'custom'
                                            ? 'bg-emerald-50 border-emerald-500 text-emerald-900 shadow-2xs'
                                            : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50',
                                    ]"
                                >
                                    Pilih Manual (Kustom)
                                </button>
                            </div>
                        </div>

                        <!-- Dropdown Model Kustom -->
                        <div v-if="modelMode === 'custom'" class="space-y-1.5">
                            <label class="block text-xs font-bold text-slate-700">
                                Nama / Versi Model
                            </label>
                            <select
                                v-if="liveModels.length > 0"
                                v-model="formAi.model"
                                class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                            >
                                <option v-for="m in liveModels" :key="m.id" :value="m.id">
                                    {{ m.name }}
                                </option>
                            </select>
                            <input
                                v-else
                                v-model="formAi.model"
                                type="text"
                                :placeholder="selectedProviderMeta.default_model"
                                class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                            />
                        </div>
                    </div>

                    <!-- Status Test Realtime AI -->
                    <div
                        v-if="aiTestResult"
                        :class="[
                            'p-2.5 rounded-lg border text-xs animate-in fade-in',
                            aiTestResult.success ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900',
                        ]"
                    >
                        <div class="flex items-center gap-1.5 font-bold mb-0.5">
                            <CheckCircle2 v-if="aiTestResult.success" class="h-3.5 w-3.5 text-emerald-600" />
                            <AlertCircle v-else class="h-3.5 w-3.5 text-rose-600" />
                            <span>{{ aiTestResult.message }}</span>
                        </div>
                    </div>

                    <!-- Checkbox Jadikan Platform Aktif -->
                    <div class="pt-2 border-t border-slate-100 flex items-center justify-between">
                        <label class="flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer select-none">
                            <input
                                v-model="formAi.is_active"
                                type="checkbox"
                                class="h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                            />
                            <span>Gunakan platform ini sebagai engine AI operasional utama sistem</span>
                        </label>
                    </div>

                    <!-- Tombol Aksi Form AI -->
                    <div class="flex flex-col sm:flex-row items-center justify-between gap-2.5 pt-2">
                        <button
                            type="button"
                            @click="runTestAiConnection(true)"
                            :disabled="isAiTesting || (!formAi.api_key && !savedConfigs[selectedProviderId]?.has_api_key)"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg border border-slate-200 hover:bg-slate-50 text-slate-700 font-semibold text-xs transition-colors cursor-pointer disabled:opacity-40"
                        >
                            <Loader2 v-if="isAiTesting" class="h-3.5 w-3.5 animate-spin" />
                            <RefreshCw v-else class="h-3.5 w-3.5 text-amber-600" />
                            <span>{{ isAiTesting ? 'Menguji Token Live...' : 'Uji Koneksi Token' }}</span>
                        </button>

                        <button
                            type="submit"
                            :disabled="formAi.processing"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="formAi.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>Simpan Konfigurasi AI</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- ═══════════════════════════════════════════════════════════════ -->
            <!-- CONTENT TAB 5: FATSECRET PLATFORM API (GIZI)                    -->
            <!-- ═══════════════════════════════════════════════════════════════ -->
            <div v-if="activeTab === 'fatsecret'" class="space-y-3 sm:space-y-3.5 animate-in fade-in duration-150 w-full min-w-0">
                <div class="grid grid-cols-2 lg:grid-cols-3 gap-2.5 sm:gap-3 w-full">
                    <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0">
                        <span class="text-[10.5px] sm:text-[11px] font-bold uppercase tracking-wider text-slate-500 block">Mode Integrasi</span>
                        <div class="flex items-center gap-1.5 mt-1">
                            <span
                                :class="[
                                    'h-2 w-2 rounded-full shrink-0',
                                    isFatsecretActiveAndConnected ? 'bg-emerald-500' : 'bg-slate-400',
                                ]"
                            ></span>
                            <span class="font-bold text-xs sm:text-sm text-slate-900 truncate">
                                {{ formFatsecret.is_active ? 'Live OAuth 2.0 + Katalog Lokal' : 'Katalog Lokal Saja' }}
                            </span>
                        </div>
                        <p class="text-[10px] sm:text-[11px] text-slate-500 mt-0.5 truncate">
                            {{ formFatsecret.is_active ? 'Pencarian langsung ke platform.fatsecret.com' : 'Fallback aman ke katalog lokal' }}
                        </p>
                    </div>

                    <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs min-w-0">
                        <span class="text-[10.5px] sm:text-[11px] font-bold uppercase tracking-wider text-slate-500 block">Status API Live</span>
                        <div class="font-bold text-xs sm:text-sm mt-1 truncate" :class="formFatsecret.status_koneksi === 'terhubung' ? 'text-emerald-700' : formFatsecret.status_koneksi === 'gagal' ? 'text-rose-700' : 'text-slate-800'">
                            {{ formFatsecret.status_koneksi === 'terhubung' ? 'Terhubung' : formFatsecret.status_koneksi === 'gagal' ? 'Gagal / Terblokir IP' : 'Belum Dites' }}
                        </div>
                        <p class="text-[10px] sm:text-[11px] text-slate-500 mt-0.5 truncate">
                            {{ props.fatsecretInfo?.last_tested_at ? `Dicek: ${props.fatsecretInfo.last_tested_at}` : 'Uji koneksi untuk verifikasi OAuth & IP' }}
                        </p>
                    </div>

                    <div class="p-3 sm:p-3.5 rounded-xl bg-white border border-slate-200 shadow-2xs col-span-2 lg:col-span-1 min-w-0">
                        <span class="text-[10.5px] sm:text-[11px] font-bold uppercase tracking-wider text-slate-500 block">Katalog Pangan Lokal</span>
                        <div class="font-bold text-xs sm:text-sm text-slate-900 mt-1">
                            {{ fmtNum(props.fatsecretInfo?.local_catalog_count || 0) }} Bahan
                        </div>
                        <p class="text-[10px] sm:text-[11px] text-slate-500 mt-0.5 truncate">
                            Selalu tersedia sebagai cadangan jika API offline
                        </p>
                    </div>
                </div>

                <form @submit.prevent="submitFormFatsecret" class="p-3.5 sm:p-4 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-3.5 w-full min-w-0 overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                        <div class="flex items-center gap-2 min-w-0">
                            <Utensils class="h-4 w-4 text-emerald-600 shrink-0" />
                            <h3 class="font-bold text-xs sm:text-sm text-slate-900 break-words">
                                Kredensial FatSecret Platform API (OAuth 2.0)
                            </h3>
                        </div>
                        <label class="inline-flex items-center gap-2 cursor-pointer text-xs font-bold text-slate-700 select-none">
                            <input
                                v-model="formFatsecret.is_active"
                                type="checkbox"
                                class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 h-4 w-4 cursor-pointer"
                            />
                            <span>Aktifkan Live API</span>
                        </label>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs w-full">
                        <div class="space-y-1">
                            <label for="fatsecret-client-id" class="block text-[11px] font-bold text-slate-700">
                                Client ID <span v-if="formFatsecret.is_active" class="text-rose-500">*</span>
                            </label>
                            <input
                                id="fatsecret-client-id"
                                v-model="formFatsecret.client_id"
                                type="text"
                                placeholder="Masukkan OAuth 2.0 Client ID FatSecret"
                                class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                            />
                            <p v-if="formFatsecret.errors.client_id" class="text-[11px] text-rose-600 font-medium">
                                {{ formFatsecret.errors.client_id }}
                            </p>
                            <p class="text-[10px] text-slate-500">
                                Didapatkan dari portal developer <a href="https://platform.fatsecret.com/" target="_blank" rel="noopener" class="text-emerald-700 underline hover:text-emerald-800">platform.fatsecret.com</a>
                            </p>
                        </div>

                        <div class="space-y-1">
                            <label for="fatsecret-client-secret" class="block text-[11px] font-bold text-slate-700">
                                Client Secret <span v-if="formFatsecret.is_active" class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <input
                                    id="fatsecret-client-secret"
                                    v-model="formFatsecret.client_secret"
                                    :type="showFatsecretSecret ? 'text' : 'password'"
                                    :placeholder="
                                        props.fatsecretInfo?.has_client_secret
                                            ? `Tersimpan (${props.fatsecretInfo.client_secret_masked})`
                                            : 'Masukkan OAuth 2.0 Client Secret FatSecret'
                                    "
                                    class="w-full pl-3 pr-9 py-2 rounded-lg border border-slate-200 focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 text-xs font-mono"
                                />
                                <button
                                    type="button"
                                    @click="showFatsecretSecret = !showFatsecretSecret"
                                    :aria-label="showFatsecretSecret ? 'Sembunyikan Client Secret FatSecret' : 'Tampilkan Client Secret FatSecret'"
                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-600 hover:text-slate-800 cursor-pointer"
                                >
                                    <EyeOff v-if="showFatsecretSecret" class="h-3.5 w-3.5" aria-hidden="true" />
                                    <Eye v-else class="h-3.5 w-3.5" aria-hidden="true" />
                                </button>
                            </div>
                            <p class="text-[10px] text-slate-500">
                                Disimpan di Pengaturan Layanan (database), bukan file .env
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="fatsecretTestResult"
                        :class="[
                            'p-2.5 rounded-lg border text-xs animate-in fade-in',
                            fatsecretTestResult.success ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900',
                        ]"
                    >
                        <div class="flex items-start gap-1.5 font-bold">
                            <CheckCircle2 v-if="fatsecretTestResult.success" class="h-3.5 w-3.5 text-emerald-600 shrink-0 mt-0.5" />
                            <AlertCircle v-else class="h-3.5 w-3.5 text-rose-600 shrink-0 mt-0.5" />
                            <span>{{ fatsecretTestResult.message }}</span>
                        </div>
                        <p v-if="fatsecretTestResult.tested_at" class="text-[10px] text-slate-600 mt-1">
                            Waktu verifikasi: {{ fatsecretTestResult.tested_at }}
                            <span v-if="fatsecretTestResult.latency_ms"> • Latency: {{ fatsecretTestResult.latency_ms }} ms</span>
                        </p>
                    </div>

                    <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-[11px] text-slate-700 leading-relaxed">
                        Pencarian bahan makanan pada modul <strong>Gizi</strong> otomatis menggunakan katalog lokal ({{ fmtNum(props.fatsecretInfo?.local_catalog_count || 0) }} item) bila FatSecret Live API belum dikonfigurasi, dinonaktifkan, atau dibatasi oleh IP Restriction.
                    </div>

                    <div class="pt-3 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-2.5">
                        <button
                            type="button"
                            @click="runTestFatsecret"
                            :disabled="isFatsecretTesting"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="isFatsecretTesting" class="h-3.5 w-3.5 animate-spin" />
                            <RefreshCw v-else class="h-3.5 w-3.5" />
                            <span>{{ isFatsecretTesting ? 'Menguji FatSecret API...' : 'Uji Koneksi FatSecret' }}</span>
                        </button>

                        <button
                            type="submit"
                            :disabled="formFatsecret.processing"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-2xs transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="formFatsecret.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>Simpan Konfigurasi FatSecret</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ─── MODAL IMPOR KONFIGURASI LAYANAN (JSON) ─────────────────── -->
        <Teleport to="body">
            <div
                v-if="isImportModalOpen"
                role="dialog"
                aria-modal="true"
                aria-labelledby="import-layanan-title"
                tabindex="-1"
                @keydown.esc="closeImportModal"
                class="fixed inset-0 z-[9999] flex items-center justify-center p-2.5 sm:p-4 overflow-y-auto"
            >
                <div
                    class="fixed inset-0 bg-slate-950/60"
                    @click="closeImportModal"
                ></div>

                <div class="relative z-10 w-full max-w-lg max-h-[92dvh] flex flex-col rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden my-auto">
                    <div class="px-4 sm:px-5 py-3.5 sm:py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3 shrink-0">
                        <div class="flex items-center gap-2.5">
                            <div class="h-9 w-9 rounded-lg bg-emerald-100 text-emerald-700 border border-emerald-200 flex items-center justify-center shrink-0">
                                <Upload class="h-4 w-4" aria-hidden="true" />
                            </div>
                            <div>
                                <h2 id="import-layanan-title" class="text-sm font-bold text-slate-900">
                                    Impor Konfigurasi Layanan
                                </h2>
                                <p class="text-xs text-slate-600">
                                    Pulihkan pengaturan Database, Storage, Mail, FatSecret, dan AI dari file JSON.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="closeImportModal"
                            aria-label="Tutup dialog impor layanan"
                            class="h-9 w-9 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 flex items-center justify-center cursor-pointer"
                        >
                            <X class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>

                    <form @submit.prevent="submitImportConfig" class="p-4 sm:p-5 space-y-4 text-xs flex-1 min-h-0 overflow-y-auto">
                        <div class="space-y-1.5">
                            <label for="layanan-import-file" class="block font-bold text-slate-800">
                                Pilih Berkas Konfigurasi (.json) <span class="text-rose-500">*</span>
                            </label>
                            <input
                                id="layanan-import-file"
                                ref="importFileInputRef"
                                type="file"
                                accept=".json,application/json"
                                @change="handleImportFileChange"
                                class="block w-full text-xs text-slate-700 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border file:border-slate-300 file:text-xs file:font-bold file:bg-slate-50 file:text-slate-800 hover:file:bg-slate-100 cursor-pointer border border-slate-300 rounded-xl p-1.5 bg-white"
                            />
                        </div>

                        <div
                            v-if="importParseError || importForm.errors.file"
                            class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 flex items-start gap-2"
                        >
                            <AlertCircle class="h-4 w-4 text-rose-600 shrink-0 mt-0.5" aria-hidden="true" />
                            <span>{{ importParseError || importForm.errors.file }}</span>
                        </div>

                        <div
                            v-if="importPreview"
                            class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 space-y-2"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-emerald-900">
                                    Terdeteksi Layanan dalam Berkas:
                                </span>
                                <span v-if="importPreview.exportedAt" class="text-[10.5px] text-emerald-800 font-mono">
                                    {{ String(importPreview.exportedAt).slice(0, 19).replace('T', ' ') }}
                                </span>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <span
                                    v-for="sec in importPreview.sections"
                                    :key="sec"
                                    class="px-2 py-1 rounded-md bg-white border border-emerald-300 text-emerald-900 font-bold text-[11px]"
                                >
                                    {{ sec }}
                                </span>
                            </div>
                        </div>

                        <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-[11px] leading-relaxed">
                            File ekspor berisi kredensial aktif semua layanan. Pastikan hanya mengimpor berkas tepercaya hasil ekspor resmi SIPEGE.
                        </div>

                        <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-2 border-t border-slate-200">
                            <button
                                type="button"
                                @click="closeImportModal"
                                :disabled="importForm.processing"
                                class="w-full sm:w-auto px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold cursor-pointer text-center"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="!importForm.file || Boolean(importParseError) || importForm.processing"
                                class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer disabled:opacity-50"
                            >
                                <Loader2 v-if="importForm.processing" class="h-3.5 w-3.5 animate-spin shrink-0" />
                                <Upload v-else class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                <span>{{ importForm.processing ? 'Mengimpor...' : 'Impor & Terapkan' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
