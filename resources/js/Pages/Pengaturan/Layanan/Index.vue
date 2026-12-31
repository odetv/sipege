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
const selectedDbTab = ref("cloud");
const showDbPassword = ref(false);

const formDatabase = useForm({
    active_target: "cloud",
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
    driver: "cloud",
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
    driver: "smtp",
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
        formDatabase.active_target = "cloud";
        if (props.databaseInfo?.cloud) {
            Object.assign(formDatabase.cloud, props.databaseInfo.cloud);
        }

        formStorage.driver = "cloud";
        if (props.storageInfo?.r2_config) {
            formStorage.account_id = props.storageInfo.r2_config.account_id || "";
            formStorage.access_key_id = props.storageInfo.r2_config.access_key_id || "";
            formStorage.secret_access_key = props.storageInfo.r2_config.secret_access_key || "";
            formStorage.bucket = props.storageInfo.r2_config.bucket || "";
            formStorage.region = props.storageInfo.r2_config.region || "auto";
            formStorage.endpoint = props.storageInfo.r2_config.endpoint || "";
            formStorage.public_domain = props.storageInfo.r2_config.public_domain || "";
        }

        formMail.driver = "smtp";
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

    return list;
});

const storageQuotaMetrics = computed(() => {
    const q = props.storageInfo?.quota || {};
    const r2 = q.cloud_r2 || {};
    const unit = q.unit_quota;
    const bucketName = q.cloud_bucket_name || formStorage.bucket || "sipege-bucket";

    const list = [
        {
            label: `Cloudflare R2 (${bucketName})`,
            periodBadge: "Siklus Bulanan (Free Tier)",
            usedLabel: r2.used_formatted || "0 B",
            limitLabel: `${r2.limit_formatted || "10 GB"}/bln`,
            remainingLabel: `Sisa ${r2.remaining_formatted || "10 GB"}`,
            percent: Number(r2.percent ?? 0),
            subtext: `${fmtNum(r2.files_count)} berkas aktif (foto WO, lampiran & file migrasi) • Bukan Supabase`,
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
            subtext: "Total pemakaian berkas unit SPPG pada Cloudflare R2",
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
    <Head title="Layanan - SIPEGE" />

    <AppLayout title="Layanan">
        <div class="space-y-5 w-full min-w-0 pb-12">
            <!-- Header Halaman -->
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <Server class="h-5 w-5" aria-hidden="true" />
                    </div>
                    <div class="min-w-0">
                        <h1 class="text-lg font-bold text-slate-900">
                            Layanan
                        </h1>
                        <p class="text-xs text-slate-600">
                            Pengaturan koneksi database, penyimpanan objek, pengiriman email, API gizi, dan penyedia AI. Nilai awal mengikuti berkas <code>.env</code> dan dapat ditimpa langsung dari sini.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a
                        :href="route('admin.pengaturan.layanan.export')"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[38px] px-3.5 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs shadow-2xs transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                        title="Unduh semua konfigurasi layanan sebagai file JSON"
                    >
                        <Download class="h-3.5 w-3.5 text-slate-600" aria-hidden="true" />
                        <span>Ekspor JSON</span>
                    </a>
                    <button
                        type="button"
                        @click="openImportModal"
                        class="inline-flex items-center justify-center gap-1.5 min-h-[38px] px-3.5 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs shadow-xs transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-1"
                        title="Impor semua konfigurasi layanan dari file JSON"
                    >
                        <Upload class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Impor JSON</span>
                    </button>
                </div>
            </div>

            <!-- Navigasi Tab Layanan (Underline Bar) -->
            <nav aria-label="Kategori Layanan" class="border-b border-slate-200 overflow-x-auto">
                <div class="flex items-center gap-1 sm:gap-2 min-w-max">
                    <button
                        type="button"
                        @click="setActiveTab('database')"
                        :aria-current="activeTab === 'database' ? 'page' : undefined"
                        :class="[
                            'inline-flex items-center gap-2 min-h-[44px] px-3.5 text-xs sm:text-sm font-semibold border-b-2 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600',
                            activeTab === 'database'
                                ? 'border-blue-600 text-blue-700'
                                : 'border-transparent text-slate-600 hover:text-slate-900 hover:border-slate-300',
                        ]"
                    >
                        <Database class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>Database</span>
                        <span
                            :class="[
                                'h-2 w-2 rounded-full shrink-0',
                                databaseInfo.status === 'terhubung' ? 'bg-emerald-600' : 'bg-rose-600',
                            ]"
                            :title="databaseInfo.status === 'terhubung' ? 'Terhubung' : 'Terputus'"
                        ></span>
                    </button>

                    <button
                        type="button"
                        @click="setActiveTab('storage')"
                        :aria-current="activeTab === 'storage' ? 'page' : undefined"
                        :class="[
                            'inline-flex items-center gap-2 min-h-[44px] px-3.5 text-xs sm:text-sm font-semibold border-b-2 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600',
                            activeTab === 'storage'
                                ? 'border-blue-600 text-blue-700'
                                : 'border-transparent text-slate-600 hover:text-slate-900 hover:border-slate-300',
                        ]"
                    >
                        <HardDrive class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>Storage</span>
                        <span
                            :class="[
                                'h-2 w-2 rounded-full shrink-0',
                                isStorageActiveAndConnected ? 'bg-emerald-600' : 'bg-rose-600',
                            ]"
                            :title="isStorageActiveAndConnected ? 'Terhubung' : 'Belum terhubung'"
                        ></span>
                    </button>

                    <button
                        type="button"
                        @click="setActiveTab('mail')"
                        :aria-current="activeTab === 'mail' ? 'page' : undefined"
                        :class="[
                            'inline-flex items-center gap-2 min-h-[44px] px-3.5 text-xs sm:text-sm font-semibold border-b-2 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600',
                            activeTab === 'mail'
                                ? 'border-blue-600 text-blue-700'
                                : 'border-transparent text-slate-600 hover:text-slate-900 hover:border-slate-300',
                        ]"
                    >
                        <Mail class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>Mail</span>
                        <span
                            :class="[
                                'h-2 w-2 rounded-full shrink-0',
                                isMailActiveAndConnected ? 'bg-emerald-600' : 'bg-rose-600',
                            ]"
                            :title="isMailActiveAndConnected ? 'Terhubung' : 'Belum terhubung'"
                        ></span>
                    </button>

                    <button
                        type="button"
                        @click="setActiveTab('fatsecret')"
                        :aria-current="activeTab === 'fatsecret' ? 'page' : undefined"
                        :class="[
                            'inline-flex items-center gap-2 min-h-[44px] px-3.5 text-xs sm:text-sm font-semibold border-b-2 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600',
                            activeTab === 'fatsecret'
                                ? 'border-blue-600 text-blue-700'
                                : 'border-transparent text-slate-600 hover:text-slate-900 hover:border-slate-300',
                        ]"
                    >
                        <Utensils class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>FatSecret</span>
                        <span
                            :class="[
                                'h-2 w-2 rounded-full shrink-0',
                                isFatsecretActiveAndConnected ? 'bg-emerald-600' : 'bg-slate-400',
                            ]"
                            :title="isFatsecretActiveAndConnected ? 'Aktif & Terhubung' : 'Mode Katalog Lokal / Belum Dites'"
                        ></span>
                    </button>

                    <button
                        type="button"
                        @click="setActiveTab('ai')"
                        :aria-current="activeTab === 'ai' ? 'page' : undefined"
                        :class="[
                            'inline-flex items-center gap-2 min-h-[44px] px-3.5 text-xs sm:text-sm font-semibold border-b-2 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600',
                            activeTab === 'ai'
                                ? 'border-blue-600 text-blue-700'
                                : 'border-transparent text-slate-600 hover:text-slate-900 hover:border-slate-300',
                        ]"
                    >
                        <Server class="h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>AI</span>
                        <span
                            :class="[
                                'h-2 w-2 rounded-full shrink-0',
                                isAiActiveAndConnected ? 'bg-emerald-600' : 'bg-slate-400',
                            ]"
                            :title="isAiActiveAndConnected ? 'Terhubung' : 'Belum Dites'"
                        ></span>
                    </button>
                </div>
            </nav>

            <!-- TAB 1: DATABASE -->
            <div v-if="activeTab === 'database'" class="space-y-4 w-full min-w-0">
                <div class="rounded-xl bg-white border border-slate-200 grid grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-200 overflow-hidden">
                    <div class="p-3.5 sm:p-4 min-w-0">
                        <span class="block text-xs font-medium text-slate-600">Status Koneksi</span>
                        <div class="mt-1 flex items-center gap-2">
                            <span
                                :class="[
                                    'h-2 w-2 rounded-full shrink-0',
                                    databaseInfo.status === 'terhubung' ? 'bg-emerald-600' : 'bg-rose-600',
                                ]"
                            ></span>
                            <span class="text-sm sm:text-base font-bold text-slate-900 capitalize truncate">
                                {{ databaseInfo.status }}
                            </span>
                        </div>
                    </div>
                    <div class="p-3.5 sm:p-4 min-w-0">
                        <span class="block text-xs font-medium text-slate-600">Latency Respon</span>
                        <span class="mt-1 block text-sm sm:text-base font-bold font-mono text-slate-900 truncate">
                            {{ liveDbLatency }} ms
                        </span>
                    </div>
                    <div class="p-3.5 sm:p-4 min-w-0">
                        <span class="block text-xs font-medium text-slate-600">Mesin Basis Data</span>
                        <span class="mt-1 block text-sm sm:text-base font-bold text-slate-900 truncate">
                            {{ databaseInfo.driver_label }}
                        </span>
                    </div>
                    <div class="p-3.5 sm:p-4 min-w-0">
                        <span class="block text-xs font-medium text-slate-600">Jumlah Tabel</span>
                        <span class="mt-1 block text-sm sm:text-base font-bold font-mono text-slate-900 truncate">
                            {{ databaseInfo.tables_count }} tabel
                        </span>
                    </div>
                </div>

                <ServiceLimitCard
                    title="Kapasitas & Koneksi Basis Data"
                    :badge="databaseInfo.quota?.limit_source || databaseInfo.driver_label"
                    :metrics="databaseQuotaMetrics"
                />

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                    <form @submit.prevent="submitFormDatabase" class="lg:col-span-8 rounded-xl bg-white border border-slate-200 overflow-hidden min-w-0">
                        <div class="px-4 sm:px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 class="text-sm font-bold text-slate-900">
                                    Parameter Database Cloud (Supabase)
                                </h2>
                                <p class="text-xs text-slate-600 mt-0.5">
                                    Konfigurasi koneksi PostgreSQL utama aplikasi.
                                </p>
                            </div>
                            <span
                                class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold border shrink-0"
                                :class="databaseInfo?.config_source === 'db' ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-slate-100 text-slate-700 border-slate-200'"
                            >
                                {{ databaseInfo?.config_source === 'db' ? 'Sumber: Database Layanan' : 'Sumber: .env (Default)' }}
                            </span>
                        </div>

                        <div class="p-4 sm:p-5 space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="space-y-1.5">
                                    <label for="db-driver" class="block text-xs font-semibold text-slate-700">
                                        Driver RDBMS <span class="text-rose-600">*</span>
                                    </label>
                                    <select
                                        id="db-driver"
                                        v-model="activeDbConfig.driver"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs sm:text-sm text-slate-900 font-medium focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600 cursor-pointer"
                                    >
                                        <option value="pgsql">PostgreSQL (pgsql)</option>
                                        <option value="mysql">MySQL / MariaDB (mysql)</option>
                                    </select>
                                </div>

                                <div class="space-y-1.5">
                                    <label for="db-port" class="block text-xs font-semibold text-slate-700">
                                        Port Koneksi <span class="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id="db-port"
                                        v-model="activeDbConfig.port"
                                        type="number"
                                        placeholder="6543"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>

                                <div class="space-y-1.5 sm:col-span-2">
                                    <label for="db-host" class="block text-xs font-semibold text-slate-700">
                                        Host / Alamat Server <span class="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id="db-host"
                                        v-model="activeDbConfig.host"
                                        type="text"
                                        placeholder="aws-0-ap-southeast-1.pooler.supabase.com"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <label for="db-name" class="block text-xs font-semibold text-slate-700">
                                        Nama Database <span class="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id="db-name"
                                        v-model="activeDbConfig.database"
                                        type="text"
                                        placeholder="postgres"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <label for="db-sslmode" class="block text-xs font-semibold text-slate-700">
                                        Mode Enkripsi SSL
                                    </label>
                                    <select
                                        id="db-sslmode"
                                        v-model="activeDbConfig.sslmode"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600 cursor-pointer"
                                    >
                                        <option value="prefer">prefer (Otomatis SSL)</option>
                                        <option value="require">require (Wajib SSL)</option>
                                        <option value="disable">disable (Tanpa SSL)</option>
                                        <option value="allow">allow</option>
                                    </select>
                                </div>

                                <div class="space-y-1.5">
                                    <label for="db-username" class="block text-xs font-semibold text-slate-700">
                                        Username Database <span class="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id="db-username"
                                        v-model="activeDbConfig.username"
                                        type="text"
                                        placeholder="postgres.projectref"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <label for="db-password" class="block text-xs font-semibold text-slate-700">
                                        Kata Sandi Database
                                    </label>
                                    <div class="relative">
                                        <input
                                            id="db-password"
                                            v-model="activeDbConfig.password"
                                            :type="showDbPassword ? 'text' : 'password'"
                                            :placeholder="
                                                databaseInfo.cloud?.has_password
                                                    ? `Tersimpan (${databaseInfo.cloud.password_masked})`
                                                    : 'Masukkan sandi database'
                                            "
                                            class="w-full min-h-[40px] pl-3 pr-10 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                        />
                                        <button
                                            type="button"
                                            @click="showDbPassword = !showDbPassword"
                                            :aria-label="showDbPassword ? 'Sembunyikan sandi database' : 'Tampilkan sandi database'"
                                            class="absolute right-2 top-1/2 -translate-y-1/2 h-8 w-8 flex items-center justify-center rounded text-slate-600 hover:text-slate-900 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                                        >
                                            <EyeOff v-if="showDbPassword" class="h-4 w-4" aria-hidden="true" />
                                            <Eye v-else class="h-4 w-4" aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div
                                v-if="dbTestResult"
                                :class="[
                                    'p-3 rounded-lg border text-xs',
                                    dbTestResult.success ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900',
                                ]"
                            >
                                <div class="flex items-center gap-2 font-semibold">
                                    <CheckCircle2 v-if="dbTestResult.success" class="h-4 w-4 text-emerald-700 shrink-0" aria-hidden="true" />
                                    <AlertCircle v-else class="h-4 w-4 text-rose-700 shrink-0" aria-hidden="true" />
                                    <span>{{ dbTestResult.message }}</span>
                                </div>
                                <p v-if="dbTestResult.tested_at" class="text-[11px] text-slate-700 mt-1">
                                    Waktu tes: {{ dbTestResult.tested_at }} | Latency: {{ dbTestResult.latency_ms }} ms
                                    <template v-if="dbTestResult.tables_count !== undefined">
                                        | Total tabel: {{ dbTestResult.tables_count }}
                                    </template>
                                </p>
                            </div>
                        </div>

                        <div class="px-4 sm:px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5">
                            <button
                                type="button"
                                @click="runTestDatabase"
                                :disabled="isDbTesting"
                                class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-3.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                            >
                                <Loader2 v-if="isDbTesting" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                <Activity v-else class="h-3.5 w-3.5 text-slate-600" aria-hidden="true" />
                                <span>{{ isDbTesting ? 'Menguji Koneksi...' : 'Uji Koneksi' }}</span>
                            </button>

                            <button
                                type="submit"
                                :disabled="formDatabase.processing"
                                class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-4 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-1"
                            >
                                <Loader2 v-if="formDatabase.processing" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                <Save v-else class="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Simpan Konfigurasi Database</span>
                            </button>
                        </div>
                    </form>

                    <aside class="lg:col-span-4 rounded-xl bg-white border border-slate-200 p-4 sm:p-5 space-y-4 min-w-0">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600">
                            Ringkasan Koneksi Aktif
                        </h3>
                        <dl class="space-y-2.5 text-xs">
                            <div class="flex items-start justify-between gap-2 border-b border-slate-100 pb-2">
                                <dt class="text-slate-600">Endpoint</dt>
                                <dd class="font-mono text-slate-900 text-right break-all">
                                    {{ activeDbConfig.host || '-' }}:{{ activeDbConfig.port }}
                                </dd>
                            </div>
                            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2">
                                <dt class="text-slate-600">Database</dt>
                                <dd class="font-mono font-semibold text-slate-900">{{ activeDbConfig.database || '-' }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2">
                                <dt class="text-slate-600">SSL Mode</dt>
                                <dd class="font-mono text-slate-900">{{ activeDbConfig.sslmode || 'prefer' }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <dt class="text-slate-600">Versi Server</dt>
                                <dd class="font-mono text-slate-900 text-right truncate max-w-[180px]" :title="databaseInfo.version">
                                    {{ databaseInfo.version || '-' }}
                                </dd>
                            </div>
                        </dl>
                        <p class="text-xs text-slate-600 leading-relaxed pt-2 border-t border-slate-200">
                            Pengaturan yang disimpan dari halaman ini ditulis ke <code>database_config.json</code> dan otomatis menimpa nilai <code>.env</code> kecuali <code>DB_FORCE_ENV=true</code>.
                        </p>
                    </aside>
                </div>
            </div>

            <!-- TAB 2: STORAGE (CLOUDFLARE R2) -->
            <div v-if="activeTab === 'storage'" class="space-y-4 w-full min-w-0">
                <ServiceLimitCard
                    title="Pemakaian Layanan Storage (Cloudflare R2)"
                    badge="S3-Compatible | Free Tier 10 GB"
                    :metrics="storageQuotaMetrics"
                />

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                    <form @submit.prevent="submitFormStorage" class="lg:col-span-8 rounded-xl bg-white border border-slate-200 overflow-hidden min-w-0">
                        <div class="px-4 sm:px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 class="text-sm font-bold text-slate-900">
                                    Konfigurasi Cloudflare R2
                                </h2>
                                <p class="text-xs text-slate-600 mt-0.5">
                                    Penyimpanan berkas lampiran, foto operasional, dan arsip cadangan.
                                </p>
                            </div>
                            <span
                                class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold border shrink-0"
                                :class="storageInfo?.config_source === 'db' ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-slate-100 text-slate-700 border-slate-200'"
                            >
                                {{ storageInfo?.config_source === 'db' ? 'Sumber: Database Layanan' : 'Sumber: .env (Default)' }}
                            </span>
                        </div>

                        <div class="p-4 sm:p-5 space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="space-y-1.5">
                                    <label for="r2-account-id" class="block text-xs font-semibold text-slate-700">
                                        Cloudflare Account ID <span class="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id="r2-account-id"
                                        v-model="formStorage.account_id"
                                        type="text"
                                        placeholder="32 karakter hex Account ID"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <label for="r2-bucket" class="block text-xs font-semibold text-slate-700">
                                        Nama Bucket R2 <span class="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id="r2-bucket"
                                        v-model="formStorage.bucket"
                                        type="text"
                                        placeholder="sipege-storage"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <label for="r2-access-key" class="block text-xs font-semibold text-slate-700">
                                        R2 Access Key ID <span class="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id="r2-access-key"
                                        v-model="formStorage.access_key_id"
                                        type="text"
                                        placeholder="Masukkan R2 Access Key ID"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <label for="r2-secret-key" class="block text-xs font-semibold text-slate-700">
                                        R2 Secret Access Key <span class="text-rose-600">*</span>
                                    </label>
                                    <div class="relative">
                                        <input
                                            id="r2-secret-key"
                                            v-model="formStorage.secret_access_key"
                                            :type="showR2Secret ? 'text' : 'password'"
                                            :placeholder="
                                                props.storageInfo?.r2_config?.has_secret_access_key
                                                    ? `Tersimpan (${props.storageInfo.r2_config.secret_access_key_masked})`
                                                    : 'Masukkan R2 Secret Access Key'
                                            "
                                            class="w-full min-h-[40px] pl-3 pr-10 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                        />
                                        <button
                                            type="button"
                                            @click="showR2Secret = !showR2Secret"
                                            :aria-label="showR2Secret ? 'Sembunyikan Secret Access Key R2' : 'Tampilkan Secret Access Key R2'"
                                            class="absolute right-2 top-1/2 -translate-y-1/2 h-8 w-8 flex items-center justify-center rounded text-slate-600 hover:text-slate-900 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                                        >
                                            <EyeOff v-if="showR2Secret" class="h-4 w-4" aria-hidden="true" />
                                            <Eye v-else class="h-4 w-4" aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>

                                <div class="space-y-1.5">
                                    <label for="r2-region" class="block text-xs font-semibold text-slate-700">
                                        Wilayah (Region)
                                    </label>
                                    <input
                                        id="r2-region"
                                        v-model="formStorage.region"
                                        type="text"
                                        placeholder="auto"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <label for="r2-public-domain" class="block text-xs font-semibold text-slate-700">
                                        Public Domain (Opsional)
                                    </label>
                                    <input
                                        id="r2-public-domain"
                                        v-model="formStorage.public_domain"
                                        type="text"
                                        placeholder="https://pub-xxx.r2.dev"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="storageTestResult"
                                :class="[
                                    'p-3 rounded-lg border text-xs',
                                    storageTestResult.success ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900',
                                ]"
                            >
                                <div class="flex items-center gap-2 font-semibold">
                                    <CheckCircle2 v-if="storageTestResult.success" class="h-4 w-4 text-emerald-700 shrink-0" aria-hidden="true" />
                                    <AlertCircle v-else class="h-4 w-4 text-rose-700 shrink-0" aria-hidden="true" />
                                    <span>{{ storageTestResult.message }}</span>
                                </div>
                                <p v-if="storageTestResult.tested_at" class="text-[11px] text-slate-700 mt-1">
                                    Waktu verifikasi: {{ storageTestResult.tested_at }} | Durasi: {{ storageTestResult.duration_ms }} ms
                                </p>
                            </div>
                        </div>

                        <div class="px-4 sm:px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5">
                            <button
                                type="button"
                                @click="runTestStorage"
                                :disabled="isStorageTesting"
                                class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-3.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                            >
                                <Loader2 v-if="isStorageTesting" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                <FileCheck v-else class="h-3.5 w-3.5 text-slate-600" aria-hidden="true" />
                                <span>{{ isStorageTesting ? 'Menguji I/O R2...' : 'Uji Koneksi R2' }}</span>
                            </button>

                            <button
                                type="submit"
                                :disabled="formStorage.processing"
                                class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-4 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-1"
                            >
                                <Loader2 v-if="formStorage.processing" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                <Save v-else class="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Simpan Konfigurasi Storage</span>
                            </button>
                        </div>
                    </form>

                    <aside class="lg:col-span-4 rounded-xl bg-white border border-slate-200 p-4 sm:p-5 space-y-3 min-w-0">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600">
                            Panduan Token API R2
                        </h3>
                        <ol class="list-decimal list-inside space-y-2 text-xs text-slate-700 leading-relaxed">
                            <li>Buka <strong>Cloudflare Dashboard</strong> lalu masuk ke menu <strong>R2</strong>.</li>
                            <li>Pilih <strong>Manage R2 API Tokens</strong> lalu klik <strong>Create API Token</strong>.</li>
                            <li>Berikan izin <strong>Object Read &amp; Write</strong> untuk bucket terkait.</li>
                            <li>Salin Account ID, Access Key ID, dan Secret Access Key ke formulir di samping.</li>
                        </ol>
                    </aside>
                </div>
            </div>

            <!-- TAB 3: MAIL (GOOGLE SMTP & TEMPLATE EMAIL) -->
            <div v-if="activeTab === 'mail'" class="space-y-4 w-full min-w-0">
                <ServiceLimitCard
                    title="Pemakaian Layanan Mail"
                    :badge="mailInfo.quota?.daily_limit === 2000 ? 'Google Workspace SMTP (2.000/hari)' : 'Gmail SMTP Gratis (500/hari)'"
                    :metrics="mailQuotaMetrics"
                />

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                    <form @submit.prevent="submitFormMail" class="lg:col-span-8 rounded-xl bg-white border border-slate-200 overflow-hidden min-w-0">
                        <div class="px-4 sm:px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 class="text-sm font-bold text-slate-900">
                                    Konfigurasi Google Mail SMTP
                                </h2>
                                <p class="text-xs text-slate-600 mt-0.5">
                                    Pengaturan server pengiriman email verifikasi dan reset kata sandi.
                                </p>
                            </div>
                            <span
                                class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold border shrink-0"
                                :class="mailInfo?.config_source === 'db' ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-slate-100 text-slate-700 border-slate-200'"
                            >
                                {{ mailInfo?.config_source === 'db' ? 'Sumber: Database Layanan' : 'Sumber: .env (Default)' }}
                            </span>
                        </div>

                        <div class="p-4 sm:p-5 space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="space-y-1.5">
                                    <label for="mail-host" class="block text-xs font-semibold text-slate-700">
                                        Host SMTP <span class="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id="mail-host"
                                        v-model="formMail.host"
                                        type="text"
                                        placeholder="smtp.gmail.com"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>

                                <div class="grid grid-cols-2 gap-2.5">
                                    <div class="space-y-1.5">
                                        <label for="mail-port" class="block text-xs font-semibold text-slate-700">
                                            Port <span class="text-rose-600">*</span>
                                        </label>
                                        <select
                                            id="mail-port"
                                            v-model="formMail.port"
                                            @change="formMail.encryption = Number(formMail.port) === 465 ? 'ssl' : 'tls'"
                                            class="w-full min-h-[40px] px-2.5 py-2 rounded-lg border border-slate-300 bg-white text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600 cursor-pointer"
                                        >
                                            <option :value="587">587 (TLS)</option>
                                            <option :value="465">465 (SSL)</option>
                                        </select>
                                    </div>
                                    <div class="space-y-1.5">
                                        <label for="mail-encryption" class="block text-xs font-semibold text-slate-700">
                                            Enkripsi
                                        </label>
                                        <select
                                            id="mail-encryption"
                                            v-model="formMail.encryption"
                                            @change="formMail.port = formMail.encryption === 'ssl' ? 465 : 587"
                                            class="w-full min-h-[40px] px-2.5 py-2 rounded-lg border border-slate-300 bg-white text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600 cursor-pointer"
                                        >
                                            <option value="tls">TLS</option>
                                            <option value="ssl">SSL</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="space-y-1.5">
                                    <label for="mail-username" class="block text-xs font-semibold text-slate-700">
                                        Email Akun Google (Gmail) <span class="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id="mail-username"
                                        v-model="formMail.username"
                                        type="email"
                                        placeholder="admin.sppg@gmail.com"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <label for="mail-password" class="block text-xs font-semibold text-slate-700">
                                        Google App Password <span class="text-rose-600">*</span>
                                    </label>
                                    <div class="relative">
                                        <input
                                            id="mail-password"
                                            v-model="formMail.password"
                                            :type="showMailPassword ? 'text' : 'password'"
                                            :placeholder="
                                                props.mailInfo?.smtp_config?.has_password
                                                    ? `Tersimpan (${props.mailInfo.smtp_config.password_masked})`
                                                    : '16 karakter App Password'
                                            "
                                            class="w-full min-h-[40px] pl-3 pr-10 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                        />
                                        <button
                                            type="button"
                                            @click="showMailPassword = !showMailPassword"
                                            :aria-label="showMailPassword ? 'Sembunyikan sandi SMTP' : 'Tampilkan sandi SMTP'"
                                            class="absolute right-2 top-1/2 -translate-y-1/2 h-8 w-8 flex items-center justify-center rounded text-slate-600 hover:text-slate-900 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                                        >
                                            <EyeOff v-if="showMailPassword" class="h-4 w-4" aria-hidden="true" />
                                            <Eye v-else class="h-4 w-4" aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>

                                <div class="space-y-1.5">
                                    <label for="mail-from-name" class="block text-xs font-semibold text-slate-700">
                                        Nama Pengirim (From Name)
                                    </label>
                                    <input
                                        id="mail-from-name"
                                        v-model="formMail.from_name"
                                        type="text"
                                        placeholder="SIPEGE SPPG"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <label for="mail-from-address" class="block text-xs font-semibold text-slate-700">
                                        Email Pengirim (From Address)
                                    </label>
                                    <input
                                        id="mail-from-address"
                                        v-model="formMail.from_address"
                                        type="email"
                                        placeholder="Sama dengan akun Gmail"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>
                            </div>

                            <label for="check-send-real" class="flex items-center gap-2.5 p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-700 cursor-pointer select-none">
                                <input
                                    id="check-send-real"
                                    v-model="formMail.send_real_email"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600 cursor-pointer"
                                />
                                <span>Kirim email uji nyata ke alamat akun Google di atas saat menekan <strong>Uji Koneksi SMTP</strong></span>
                            </label>

                            <div
                                v-if="mailTestResult"
                                :class="[
                                    'p-3 rounded-lg border text-xs',
                                    mailTestResult.success ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900',
                                ]"
                            >
                                <div class="flex items-center gap-2 font-semibold">
                                    <CheckCircle2 v-if="mailTestResult.success" class="h-4 w-4 text-emerald-700 shrink-0" aria-hidden="true" />
                                    <AlertCircle v-else class="h-4 w-4 text-rose-700 shrink-0" aria-hidden="true" />
                                    <span>{{ mailTestResult.message }}</span>
                                </div>
                                <p v-if="mailTestResult.tested_at" class="text-[11px] text-slate-700 mt-1">
                                    Waktu verifikasi: {{ mailTestResult.tested_at }} | Latency: {{ mailTestResult.latency_ms }} ms
                                </p>
                            </div>
                        </div>

                        <div class="px-4 sm:px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5">
                            <button
                                type="button"
                                @click="runTestMail"
                                :disabled="isMailTesting"
                                class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-3.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                            >
                                <Loader2 v-if="isMailTesting" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                <Send v-else class="h-3.5 w-3.5 text-slate-600" aria-hidden="true" />
                                <span>{{ isMailTesting ? 'Menguji SMTP...' : 'Uji Koneksi SMTP' }}</span>
                            </button>

                            <button
                                type="submit"
                                :disabled="formMail.processing"
                                class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-4 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-1"
                            >
                                <Loader2 v-if="formMail.processing" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                <Save v-else class="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Simpan Konfigurasi Mail</span>
                            </button>
                        </div>
                    </form>

                    <aside class="lg:col-span-4 rounded-xl bg-white border border-slate-200 p-4 sm:p-5 space-y-3 min-w-0">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600">
                            Panduan Google App Password
                        </h3>
                        <ol class="list-decimal list-inside space-y-2 text-xs text-slate-700 leading-relaxed">
                            <li>Aktifkan <strong>Verifikasi 2 Langkah</strong> pada akun Google Anda.</li>
                            <li>
                                Buka halaman
                                <a
                                    href="https://myaccount.google.com/apppasswords"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="text-blue-600 hover:text-blue-700 underline font-semibold inline-flex items-center gap-1"
                                >
                                    myaccount.google.com/apppasswords
                                    <ExternalLink class="h-3 w-3" aria-hidden="true" />
                                </a>.
                            </li>
                            <li>Buat sandi aplikasi baru dengan nama <strong>SIPEGE</strong>.</li>
                            <li>Salin 16 karakter sandi tersebut ke kolom <strong>Google App Password</strong>.</li>
                        </ol>
                    </aside>
                </div>

                <!-- Kustomisasi Template Email -->
                <section class="rounded-xl bg-white border border-slate-200 overflow-hidden w-full min-w-0">
                    <div class="px-4 sm:px-5 py-3.5 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">
                                Format &amp; Isi Pesan Email Pengguna
                            </h2>
                            <p class="text-xs text-slate-600 mt-0.5">
                                Atur subjek, salam pembuka, isi pesan, dan tombol pada email resmi sistem.
                            </p>
                        </div>

                        <div class="inline-flex p-1 rounded-lg bg-slate-100 border border-slate-200 text-xs font-semibold shrink-0">
                            <button
                                type="button"
                                @click="activeTemplateTab = 'verification'"
                                :class="[
                                    'px-3 min-h-[34px] rounded-md transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600',
                                    activeTemplateTab === 'verification'
                                        ? 'bg-white text-blue-700 shadow-2xs'
                                        : 'text-slate-600 hover:text-slate-900',
                                ]"
                            >
                                Verifikasi Email
                            </button>
                            <button
                                type="button"
                                @click="activeTemplateTab = 'reset_password'"
                                :class="[
                                    'px-3 min-h-[34px] rounded-md transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600',
                                    activeTemplateTab === 'reset_password'
                                        ? 'bg-white text-blue-700 shadow-2xs'
                                        : 'text-slate-600 hover:text-slate-900',
                                ]"
                            >
                                Reset Sandi
                            </button>
                        </div>
                    </div>

                    <div class="p-4 sm:p-5 grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                        <div class="lg:col-span-7 space-y-3.5 min-w-0">
                            <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 space-y-1.5">
                                <span class="block text-xs font-semibold text-slate-700">Tag Dinamis Tersedia:</span>
                                <div class="flex flex-wrap gap-1.5">
                                    <code class="px-2 py-0.5 rounded bg-white border border-slate-200 text-[11px] font-mono text-slate-800 select-all">{nama}</code>
                                    <code class="px-2 py-0.5 rounded bg-white border border-slate-200 text-[11px] font-mono text-slate-800 select-all">{email}</code>
                                    <code class="px-2 py-0.5 rounded bg-white border border-slate-200 text-[11px] font-mono text-slate-800 select-all">{link_aksi}</code>
                                    <code class="px-2 py-0.5 rounded bg-white border border-slate-200 text-[11px] font-mono text-slate-800 select-all">{nama_aplikasi}</code>
                                    <code class="px-2 py-0.5 rounded bg-white border border-slate-200 text-[11px] font-mono text-slate-800 select-all">{waktu_kedaluwarsa}</code>
                                </div>
                            </div>

                            <div class="space-y-1.5">
                                <label for="tpl-subject" class="block text-xs font-semibold text-slate-700">Subjek Email</label>
                                <input
                                    id="tpl-subject"
                                    v-model="formMail.templates[activeTemplateTab].subject"
                                    type="text"
                                    class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                />
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div class="space-y-1.5">
                                    <label for="tpl-heading" class="block text-xs font-semibold text-slate-700">Judul Header Email</label>
                                    <input
                                        id="tpl-heading"
                                        v-model="formMail.templates[activeTemplateTab].heading"
                                        type="text"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>
                                <div class="space-y-1.5">
                                    <label for="tpl-subheading" class="block text-xs font-semibold text-slate-700">Sub-Judul Instansi</label>
                                    <input
                                        id="tpl-subheading"
                                        v-model="formMail.templates[activeTemplateTab].subheading"
                                        type="text"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>
                            </div>

                            <div class="space-y-1.5">
                                <label for="tpl-greeting" class="block text-xs font-semibold text-slate-700">Salam Pembuka</label>
                                <input
                                    id="tpl-greeting"
                                    v-model="formMail.templates[activeTemplateTab].greeting"
                                    type="text"
                                    class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                />
                            </div>

                            <div class="space-y-1.5">
                                <label for="tpl-body" class="block text-xs font-semibold text-slate-700">Isi Pesan Utama</label>
                                <textarea
                                    id="tpl-body"
                                    v-model="formMail.templates[activeTemplateTab].body"
                                    rows="3"
                                    class="w-full px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm text-slate-900 leading-relaxed resize-y focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                ></textarea>
                            </div>

                            <div class="space-y-1.5">
                                <label for="tpl-button" class="block text-xs font-semibold text-slate-700">Teks Tombol Aksi</label>
                                <input
                                    id="tpl-button"
                                    v-model="formMail.templates[activeTemplateTab].button_text"
                                    type="text"
                                    class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                />
                            </div>

                            <div class="space-y-1.5">
                                <label for="tpl-footer" class="block text-xs font-semibold text-slate-700">Catatan Keamanan &amp; Masa Berlaku</label>
                                <textarea
                                    id="tpl-footer"
                                    v-model="formMail.templates[activeTemplateTab].footer_note"
                                    rows="2"
                                    class="w-full px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm text-slate-900 leading-relaxed resize-y focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                ></textarea>
                            </div>

                            <div class="pt-2 flex flex-col-reverse sm:flex-row sm:items-center justify-between gap-2.5">
                                <button
                                    type="button"
                                    @click="resetTemplateToDefault(activeTemplateTab)"
                                    class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-3 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                                >
                                    <RotateCcw class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                    <span>Kembalikan ke Standar</span>
                                </button>

                                <button
                                    type="button"
                                    @click="submitFormMail"
                                    :disabled="formMail.processing"
                                    class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-4 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-1"
                                >
                                    <Loader2 v-if="formMail.processing" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                    <Save v-else class="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Simpan Format Template</span>
                                </button>
                            </div>
                        </div>

                        <div class="lg:col-span-5 space-y-4 lg:sticky lg:top-4 min-w-0">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-semibold text-slate-700">Pratinjau Tampilan Email</span>
                                <span class="text-[11px] font-mono text-slate-600">HTML Preview</span>
                            </div>

                            <div class="rounded-xl border border-slate-200 overflow-hidden bg-slate-50 text-xs">
                                <div class="bg-slate-100 px-3 py-2.5 border-b border-slate-200 text-[11px] space-y-0.5 font-mono">
                                    <div class="text-slate-600 truncate">
                                        <strong>Dari:</strong> {{ formMail.from_name || 'SIPEGE SPPG' }} &lt;{{ formMail.from_address || formMail.username || 'admin@sppg.id' }}&gt;
                                    </div>
                                    <div class="text-slate-900 font-semibold truncate">
                                        <strong>Subjek:</strong> {{ formMail.templates[activeTemplateTab].subject }}
                                    </div>
                                </div>

                                <div class="p-3 bg-white">
                                    <div class="rounded-lg overflow-hidden border border-slate-200">
                                        <div class="bg-blue-700 p-4 text-center text-white">
                                            <div class="text-xs font-bold tracking-wider uppercase">SIPEGE</div>
                                            <div class="text-[11px] text-blue-100 mt-0.5">
                                                {{ formMail.templates[activeTemplateTab].subheading }}
                                            </div>
                                            <div class="text-sm font-bold mt-1 text-white">
                                                {{ formMail.templates[activeTemplateTab].heading }}
                                            </div>
                                        </div>

                                        <div class="p-4 space-y-3 bg-white">
                                            <div class="font-bold text-slate-900 text-xs">
                                                {{ formMail.templates[activeTemplateTab].greeting.replace('{nama}', $page.props.auth?.user?.nama || 'Budi Santoso') }}
                                            </div>
                                            <p class="text-xs text-slate-700 leading-relaxed whitespace-pre-line">
                                                {{ formMail.templates[activeTemplateTab].body }}
                                            </p>

                                            <div class="text-center py-1.5">
                                                <span class="inline-block px-4 py-2 rounded-lg bg-blue-600 text-white font-semibold text-xs">
                                                    {{ formMail.templates[activeTemplateTab].button_text }}
                                                </span>
                                            </div>

                                            <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200 text-[11px] text-slate-600 break-all">
                                                Tautan cadangan: <span class="text-blue-700 underline">https://sipege.site/auth/link-sample</span>
                                            </div>

                                            <div class="p-2.5 rounded-lg bg-amber-50 border border-amber-200 text-[11px] text-amber-900">
                                                <strong>Catatan:</strong> {{ formMail.templates[activeTemplateTab].footer_note.replace('{waktu_kedaluwarsa}', '60 menit') }}
                                            </div>
                                        </div>

                                        <div class="p-2.5 bg-slate-50 border-t border-slate-200 text-center text-[11px] text-slate-600">
                                            Email ini dikirim otomatis oleh <strong>SIPEGE</strong>. &copy; {{ new Date().getFullYear() }} Badan Gizi Nasional.
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                                <label for="preview-target-email" class="block text-xs font-semibold text-slate-800">
                                    Kirim Email Uji Pratinjau ke Inbox
                                </label>
                                <div class="flex flex-col sm:flex-row gap-2">
                                    <input
                                        id="preview-target-email"
                                        v-model="previewTargetEmail"
                                        type="email"
                                        placeholder="Ketik email penerima uji..."
                                        class="w-full min-w-0 sm:flex-1 min-h-[38px] px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                    <button
                                        type="button"
                                        @click="runSendTemplatePreview"
                                        :disabled="isSendingTemplatePreview"
                                        class="inline-flex items-center justify-center gap-1.5 min-h-[38px] px-3.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs cursor-pointer disabled:opacity-50 shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                                    >
                                        <Loader2 v-if="isSendingTemplatePreview" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                        <Send v-else class="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>Kirim Uji</span>
                                    </button>
                                </div>

                                <div
                                    v-if="templatePreviewResult"
                                    :class="[
                                        'p-2.5 rounded-lg text-xs border',
                                        templatePreviewResult.success ? 'bg-emerald-50 text-emerald-900 border-emerald-200' : 'bg-rose-50 text-rose-900 border-rose-200',
                                    ]"
                                >
                                    {{ templatePreviewResult.message }}
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <!-- TAB 4: AI PLATFORM & API KEY -->
            <div v-if="activeTab === 'ai'" class="space-y-4 w-full min-w-0">
                <div class="rounded-xl bg-white border border-slate-200 grid grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-200 overflow-hidden">
                    <div class="p-3.5 sm:p-4 min-w-0">
                        <span class="block text-xs font-medium text-slate-600">Platform AI Aktif</span>
                        <span class="mt-1 block text-sm sm:text-base font-bold text-slate-900 truncate">
                            {{ activeConfigSummary.platformName }}
                        </span>
                    </div>
                    <div class="p-3.5 sm:p-4 min-w-0">
                        <span class="block text-xs font-medium text-slate-600">Status Koneksi</span>
                        <div class="mt-1 flex items-center gap-2">
                            <span
                                :class="[
                                    'h-2 w-2 rounded-full shrink-0',
                                    isAiActiveAndConnected ? 'bg-emerald-600' : 'bg-amber-600',
                                ]"
                            ></span>
                            <span class="text-sm sm:text-base font-bold text-slate-900 truncate">
                                {{ isAiActiveAndConnected ? "Terhubung" : "Belum Dites" }}
                            </span>
                        </div>
                    </div>
                    <div class="p-3.5 sm:p-4 min-w-0">
                        <span class="block text-xs font-medium text-slate-600">Model Aktif</span>
                        <span class="mt-1 block text-xs sm:text-sm font-bold font-mono text-slate-900 truncate">
                            {{ activeConfigSummary.activeModel }}
                        </span>
                    </div>
                    <div class="p-3.5 sm:p-4 min-w-0">
                        <span class="block text-xs font-medium text-slate-600">Verifikasi Terakhir</span>
                        <span class="mt-1 block text-xs sm:text-sm font-semibold text-slate-900 truncate">
                            {{ activeConfigSummary.lastTested }}
                        </span>
                    </div>
                </div>

                <ServiceLimitCard
                    :title="`Pemakaian AI (${selectedAiProviderObj.name || 'Platform AI'})`"
                    :badge="aiUsageByProvider?.[selectedProviderId]?.tier_label || 'Standar API'"
                    :metrics="aiQuotaMetrics"
                />

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                    <aside class="lg:col-span-4 rounded-xl bg-white border border-slate-200 overflow-hidden min-w-0">
                        <div class="px-4 py-3 bg-slate-50 border-b border-slate-200">
                            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-600">
                                Penyedia Layanan AI
                            </h2>
                        </div>
                        <div class="divide-y divide-slate-200">
                            <button
                                v-for="prov in supportedProviders"
                                :key="prov.id"
                                type="button"
                                @click="syncFormWithProvider(prov.id)"
                                :class="[
                                    'w-full px-4 py-3 flex items-center justify-between gap-2 text-left transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-600',
                                    selectedProviderId === prov.id
                                        ? 'bg-blue-50/70 text-blue-900'
                                        : 'bg-white hover:bg-slate-50 text-slate-800',
                                ]"
                            >
                                <div class="min-w-0">
                                    <div class="text-xs sm:text-sm font-semibold truncate">{{ prov.name }}</div>
                                    <div class="text-[11px] text-slate-600 truncate">{{ prov.company }}</div>
                                </div>
                                <span
                                    v-if="savedConfigs[prov.id]?.is_active"
                                    class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0"
                                >
                                    Aktif
                                </span>
                            </button>
                        </div>
                    </aside>

                    <form @submit.prevent="submitFormAi" class="lg:col-span-8 rounded-xl bg-white border border-slate-200 overflow-hidden min-w-0">
                        <div class="px-4 sm:px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 class="text-sm font-bold text-slate-900">
                                    Konfigurasi Token: {{ selectedProviderMeta.name }}
                                </h2>
                                <p class="text-xs text-slate-600 mt-0.5">
                                    Token API berlaku global untuk fitur AI pada seluruh unit SPPG.
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                                <span
                                    class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold border shrink-0"
                                    :class="savedConfigs?.[selectedProviderId]?.config_source === 'db' ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-slate-100 text-slate-700 border-slate-200'"
                                >
                                    {{ savedConfigs?.[selectedProviderId]?.config_source === 'db' ? 'Sumber: Database Layanan' : 'Sumber: .env (Default)' }}
                                </span>
                                <a
                                    :href="selectedProviderMeta.docs_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 text-xs font-semibold text-blue-600 hover:text-blue-700 hover:underline shrink-0"
                                >
                                    <span>Portal API {{ selectedProviderMeta.name }}</span>
                                    <ExternalLink class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                </a>
                            </div>
                        </div>

                        <div class="p-4 sm:p-5 space-y-4">
                            <div class="space-y-1.5">
                                <label for="ai-api-key" class="block text-xs font-semibold text-slate-700">
                                    API Key / Token
                                </label>
                                <div class="relative">
                                    <input
                                        id="ai-api-key"
                                        v-model="formAi.api_key"
                                        :type="showApiKey ? 'text' : 'password'"
                                        :placeholder="savedConfigs[selectedProviderId]?.has_api_key ? `Tersimpan (${savedConfigs[selectedProviderId].api_key_masked})` : selectedProviderMeta.key_placeholder"
                                        class="w-full min-h-[40px] pl-3 pr-20 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                    <div class="absolute right-2 top-1/2 -translate-y-1/2 flex items-center gap-1">
                                        <span v-if="isDebouncing" class="text-slate-600 flex items-center">
                                            <Loader2 class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                        </span>
                                        <button
                                            type="button"
                                            @click="showApiKey = !showApiKey"
                                            :aria-label="showApiKey ? 'Sembunyikan API Key' : 'Tampilkan API Key'"
                                            class="h-8 w-8 flex items-center justify-center rounded text-slate-600 hover:text-slate-900 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                                        >
                                            <EyeOff v-if="showApiKey" class="h-4 w-4" aria-hidden="true" />
                                            <Eye v-else class="h-4 w-4" aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="space-y-1.5">
                                    <span class="block text-xs font-semibold text-slate-700">
                                        Mode Pemilihan Model
                                    </span>
                                    <div class="grid grid-cols-2 gap-2">
                                        <button
                                            type="button"
                                            @click="modelMode = 'auto'; formAi.model = 'auto'"
                                            :class="[
                                                'min-h-[40px] px-3 py-2 rounded-lg border text-xs font-semibold transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600',
                                                modelMode === 'auto'
                                                    ? 'bg-blue-50 border-blue-600 text-blue-800'
                                                    : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50',
                                            ]"
                                        >
                                            Otomatis
                                        </button>
                                        <button
                                            type="button"
                                            @click="modelMode = 'custom'"
                                            :class="[
                                                'min-h-[40px] px-3 py-2 rounded-lg border text-xs font-semibold transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600',
                                                modelMode === 'custom'
                                                    ? 'bg-blue-50 border-blue-600 text-blue-800'
                                                    : 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50',
                                            ]"
                                        >
                                            Pilih Manual
                                        </button>
                                    </div>
                                </div>

                                <div v-if="modelMode === 'custom'" class="space-y-1.5">
                                    <label for="ai-model-select" class="block text-xs font-semibold text-slate-700">
                                        Nama / Versi Model
                                    </label>
                                    <select
                                        v-if="liveModels.length > 0"
                                        id="ai-model-select"
                                        v-model="formAi.model"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600 cursor-pointer"
                                    >
                                        <option v-for="m in liveModels" :key="m.id" :value="m.id">
                                            {{ m.name }}
                                        </option>
                                    </select>
                                    <input
                                        v-else
                                        id="ai-model-select"
                                        v-model="formAi.model"
                                        type="text"
                                        :placeholder="selectedProviderMeta.default_model"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="aiTestResult"
                                :class="[
                                    'p-3 rounded-lg border text-xs',
                                    aiTestResult.success ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900',
                                ]"
                            >
                                <div class="flex items-center gap-2 font-semibold">
                                    <CheckCircle2 v-if="aiTestResult.success" class="h-4 w-4 text-emerald-700 shrink-0" aria-hidden="true" />
                                    <AlertCircle v-else class="h-4 w-4 text-rose-700 shrink-0" aria-hidden="true" />
                                    <span>{{ aiTestResult.message }}</span>
                                </div>
                            </div>

                            <label for="ai-is-active" class="flex items-center gap-2.5 p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs font-medium text-slate-800 cursor-pointer select-none">
                                <input
                                    id="ai-is-active"
                                    v-model="formAi.is_active"
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600 cursor-pointer"
                                />
                                <span>Gunakan penyedia ini sebagai engine AI operasional utama sistem</span>
                            </label>
                        </div>

                        <div class="px-4 sm:px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5">
                            <button
                                type="button"
                                @click="runTestAiConnection(true)"
                                :disabled="isAiTesting || (!formAi.api_key && !savedConfigs[selectedProviderId]?.has_api_key)"
                                class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-3.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs transition-colors cursor-pointer disabled:opacity-40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                            >
                                <Loader2 v-if="isAiTesting" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                <RefreshCw v-else class="h-3.5 w-3.5 text-slate-600" aria-hidden="true" />
                                <span>{{ isAiTesting ? 'Menguji Token...' : 'Uji Koneksi Token' }}</span>
                            </button>

                            <button
                                type="submit"
                                :disabled="formAi.processing"
                                class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-4 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-1"
                            >
                                <Loader2 v-if="formAi.processing" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                <Save v-else class="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Simpan Konfigurasi AI</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- TAB 5: FATSECRET PLATFORM API (GIZI) -->
            <div v-if="activeTab === 'fatsecret'" class="space-y-4 w-full min-w-0">
                <div class="rounded-xl bg-white border border-slate-200 grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-slate-200 overflow-hidden">
                    <div class="p-3.5 sm:p-4 min-w-0">
                        <span class="block text-xs font-medium text-slate-600">Mode Integrasi</span>
                        <div class="mt-1 flex items-center gap-2">
                            <span
                                :class="[
                                    'h-2 w-2 rounded-full shrink-0',
                                    isFatsecretActiveAndConnected ? 'bg-emerald-600' : 'bg-slate-400',
                                ]"
                            ></span>
                            <span class="text-sm font-bold text-slate-900 truncate">
                                {{ formFatsecret.is_active ? 'Live OAuth 2.0 + Katalog Lokal' : 'Katalog Lokal Saja' }}
                            </span>
                        </div>
                    </div>
                    <div class="p-3.5 sm:p-4 min-w-0">
                        <span class="block text-xs font-medium text-slate-600">Status API Live</span>
                        <span
                            class="mt-1 block text-sm font-bold truncate"
                            :class="formFatsecret.status_koneksi === 'terhubung' ? 'text-emerald-700' : formFatsecret.status_koneksi === 'gagal' ? 'text-rose-700' : 'text-slate-900'"
                        >
                            {{ formFatsecret.status_koneksi === 'terhubung' ? 'Terhubung' : formFatsecret.status_koneksi === 'gagal' ? 'Gagal / Terblokir IP' : 'Belum Dites' }}
                        </span>
                    </div>
                    <div class="p-3.5 sm:p-4 min-w-0">
                        <span class="block text-xs font-medium text-slate-600">Katalog Pangan Lokal</span>
                        <span class="mt-1 block text-sm font-bold font-mono text-slate-900 truncate">
                            {{ fmtNum(props.fatsecretInfo?.local_catalog_count || 0) }} bahan
                        </span>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                    <form @submit.prevent="submitFormFatsecret" class="lg:col-span-8 rounded-xl bg-white border border-slate-200 overflow-hidden min-w-0">
                        <div class="px-4 sm:px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 class="text-sm font-bold text-slate-900">
                                    Kredensial FatSecret Platform API (OAuth 2.0)
                                </h2>
                                <p class="text-xs text-slate-600 mt-0.5">
                                    Integrasi data nilai gizi pangan eksternal untuk modul Gizi.
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-3 shrink-0">
                                <span
                                    class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold border shrink-0"
                                    :class="fatsecretInfo?.config_source === 'db' ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-slate-100 text-slate-700 border-slate-200'"
                                >
                                    {{ fatsecretInfo?.config_source === 'db' ? 'Sumber: Database Layanan' : 'Sumber: .env (Default)' }}
                                </span>
                                <label for="fatsecret-is-active" class="inline-flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-800 select-none">
                                    <input
                                        id="fatsecret-is-active"
                                        v-model="formFatsecret.is_active"
                                        type="checkbox"
                                        class="rounded border-slate-300 text-blue-600 focus:ring-blue-600 h-4 w-4 cursor-pointer"
                                    />
                                    <span>Aktifkan Live API</span>
                                </label>
                            </div>
                        </div>

                        <div class="p-4 sm:p-5 space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="space-y-1.5">
                                    <label for="fatsecret-client-id" class="block text-xs font-semibold text-slate-700">
                                        Client ID <span v-if="formFatsecret.is_active" class="text-rose-600">*</span>
                                    </label>
                                    <input
                                        id="fatsecret-client-id"
                                        v-model="formFatsecret.client_id"
                                        type="text"
                                        placeholder="OAuth 2.0 Client ID FatSecret"
                                        class="w-full min-h-[40px] px-3 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                    />
                                    <p v-if="formFatsecret.errors.client_id" class="text-xs text-rose-700 font-medium">
                                        {{ formFatsecret.errors.client_id }}
                                    </p>
                                </div>

                                <div class="space-y-1.5">
                                    <label for="fatsecret-client-secret" class="block text-xs font-semibold text-slate-700">
                                        Client Secret <span v-if="formFatsecret.is_active" class="text-rose-600">*</span>
                                    </label>
                                    <div class="relative">
                                        <input
                                            id="fatsecret-client-secret"
                                            v-model="formFatsecret.client_secret"
                                            :type="showFatsecretSecret ? 'text' : 'password'"
                                            :placeholder="
                                                props.fatsecretInfo?.has_client_secret
                                                    ? `Tersimpan (${props.fatsecretInfo.client_secret_masked})`
                                                    : 'OAuth 2.0 Client Secret FatSecret'
                                            "
                                            class="w-full min-h-[40px] pl-3 pr-10 py-2 rounded-lg border border-slate-300 text-xs sm:text-sm font-mono text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-600/20 focus:border-blue-600"
                                        />
                                        <button
                                            type="button"
                                            @click="showFatsecretSecret = !showFatsecretSecret"
                                            :aria-label="showFatsecretSecret ? 'Sembunyikan Client Secret FatSecret' : 'Tampilkan Client Secret FatSecret'"
                                            class="absolute right-2 top-1/2 -translate-y-1/2 h-8 w-8 flex items-center justify-center rounded text-slate-600 hover:text-slate-900 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                                        >
                                            <EyeOff v-if="showFatsecretSecret" class="h-4 w-4" aria-hidden="true" />
                                            <Eye v-else class="h-4 w-4" aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div
                                v-if="fatsecretTestResult"
                                :class="[
                                    'p-3 rounded-lg border text-xs',
                                    fatsecretTestResult.success ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900',
                                ]"
                            >
                                <div class="flex items-start gap-2 font-semibold">
                                    <CheckCircle2 v-if="fatsecretTestResult.success" class="h-4 w-4 text-emerald-700 shrink-0 mt-0.5" aria-hidden="true" />
                                    <AlertCircle v-else class="h-4 w-4 text-rose-700 shrink-0 mt-0.5" aria-hidden="true" />
                                    <span>{{ fatsecretTestResult.message }}</span>
                                </div>
                                <p v-if="fatsecretTestResult.tested_at" class="text-[11px] text-slate-700 mt-1">
                                    Waktu verifikasi: {{ fatsecretTestResult.tested_at }}
                                    <span v-if="fatsecretTestResult.latency_ms"> | Latency: {{ fatsecretTestResult.latency_ms }} ms</span>
                                </p>
                            </div>
                        </div>

                        <div class="px-4 sm:px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5">
                            <button
                                type="button"
                                @click="runTestFatsecret"
                                :disabled="isFatsecretTesting"
                                class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-3.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                            >
                                <Loader2 v-if="isFatsecretTesting" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                <RefreshCw v-else class="h-3.5 w-3.5 text-slate-600" aria-hidden="true" />
                                <span>{{ isFatsecretTesting ? 'Menguji FatSecret...' : 'Uji Koneksi FatSecret' }}</span>
                            </button>

                            <button
                                type="submit"
                                :disabled="formFatsecret.processing"
                                class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-4 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-1"
                            >
                                <Loader2 v-if="formFatsecret.processing" class="h-3.5 w-3.5 animate-spin" aria-hidden="true" />
                                <Save v-else class="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Simpan Konfigurasi FatSecret</span>
                            </button>
                        </div>
                    </form>

                    <aside class="lg:col-span-4 rounded-xl bg-white border border-slate-200 p-4 sm:p-5 space-y-3 min-w-0">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600">
                            Catatan Operasional Gizi
                        </h3>
                        <p class="text-xs text-slate-700 leading-relaxed">
                            Pencarian bahan makanan pada modul <strong>Gizi</strong> otomatis menggunakan katalog lokal ({{ fmtNum(props.fatsecretInfo?.local_catalog_count || 0) }} bahan) apabila FatSecret Live API belum aktif atau terkena pembatasan IP.
                        </p>
                        <a
                            href="https://platform.fatsecret.com/"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1 text-xs font-semibold text-blue-600 hover:text-blue-700 hover:underline"
                        >
                            <span>Buka Portal Developer FatSecret</span>
                            <ExternalLink class="h-3.5 w-3.5" aria-hidden="true" />
                        </a>
                    </aside>
                </div>
            </div>
        </div>

        <!-- MODAL IMPOR KONFIGURASI LAYANAN (JSON) -->
        <Teleport to="body">
            <div
                v-if="isImportModalOpen"
                role="dialog"
                aria-modal="true"
                aria-labelledby="import-layanan-title"
                tabindex="-1"
                @keydown.esc="closeImportModal"
                class="fixed inset-0 z-[9999] flex items-center justify-center p-3 sm:p-4 overflow-y-auto"
            >
                <div
                    class="fixed inset-0 bg-slate-950/60"
                    @click="closeImportModal"
                ></div>

                <div class="relative z-10 w-full max-w-lg max-h-[92dvh] flex flex-col rounded-2xl bg-white border border-slate-200 shadow-lg overflow-hidden my-auto">
                    <div class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3 shrink-0">
                        <div>
                            <h2 id="import-layanan-title" class="text-sm font-bold text-slate-900">
                                Impor Konfigurasi Layanan
                            </h2>
                            <p class="text-xs text-slate-600 mt-0.5">
                                Pulihkan pengaturan Database, Storage, Mail, FatSecret, dan AI dari file JSON.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="closeImportModal"
                            aria-label="Tutup dialog impor layanan"
                            class="h-9 w-9 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-200/60 flex items-center justify-center cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                        >
                            <X class="h-4 w-4" aria-hidden="true" />
                        </button>
                    </div>

                    <form @submit.prevent="submitImportConfig" class="p-5 space-y-4 text-xs flex-1 min-h-0 overflow-y-auto">
                        <div class="space-y-1.5">
                            <label for="layanan-import-file" class="block font-semibold text-slate-800">
                                Pilih Berkas Konfigurasi (.json) <span class="text-rose-600">*</span>
                            </label>
                            <input
                                id="layanan-import-file"
                                ref="importFileInputRef"
                                type="file"
                                accept=".json,application/json"
                                @change="handleImportFileChange"
                                class="block w-full text-xs text-slate-700 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border file:border-slate-300 file:text-xs file:font-semibold file:bg-slate-50 file:text-slate-800 hover:file:bg-slate-100 cursor-pointer border border-slate-300 rounded-xl p-1.5 bg-white"
                            />
                        </div>

                        <div
                            v-if="importParseError || importForm.errors.file"
                            class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 flex items-start gap-2"
                        >
                            <AlertCircle class="h-4 w-4 text-rose-700 shrink-0 mt-0.5" aria-hidden="true" />
                            <span>{{ importParseError || importForm.errors.file }}</span>
                        </div>

                        <div
                            v-if="importPreview"
                            class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 space-y-2"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold text-emerald-900">
                                    Layanan Terdeteksi dalam Berkas:
                                </span>
                                <span v-if="importPreview.exportedAt" class="text-[11px] text-emerald-800 font-mono">
                                    {{ String(importPreview.exportedAt).slice(0, 19).replace('T', ' ') }}
                                </span>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <span
                                    v-for="sec in importPreview.sections"
                                    :key="sec"
                                    class="px-2 py-1 rounded-md bg-white border border-emerald-300 text-emerald-900 font-semibold text-[11px]"
                                >
                                    {{ sec }}
                                </span>
                            </div>
                        </div>

                        <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs leading-relaxed">
                            File ekspor berisi kredensial aktif semua layanan. Pastikan hanya mengimpor berkas hasil ekspor resmi SIPEGE.
                        </div>

                        <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 pt-3 border-t border-slate-200">
                            <button
                                type="button"
                                @click="closeImportModal"
                                :disabled="importForm.processing"
                                class="min-h-[40px] px-4 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-semibold cursor-pointer text-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="!importForm.file || Boolean(importParseError) || importForm.processing"
                                class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-4 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-semibold cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                            >
                                <Loader2 v-if="importForm.processing" class="h-3.5 w-3.5 animate-spin shrink-0" aria-hidden="true" />
                                <Upload v-else class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                <span>{{ importForm.processing ? 'Mengimpor...' : 'Impor &amp; Terapkan' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
