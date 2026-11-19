<script setup>
import { computed } from 'vue';
import { LogOut, Menu, Moon, Sun } from 'lucide-vue-next';
import { ROLES_ETIQUETA } from '../../config/navConfig';
import { useTheme } from '../../composables/useTheme';

const props = defineProps({
  usuario: { type: Object, default: null },
});

defineEmits(['menu', 'salir']);

const { esOscuro, forzadoClaro, alternar } = useTheme();
const rolEtiqueta = computed(() => ROLES_ETIQUETA[props.usuario?.rol] ?? '');
</script>

<template>
  <header class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-line/60 bg-surface/90 px-4 backdrop-blur lg:px-8">
    <button
      type="button"
      data-testid="abrir-menu"
      class="-ml-2 rounded-lg p-2 text-ink-muted hover:bg-surface-low lg:hidden"
      aria-label="Abrir menú de navegación"
      @click="$emit('menu')"
    >
      <Menu class="size-5" aria-hidden="true" />
    </button>

    <div class="min-w-0 flex-1"><slot /></div>

    <button
      type="button"
      data-testid="tema"
      class="rounded-lg p-2 text-ink-muted hover:bg-surface-low disabled:cursor-not-allowed disabled:opacity-40"
      :disabled="forzadoClaro"
      :title="forzadoClaro ? 'Esta pantalla aún no tiene modo oscuro' : undefined"
      :aria-pressed="esOscuro ? 'true' : 'false'"
      :aria-label="esOscuro ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
      @click="alternar"
    >
      <Sun v-if="esOscuro" class="size-5" aria-hidden="true" />
      <Moon v-else class="size-5" aria-hidden="true" />
    </button>

    <div v-if="usuario" class="hidden text-right leading-tight sm:block">
      <p class="truncate text-sm font-semibold text-ink">{{ usuario.nombre }}</p>
      <p class="text-xs text-ink-muted">{{ rolEtiqueta }}</p>
    </div>

    <button
      type="button"
      data-testid="salir"
      class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-ink-muted hover:bg-surface-low"
      @click="$emit('salir')"
    >
      <LogOut class="size-4" aria-hidden="true" />
      <span class="hidden sm:inline">Cerrar sesión</span>
      <span class="sr-only sm:hidden">Cerrar sesión</span>
    </button>
  </header>
</template>
