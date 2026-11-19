<script setup>
import { ref, watch } from 'vue';
import ModalBase from './ModalBase.vue';

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  titulo: { type: String, required: true },
  mensaje: { type: String, default: '' },
  confirmar: { type: String, default: 'Confirmar' },
  cancelar: { type: String, default: 'Cancelar' },
  tono: { type: String, default: 'brand', validator: (v) => ['brand', 'danger'].includes(v) },
  cargando: { type: Boolean, default: false },
  pedirMotivo: { type: Boolean, default: false },
  motivoRequerido: { type: Boolean, default: false },
  motivoEtiqueta: { type: String, default: 'Motivo' },
});

const emit = defineEmits(['update:modelValue', 'confirm', 'cancel']);

const motivo = ref('');
const errorMotivo = ref('');
const idMotivo = `motivo-${Math.random().toString(36).slice(2, 8)}`;

// Cada vez que se abre arranca limpio.
watch(() => props.modelValue, (abierto) => { if (abierto) { motivo.value = ''; errorMotivo.value = ''; } });

const alConfirmar = () => {
  if (props.pedirMotivo && props.motivoRequerido && !motivo.value.trim()) {
    errorMotivo.value = 'Escribe el motivo para continuar.';
    return;
  }
  errorMotivo.value = '';
  emit('confirm', props.pedirMotivo ? motivo.value.trim() : undefined);
};

const alCancelar = () => {
  emit('cancel');
  emit('update:modelValue', false);
};
</script>

<template>
  <ModalBase :model-value="modelValue" :titulo="titulo" tamano="sm" @update:model-value="(v) => (v ? emit('update:modelValue', v) : alCancelar())">
    <p v-if="mensaje" class="text-sm leading-relaxed text-ink-muted">{{ mensaje }}</p>

    <div v-if="pedirMotivo" class="mt-4">
      <label :for="idMotivo" class="mb-1 block text-sm font-semibold text-ink">{{ motivoEtiqueta }}<span v-if="motivoRequerido" aria-hidden="true"> *</span></label>
      <textarea
        :id="idMotivo"
        v-model="motivo"
        rows="3"
        class="w-full rounded-xl border border-line bg-surface p-3 text-sm text-ink"
        :aria-invalid="errorMotivo ? 'true' : undefined"
        :aria-describedby="errorMotivo ? `${idMotivo}-error` : undefined"
      />
      <p v-if="errorMotivo" :id="`${idMotivo}-error`" role="alert" class="mt-1 text-sm font-semibold text-danger">{{ errorMotivo }}</p>
    </div>

    <template #footer>
      <button type="button" data-testid="cancelar" class="btn-ghost px-4 py-2.5" :disabled="cargando" @click="alCancelar">{{ cancelar }}</button>
      <button
        type="button"
        data-testid="confirmar"
        class="px-4 py-2.5"
        :class="tono === 'danger' ? 'btn-danger' : 'btn-primary'"
        :disabled="cargando"
        @click="alConfirmar"
      >{{ cargando ? 'Procesando…' : confirmar }}</button>
    </template>
  </ModalBase>
</template>
