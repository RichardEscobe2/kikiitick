import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue'; // 👈 1. Agregamos esta importación

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
        vue(), // 👈 2. Agregamos el plugin de Vue aquí
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});