import axios from "axios";
import { invalidateVisitedPageCache } from "@/Services/navigationSkeletonState";

window.axios = axios;

window.axios.defaults.headers.common["X-Requested-With"] = "XMLHttpRequest";

window.axios.interceptors.request.use((config) => {
    const method = String(config?.method || "get").toLowerCase();
    if (["post", "put", "patch", "delete"].includes(method)) {
        invalidateVisitedPageCache();
    }
    return config;
});
