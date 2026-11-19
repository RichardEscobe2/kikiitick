<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { X } from 'lucide-vue-next';
import { useRoute } from 'vue-router';

const props = defineProps({
  /** [{ titulo, items: [{ label, to, icon }] }] — salen de config/navConfig.js */
  grupos: { type: Array, required: true },
  titulo: { type: String, default: 'KikiiTick' },
  /** En pantallas chicas el menú es un cajón que se abre y se cierra. */
  movil: { type: Boolean, default: false },
  abierto: { type: Boolean, default: false },
});

const emit = defineEmits(['cerrar']);

const route = useRoute();
const panel = ref(null);
let elementoPrevio = null;

// Cajón móvil: al abrir recibe el foco, Esc lo cierra desde cualquier parte y el foco vuelve a quien lo abrió.
const alTeclear = (e) => { if (e.key === 'Escape' && props.movil && props.abierto) emit('cerrar'); };
onMounted(() => document.addEventListener('keydown', alTeclear));
onBeforeUnmount(() => document.removeEventListener('keydown', alTeclear));
watch(() => props.abierto, (abierto) => {
  if (!props.movil) return;
  if (abierto) {
    elementoPrevio = document.activeElement;
    nextTick(() => panel.value?.querySelector('[data-testid="cerrar-menu"], a')?.focus());
  } else {
    nextTick(() => elementoPrevio?.focus?.());
  }
});
// Por prefijo de ruta (no por registro del router): /admin/solicitudes/7 sigue marcando «Solicitudes».
const esExacto = (to) => route.path === to;
const esActivo = (to) => esExacto(to) || route.path.startsWith(`${to}/`);
</script>

<template>
  <div v-if="movil && abierto" class="fixed inset-0 z-40 bg-night-0/60 lg:hidden" aria-hidden="true" @click="emit('cerrar')" />

  <aside
    ref="panel"
    :inert="movil && !abierto ? true : undefined"
    class="flex w-64 shrink-0 flex-col border-r border-line/60 bg-surface"
    :class="movil
      ? ['fixed inset-y-0 left-0 z-50 transition-transform duration-200 lg:hidden', abierto ? 'translate-x-0' : '-translate-x-full']
      : 'sticky top-0 hidden h-screen lg:flex'"
  >
    <div class="flex h-16 items-center justify-between px-5">
      <router-link to="/" class="text-lg font-black tracking-tight text-ink" aria-label="KikiiTick, ir al sitio">
        Kikii<span class="text-brand-text">Tick</span>
      </router-link>
      <button
        v-if="movil"
        type="button"
        data-testid="cerrar-menu"
        class="rounded-lg p-2 text-ink-muted hover:bg-surface-low lg:hidden"
        aria-label="Cerrar menú de navegación"
        @click="emit('cerrar')"
      >
        <X class="size-5" aria-hidden="true" />
      </button>
    </div>

    <nav aria-label="Navegación principal" class="flex-1 overflow-y-auto px-3 pb-6">
      <section v-for="grupo in grupos" :key="grupo.titulo" class="mb-4">
        <h2 class="px-3 pb-1 pt-3 text-xs font-bold text-ink-muted">{{ grupo.titulo }}</h2>
        <ul class="space-y-0.5">
          <li v-for="item in grupo.items" :key="item.to">
            <router-link v-slot="{ href, navigate }" :to="item.to" custom>
              <!-- 'page' en la ruta exacta; 'true' cuando se está en una pantalla hija de esta sección. -->
              <a
                :href="href"
                :aria-current="esExacto(item.to) ? 'page' : esActivo(item.to) ? 'true' : undefined"
                class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition-colors"
                :class="esActivo(item.to) ? 'bg-brand-soft text-brand-strong dark:text-indigo-200' : 'text-ink-muted hover:bg-surface-low hover:text-ink'"
                @click="(e) => { navigate(e); emit('cerrar'); }"
              >
                <component :is="item.icon" class="size-5 shrink-0" aria-hidden="true" />
                {{ item.label }}
              </a>
            </router-link>
          </li>
        </ul>
      </section>
    </nav>
  </aside>
</template>
