<script setup>
import { nextTick } from 'vue';
import ModalBase from '../ui/ModalBase.vue';

/** Hoja inferior de acciones. `acciones`: [{ id, etiqueta, icono?, peligro?, deshabilitada?, nota? }]. */
defineProps({
  modelValue: { type: Boolean, default: false },
  titulo: { type: String, required: true },
  subtitulo: { type: String, default: '' },
  acciones: { type: Array, default: () => [] },
});
const emit = defineEmits(['update:modelValue', 'elegir']);

// Se cierra y se espera antes de actuar: si la acción abre otro diálogo, el foco y el bloqueo de scroll son suyos.
const elegir = async (id) => {
  emit('update:modelValue', false);
  await nextTick();
  await nextTick();
  emit('elegir', id);
};
</script>

<template>
  <ModalBase :model-value="modelValue" :titulo="titulo" tamano="sm" @update:model-value="(v) => emit('update:modelValue', v)">
    <p v-if="subtitulo" class="-mt-2 mb-3 break-words text-sm text-ink-muted">{{ subtitulo }}</p>
    <slot />
    <ul class="-mx-2 space-y-1" data-testid="hoja-acciones">
      <li v-for="a in acciones" :key="a.id">
        <button
          type="button"
          :data-accion="a.id"
          class="flex min-h-14 w-full cursor-pointer items-center gap-3 rounded-2xl px-3 text-left text-base font-semibold active:bg-surface-low disabled:cursor-not-allowed disabled:opacity-50"
          :class="a.peligro ? 'text-danger dark:text-rose-300' : 'text-ink'"
          :disabled="a.deshabilitada"
          @click="elegir(a.id)"
        >
          <span class="flex size-10 shrink-0 items-center justify-center rounded-full" :class="a.peligro ? 'bg-danger-soft' : 'bg-surface-low'"><component :is="a.icono" v-if="a.icono" class="size-5" aria-hidden="true" /></span>
          <span class="min-w-0">{{ a.etiqueta }}<span v-if="a.nota" class="block text-xs font-normal text-ink-muted">{{ a.nota }}</span></span>
        </button>
      </li>
    </ul>
  </ModalBase>
</template>
