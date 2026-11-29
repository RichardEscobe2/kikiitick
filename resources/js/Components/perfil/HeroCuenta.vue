<script setup>
import InsigniasCuenta from './InsigniasCuenta.vue';

/** Cabecera de «Mi perfil» en móvil: identidad y accesos rápidos con el dato real de cada uno. */
defineProps({
  usuario: { type: Object, default: null },
  iniciales: { type: String, required: true },
  rol: { type: String, required: true },
  /** [{ clave, etiqueta, valor, to, icono }] */
  metricas: { type: Array, default: () => [] },
});
</script>

<template>
  <header class="card overflow-hidden" data-testid="identidad">
    <div class="flex flex-col items-center gap-1 bg-gradient-to-b from-brand-soft to-transparent px-4 pb-3 pt-5 text-center">
      <div class="flex size-[72px] shrink-0 items-center justify-center rounded-full bg-brand p-1" aria-hidden="true" data-testid="avatar">
        <span class="flex size-16 items-center justify-center rounded-full bg-surface text-xl font-black text-brand-text" data-testid="iniciales">{{ iniciales }}</span>
      </div>
      <h2 class="mt-1 w-full truncate text-xl font-extrabold text-ink" :title="usuario?.nombre">{{ usuario?.nombre }}</h2>
      <p class="w-full truncate text-sm text-ink-muted" :title="usuario?.correo">{{ usuario?.correo }}</p>
      <InsigniasCuenta class="mt-1" :rol="rol" :verificado="!!usuario?.correo_verificado_at" />
    </div>
    <ul v-if="metricas.length" class="grid gap-2 p-3 pt-1" :class="metricas.length === 3 ? 'grid-cols-3' : 'grid-cols-2'" aria-label="Accesos rápidos de tu cuenta">
      <li v-for="m in metricas" :key="m.clave" class="min-w-0">
        <router-link :to="m.to" :data-metrica="m.clave" class="flex h-full min-h-[76px] flex-col items-center justify-center gap-0.5 rounded-2xl bg-surface-low px-1 py-2 text-center active:bg-brand-soft">
          <component :is="m.icono" class="size-4 text-brand-text" aria-hidden="true" />
          <span class="line-clamp-2 w-full break-words text-sm font-black leading-tight text-ink" data-testid="valor-metrica">{{ m.valor }}</span>
          <span class="w-full truncate text-[11px] font-semibold text-ink-muted">{{ m.etiqueta }}</span>
        </router-link>
      </li>
    </ul>
  </header>
</template>
