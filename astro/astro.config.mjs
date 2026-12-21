import { defineConfig } from 'astro/config';
import vue from '@astrojs/vue';
import tailwindcss from '@tailwindcss/vite';
import { fileURLToPath } from 'node:url';

const laravelRoot = fileURLToPath(new URL('..', import.meta.url));

export default defineConfig({
    site: 'https://app.websweetstudio.com',
    trailingSlash: 'never',
    integrations: [vue()],
    vite: {
        plugins: [tailwindcss()],
        resolve: {
            alias: {
                '@': fileURLToPath(new URL('../resources/js', import.meta.url)),
                '@inertiajs/vue3': fileURLToPath(new URL('./src/shims/inertia.ts', import.meta.url)),
            },
        },
        server: {
            fs: {
                allow: [laravelRoot],
            },
        },
    },
});
