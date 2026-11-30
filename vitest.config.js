import { defineConfig } from 'vitest/config';
import vue from '@vitejs/plugin-vue';

// Config de pruebas separada de vite.config.js (que carga laravel-vite-plugin y fuentes).
export default defineConfig({
    plugins: [vue()],
    test: {
        // La zona no debe depender del equipo: las pruebas corren en la del negocio (zona.test.js verifica otra).
        env: { TZ: 'America/Mexico_City' },
        environment: 'jsdom',
        include: ['resources/js/**/*.test.js'],
        setupFiles: ['./vitest.setup.js'],
    },
});
