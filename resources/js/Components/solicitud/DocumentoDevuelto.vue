<script setup>
import { ref } from 'vue';
import { TriangleAlert } from 'lucide-vue-next';
import DocumentoUploader from '../ui/DocumentoUploader.vue';
import { useApi } from '../../composables/useApi';
import { motivoDeSubida } from '../../utils/documentos';

/** Un documento que el administrador devolvió: muestra el motivo y permite volver a subirlo (A-01). */
const props = defineProps({
  solicitudId: { type: Number, required: true },
  documento: { type: Object, required: true },
});
const emit = defineEmits(['resubido']);

const TIPOS = { constancia_fiscal: 'constancia de situación fiscal', identificacion_oficial: 'identificación oficial', acta_constitutiva: 'acta constitutiva', comprobante_pago: 'comprobante de pago', firma_digital: 'firma digital' };
const api = useApi();
const archivo = ref(null);
const error = ref('');
const enviando = ref(false);

async function subir() {
  if (!archivo.value) return;
  error.value = '';
  enviando.value = true;
  try {
    const fd = new FormData();
    fd.append('tipo', props.documento.tipo);
    fd.append('archivo', archivo.value);
    await api.post(`/api/solicitudes-organizador/${props.solicitudId}/documentos`, fd, { silencioso: true });
    archivo.value = null;
    emit('resubido');
  } catch (e) {
    error.value = motivoDeSubida(e);
  } finally {
    enviando.value = false;
  }
}
</script>

<template>
  <div data-testid="documento-devuelto" role="alert" class="space-y-3 rounded-2xl border border-danger/30 bg-danger-soft p-4">
    <p class="flex items-start gap-2 text-sm text-danger dark:text-rose-200">
      <TriangleAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
      <span>Tu {{ TIPOS[documento.tipo] ?? documento.tipo }} fue devuelto: <strong>{{ documento.motivo_rechazo }}</strong></span>
    </p>
    <DocumentoUploader v-model="archivo" :etiqueta="`Nueva ${TIPOS[documento.tipo] ?? 'versión'}`" descripcion="PDF, JPG o PNG de hasta 10 MB." :error="error" />
    <div class="flex justify-end"><button type="button" data-testid="resubir" class="btn-primary px-4 py-2 text-sm" :disabled="!archivo || enviando" @click="subir">{{ enviando ? 'Enviando…' : 'Volver a subirlo' }}</button></div>
  </div>
</template>
