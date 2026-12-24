import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            input: 'resources/js/app.js',
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
    build: {
        chunkSizeWarningLimit: 1200,
        rolldownOptions: {
            output: {
                codeSplitting: {
                    groups: [
                        {
                            name: 'vendor-vue',
                            test: /node_modules[\\/](vue|@vue|@inertiajs|axios)[\\/]/,
                            priority: 30,
                        },
                        {
                            name: 'vendor-icons',
                            test: /node_modules[\\/]lucide-vue-next[\\/]/,
                            priority: 25,
                        },
                        {
                            name: 'vendor-primevue',
                            test: /node_modules[\\/](primevue|@primevue|primeicons)[\\/]/,
                            priority: 25,
                        },
                        {
                            name: 'vendor-pdf',
                            test: /node_modules[\\/](jspdf|jspdf-autotable|pdfjs-dist)[\\/]/,
                            priority: 20,
                        },
                        {
                            name: 'vendor-excel',
                            test: /node_modules[\\/]exceljs[\\/]/,
                            priority: 20,
                        },
                        {
                            name: 'vendor-doc',
                            test: /node_modules[\\/](docx|html2canvas)[\\/]/,
                            priority: 20,
                        },
                        {
                            name: 'vendor-map',
                            test: /node_modules[\\/]leaflet[\\/]/,
                            priority: 20,
                        },
                        {
                            name: 'vendor-bgremove',
                            test: /node_modules[\\/](@imgly|onnxruntime-web)[\\/]/,
                            priority: 20,
                        },
                        {
                            name: 'vendor-tiptap',
                            test: /node_modules[\\/](@tiptap|prosemirror)[\\/]/,
                            priority: 20,
                        },
                    ],
                },
            },
        },
    },
});
