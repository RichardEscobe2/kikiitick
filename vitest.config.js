import { defineConfig } from 'vitest/config';
import vue from '@vitejs/plugin-vue';

// Config de pruebas separada de vite.config.js (que carga laravel-vite-plugin y fuentes).
export default defineConfig({
    plugins: [vue()],
    test: {
        environment: 'jsdom',
        include: ['resources/js/**/*.test.js'],
        setupFiles: ['./vitest.setup.js'],
    },
});
