import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

// En Docker (compose.dev.yml) Vite escucha en todas las interfaces y anuncia la URL publicada en el host,
// para que el navegador cargue los assets y el HMR desde localhost:5190.
const devOrigin = process.env.VITE_DEV_ORIGIN
    ? new URL(process.env.VITE_DEV_ORIGIN)
    : null;

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/app.ts'],
            ssr: 'resources/js/ssr.ts',
            refresh: true,
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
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
    server: {
        ...(devOrigin && {
            host: '0.0.0.0',
            port: 5173,
            strictPort: true,
            origin: devOrigin.origin,
            cors: true,
            hmr: {
                host: devOrigin.hostname,
                clientPort: Number(devOrigin.port),
            },
        }),
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/vendor/**',
                '**/storage/**',
            ],
        },
    },
});
