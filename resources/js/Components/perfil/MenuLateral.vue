<script setup>
import { ChevronRight, Cookie, LogOut } from 'lucide-vue-next';
import { useConsentimiento } from '../../composables/useConsentimiento';
import InsigniasCuenta from './InsigniasCuenta.vue';

/** Panel izquierdo de «Mi perfil» en escritorio: identidad, secciones, accesos del rol y cierre de sesión. */
defineProps({
  usuario: { type: Object, default: null },
  iniciales: { type: String, required: true },
  rol: { type: String, required: true },
  secciones: { type: Array, required: true },
  activa: { type: String, required: true },
  accesos: { type: Array, default: () => [] },
});
defineEmits(['salir']);
const { configurar } = useConsentimiento();
</script>

<template>
  <aside class="w-80 shrink-0 space-y-4" data-testid="menu-lateral">
    <header class="card overflow-hidden" data-testid="identidad">
      <div class="flex flex-col items-center gap-1 bg-gradient-to-b from-brand-soft to-transparent p-5 text-center">
        <div class="flex size-[72px] shrink-0 items-center justify-center rounded-full bg-brand p-1" aria-hidden="true" data-testid="avatar">
          <span class="flex size-16 items-center justify-center rounded-full bg-surface text-xl font-black text-brand-text" data-testid="iniciales">{{ iniciales }}</span>
        </div>
        <h2 class="mt-1 w-full truncate text-lg font-extrabold text-ink" :title="usuario?.nombre">{{ usuario?.nombre }}</h2>
        <p class="w-full truncate text-sm text-ink-muted" :title="usuario?.correo">{{ usuario?.correo }}</p>
        <InsigniasCuenta class="mt-1" :rol="rol" :verificado="!!usuario?.correo_verificado_at" />
      </div>
    </header>

    <nav class="card space-y-1 p-2" aria-label="Secciones de tu perfil">
      <router-link v-for="s in secciones" :key="s.slug" :to="`/perfil/${s.slug}`" :data-testid="`opcion-${s.slug}`" :aria-current="activa === s.slug ? 'page' : undefined"
        class="relative flex min-h-11 items-center gap-3 rounded-xl py-2 pl-4 pr-3 text-sm font-semibold"
        :class="activa === s.slug ? 'bg-brand-soft text-brand-text' : 'text-ink hover:bg-surface-low'">
        <span v-if="activa === s.slug" class="absolute inset-y-2 left-0 w-1 rounded-full bg-brand" data-testid="indicador-activo" aria-hidden="true" />
        <component :is="s.icono" class="size-5 shrink-0" aria-hidden="true" />
        <span class="min-w-0 flex-1 truncate" data-testid="titulo-opcion">{{ s.menu }}</span>
      </router-link>
    </nav>

    <nav v-if="accesos.length" class="card space-y-1 p-2" aria-label="Accesos rápidos" data-testid="mas-opciones">
      <p class="px-3 pt-1 text-xs font-bold uppercase tracking-wide text-ink-muted">Accesos rápidos</p>
      <router-link v-for="a in accesos" :key="a.to" :to="a.to" :title="a.detalle" class="flex min-h-11 items-center gap-3 rounded-xl py-2 pl-4 pr-3 text-sm font-semibold text-ink hover:bg-surface-low">
        <component :is="a.icon" class="size-5 shrink-0 text-ink-muted" aria-hidden="true" />
        <span class="min-w-0 flex-1 truncate" data-testid="titulo-opcion">{{ a.label }}</span>
        <ChevronRight class="size-4 shrink-0 text-ink-muted" aria-hidden="true" />
      </router-link>
    </nav>

    <button type="button" data-testid="preferencias-cookies-perfil" class="card flex min-h-12 w-full cursor-pointer items-center gap-3 px-6 text-sm font-semibold text-ink hover:bg-surface-low" @click="configurar">
      <Cookie class="size-5 shrink-0 text-ink-muted" aria-hidden="true" /> Preferencias de cookies
    </button>

    <button type="button" data-testid="cerrar-sesion" class="card flex min-h-12 w-full cursor-pointer items-center justify-center gap-2 text-sm font-bold text-danger hover:bg-surface-low dark:text-rose-300" @click="$emit('salir')">
      <LogOut class="size-5" aria-hidden="true" /> Cerrar sesión
    </button>
  </aside>
</template>
