<script setup>
import { computed, ref } from 'vue';
import { CircleCheck, Clock, FileText, Trash2, Upload } from 'lucide-vue-next';
import { ACCEPT_DOCUMENTO, MAX_MB_DOCUMENTO, validarArchivo } from '../../utils/documentos';
import { formatBytes } from '../../utils/format';

const props = defineProps({
  etiqueta: { type: String, required: true },
  descripcion: { type: String, default: '' },
  /** Archivo elegido todavía no enviado */
  modelValue: { type: Object, default: null },
  /** Documento ya guardado en el servidor: { nombre_original, tamano_bytes, verificado_at } */
  existente: { type: Object, default: null },
  /** Mensaje de error que devolvió el servidor */
  error: { type: String, default: '' },
  maxMb: { type: Number, default: MAX_MB_DOCUMENTO },
  deshabilitado: { type: Boolean, default: false },
  /** Estado del envío del archivo elegido: '' (aún no se envía) | 'pendiente' | 'subiendo' | 'subido' | 'error' */
  estado: { type: String, default: '' },
  /** Porcentaje enviado mientras `estado` es 'subiendo' */
  progreso: { type: Number, default: 0 },
});

const emit = defineEmits(['update:modelValue', 'error']);

const id = `doc-${Math.random().toString(36).slice(2, 8)}`;
const errorLocal = ref('');
const arrastrando = ref(false);
const mensajeError = computed(() => errorLocal.value || props.error);
const textoEstado = computed(() => ({
  pendiente: 'En espera',
  subiendo: props.progreso >= 100 ? 'Guardando…' : `Subiendo… ${props.progreso} %`,
  subido: 'Subido',
  error: 'No se subió',
}[props.estado] ?? 'Listo para enviar'));
const COLOR_ESTADO = { subido: 'text-cta dark:text-emerald-300', error: 'text-danger dark:text-rose-300' };

const recibir = (archivo) => {
  if (!archivo) return;
  const motivo = validarArchivo(archivo, { maxMb: props.maxMb });
  if (motivo) {
    // Se nombra el archivo rechazado: puede haber otro ya elegido en el campo.
    errorLocal.value = `«${archivo.name}» (${formatBytes(archivo.size)}): ${motivo}`;
    emit('error', errorLocal.value);
    return;
  }
  errorLocal.value = '';
  emit('update:modelValue', archivo);
};

const alElegir = (e) => {
  recibir(e.target.files?.[0]);
  e.target.value = ''; // permite volver a elegir el mismo archivo tras quitarlo o corregirlo
};
const alSoltar = (e) => {
  arrastrando.value = false;
  if (!props.deshabilitado) recibir(e.dataTransfer?.files?.[0]);
};
const quitar = () => {
  errorLocal.value = '';
  emit('update:modelValue', null);
};
</script>

<template>
  <div>
    <label :for="id" class="text-sm font-semibold text-ink">{{ etiqueta }}</label>
    <p v-if="descripcion" :id="`${id}-ayuda`" class="text-xs text-ink-muted">{{ descripcion }}</p>

    <div
      v-if="existente && !modelValue"
      class="mt-2 flex items-center gap-3 rounded-xl border border-line bg-surface-low p-3"
    >
      <FileText class="size-5 shrink-0 text-brand-text" aria-hidden="true" />
      <div class="min-w-0 flex-1 text-sm">
        <p class="truncate font-semibold text-ink">{{ existente.nombre_original }}</p>
        <p class="flex items-center gap-1 text-xs" :class="existente.verificado_at ? 'text-cta dark:text-emerald-300' : 'text-ink-muted'">
          <CircleCheck v-if="existente.verificado_at" class="size-3.5" aria-hidden="true" />
          <Clock v-else class="size-3.5" aria-hidden="true" />
          {{ existente.verificado_at ? 'Verificado' : 'Pendiente de verificación' }} · {{ formatBytes(existente.tamano_bytes) }}
        </p>
      </div>
    </div>

    <!-- El input real queda accesible por teclado; la zona visual solo lo complementa. -->
    <input
      :id="id"
      type="file"
      class="peer sr-only"
      :accept="ACCEPT_DOCUMENTO"
      :disabled="deshabilitado"
      :aria-invalid="mensajeError ? 'true' : undefined"
      :aria-describedby="descripcion ? `${id}-ayuda` : undefined"
      @change="alElegir"
    />

    <div v-if="modelValue" class="mt-2 flex items-center gap-3 rounded-xl border border-line p-3">
      <FileText class="size-5 shrink-0 text-brand-text" aria-hidden="true" />
      <div class="min-w-0 flex-1 text-sm">
        <p class="truncate font-semibold text-ink" :title="modelValue.name">{{ modelValue.name }}</p>
        <p class="text-xs text-ink-muted">{{ formatBytes(modelValue.size) }} · <span data-testid="estado-archivo" role="status" :class="COLOR_ESTADO[estado]">{{ textoEstado }}</span></p>
        <div v-if="estado === 'subiendo'" class="mt-1 h-1.5 overflow-hidden rounded-full bg-line/70" role="progressbar" :aria-label="`Subida de ${modelValue.name}`" :aria-valuenow="progreso" aria-valuemin="0" aria-valuemax="100"><div class="h-full rounded-full bg-brand" :style="{ width: `${progreso}%` }" /></div>
      </div>
      <button type="button" data-testid="quitar" class="flex min-h-11 min-w-11 items-center justify-center rounded-lg p-2 escritorio:min-h-0 escritorio:min-w-0 text-ink-muted hover:bg-surface-low" :disabled="deshabilitado" :aria-label="`Quitar ${modelValue.name}`" @click="quitar">
        <Trash2 class="size-4" aria-hidden="true" />
      </button>
    </div>

    <label
      v-else
      :for="id"
      data-testid="zona"
      class="mt-2 flex cursor-pointer flex-col items-center gap-1 rounded-xl border-2 border-dashed p-5 text-center text-sm transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-brand"
      :class="[arrastrando ? 'border-brand bg-brand-soft' : 'border-line bg-surface', deshabilitado ? 'cursor-not-allowed opacity-60' : '']"
      @dragover.prevent="arrastrando = !deshabilitado"
      @dragleave="arrastrando = false"
      @drop.prevent="alSoltar"
    >
      <Upload class="size-6 text-brand-text" aria-hidden="true" />
      <p class="text-ink">{{ existente ? 'Reemplazar archivo' : 'Arrastra tu archivo o' }}
        <span class="font-semibold text-brand-strong dark:text-indigo-200">elige uno</span>
      </p>
      <p class="text-xs text-ink-muted">PDF, JPG o PNG · hasta {{ maxMb }} MB</p>
    </label>

    <p v-if="mensajeError" role="alert" class="mt-1.5 text-sm font-semibold text-danger">{{ mensajeError }}</p>
  </div>
</template>
