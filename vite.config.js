import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import path from 'path';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/app.jsx', 'resources/js/site/main.js'],
            refresh: true,
        }),
        react(),
    ],
    resolve: {
        alias: {
            '@construtor/page': path.resolve(__dirname, 'resources/js/construtor-pages'),
        },
    },
    server: {
        watch: {
            ignored: ['!**/resources/js/construtor-pages/**'],
        },
    },
});
