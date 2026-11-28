<script setup>
import { AlertCircle, CheckCircle2, Info, TriangleAlert, X } from 'lucide-vue-next';
import { useToast } from '../../composables/useToast';

const { toasts, quitar } = useToast();

const ICONOS = { exito: CheckCircle2, error: AlertCircle, aviso: TriangleAlert, info: Info };
const ESTILOS = {
  exito: 'border-cta-accent/40 text-cta dark:text-emerald-200',
  error: 'border-danger/40 text-danger dark:text-rose-200',
  aviso: 'border-amber-400/60 text-amber-800 dark:text-amber-200',
  info: 'border-brand/30 text-brand-strong dark:text-indigo-200',
};
</script>

<template>
  <div role="region" aria-label="Notificaciones" class="pointer-events-none fixed bottom-[calc(5rem+env(safe-area-inset-bottom))] right-4 z-[60] escritorio:bottom-4 flex w-[min(24rem,calc(100vw-2rem))] flex-col gap-2">
    <div
      v-for="t in toasts"
      :key="t.id"
      :role="t.tipo === 'error' ? 'alert' : 'status'"
      class="pointer-events-auto flex items-start gap-3 rounded-xl border bg-surface p-3.5 shadow-lift"
      :class="ESTILOS[t.tipo]"
    >
      <component :is="ICONOS[t.tipo]" class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
      <div class="min-w-0 flex-1 text-sm">
        <p v-if="t.titulo" class="font-bold">{{ t.titulo }}</p>
        <p class="text-ink">{{ t.mensaje }}</p>
      </div>
      <button type="button" aria-label="Cerrar aviso" class="rounded p-1 text-ink-muted hover:bg-surface-low" @click="quitar(t.id)">
        <X class="size-4" aria-hidden="true" />
      </button>
    </div>
  </div>
</template>
