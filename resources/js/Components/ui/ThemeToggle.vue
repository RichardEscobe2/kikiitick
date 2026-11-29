<script setup>
import { Moon, Sun } from 'lucide-vue-next';
import { useTheme } from '../../composables/useTheme';

/** Interruptor claro/oscuro. Vive en el Navbar corporativo, así que está en todas las pantallas. */
const { esOscuro, alternar } = useTheme();
</script>

<template>
  <button
    type="button"
    data-testid="tema"
    class="inline-flex size-11 escritorio:size-10 items-center justify-center rounded-full text-ink-muted transition-colors hover:bg-surface-low hover:text-ink"
    :aria-pressed="esOscuro ? 'true' : 'false'"
    :aria-label="esOscuro ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
    @click="alternar"
  >
    <Sun v-if="esOscuro" class="size-5" aria-hidden="true" />
    <Moon v-else class="size-5" aria-hidden="true" />
  </button>
</template>
