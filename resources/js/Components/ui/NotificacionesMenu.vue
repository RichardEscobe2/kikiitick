<script setup>
import { ZONA } from '../../utils/zona';
import { onBeforeUnmount, onMounted } from 'vue';
import { Bell, CheckCheck } from 'lucide-vue-next';
import Dropdown from './Dropdown.vue';
import { useApi } from '../../composables/useApi';
import { useNotificaciones } from '../../composables/useNotificaciones';

/**
 * Campana de notificaciones del Navbar (RF-25): contador de no leídas (anunciado con `aria-live`) y las últimas 10
 * en un menú accesible. Cada aviso lleva a su pantalla y se marca como leído.
 */
const { items, noLeidas, hayNoLeidas, marcarLeida, marcarTodas, iniciar, detener } = useNotificaciones(useApi());
onMounted(iniciar);
onBeforeUnmount(detener);

const fecha = (iso) => (iso ? new Date(iso).toLocaleDateString('es-MX', { timeZone: ZONA, day: 'numeric', month: 'short' }) : '');
const recientes = () => items.value.slice(0, 10);
</script>

<template>
  <div class="relative">
  <Dropdown :etiqueta="hayNoLeidas ? `Notificaciones, ${noLeidas} sin leer` : 'Notificaciones'" clase-panel="w-80 max-sm:fixed max-sm:left-4 max-sm:right-4 max-sm:top-16 max-sm:w-auto max-sm:max-w-none" clase-disparador="relative flex size-11 escritorio:size-10 cursor-pointer items-center justify-center rounded-full text-ink-muted transition-colors hover:bg-surface-low hover:text-ink">
    <template #disparador>
      <Bell class="size-5" aria-hidden="true" />
      <span v-if="hayNoLeidas" data-testid="contador-notificaciones" class="absolute -right-0.5 -top-0.5 flex min-w-5 items-center justify-center rounded-full bg-danger px-1 text-[11px] font-bold leading-5 text-white" aria-hidden="true">{{ noLeidas > 9 ? '9+' : noLeidas }}</span>
    </template>

    <div class="flex items-center justify-between gap-2 border-b border-line/60 bg-surface-low px-4 py-2.5">
      <p class="text-sm font-bold text-ink">Notificaciones</p>
      <button v-if="hayNoLeidas" type="button" role="menuitem" data-testid="leer-todas" class="inline-flex cursor-pointer items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold text-brand-text hover:bg-brand-soft focus-visible:bg-brand-soft" @click="marcarTodas">
        <CheckCheck class="size-4" aria-hidden="true" /> Marcar todas como leídas
      </button>
    </div>

    <p v-if="!items.length" data-testid="sin-notificaciones" class="px-4 py-8 text-center text-sm text-ink-muted">No tienes notificaciones.</p>
    <ul v-else class="max-h-96 divide-y divide-line/50 overflow-y-auto">
      <li v-for="n in recientes()" :key="n.id">
        <router-link
          :to="n.url || '/'"
          role="menuitem"
          data-testid="notificacion"
          :data-leida="String(n.leida)"
          class="block px-4 py-3 text-left hover:bg-brand-soft focus-visible:bg-brand-soft"
          :class="n.leida ? '' : 'bg-brand-soft/40'"
          @click="marcarLeida(n.id)"
        >
          <span class="flex items-start justify-between gap-2">
            <span class="text-sm font-semibold text-ink">{{ n.titulo }}<span v-if="!n.leida" class="sr-only"> (sin leer)</span></span>
            <span class="shrink-0 text-[11px] text-ink-muted">{{ fecha(n.creada_en) }}</span>
          </span>
          <span class="mt-0.5 line-clamp-2 block text-xs text-ink-muted">{{ n.mensaje }}</span>
        </router-link>
      </li>
    </ul>
  </Dropdown>
  <p class="sr-only" role="status" aria-live="polite" data-testid="anuncio-notificaciones">{{ hayNoLeidas ? `Tienes ${noLeidas} notificaciones sin leer.` : '' }}</p>
  </div>
</template>
