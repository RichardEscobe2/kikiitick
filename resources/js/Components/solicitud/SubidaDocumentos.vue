<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { CircleCheck, RefreshCw, TriangleAlert } from 'lucide-vue-next';
import DocumentoUploader from '../ui/DocumentoUploader.vue';
import { useApi } from '../../composables/useApi';
import { motivoDeSubida, subirDocumentoSolicitud } from '../../utils/documentos';

/**
 * Envío de los documentos de una solicitud recién creada, uno por uno y a la vista: nombre, tamaño, avance y motivo si
 * falla. Solo avisa «completa» cuando TODOS llegaron; si alguno falló, la persona reintenta, lo cambia o decide seguir.
 */
const props = defineProps({
  solicitudId: { type: Number, required: true },
  /** [{ tipo, etiqueta, archivo }] */
  documentos: { type: Array, required: true },
});
const emit = defineEmits(['completa', 'continuar']);
const api = useApi();

const filas = reactive(props.documentos.map((d) => ({ ...d, estado: 'pendiente', progreso: 0, error: '' })));
const enviando = ref(false);
const fallidos = computed(() => filas.filter((f) => f.estado === 'error').length);
const subidos = computed(() => filas.filter((f) => f.estado === 'subido').length);

async function subir(lista) {
  enviando.value = true;
  for (const fila of lista) {
    if (!fila.archivo || fila.estado === 'subido') continue;
    Object.assign(fila, { estado: 'subiendo', progreso: 0, error: '' });
    try {
      await subirDocumentoSolicitud(api, props.solicitudId, fila.tipo, fila.archivo, (p) => { fila.progreso = p; });
      fila.estado = 'subido';
    } catch (e) {
      Object.assign(fila, { estado: 'error', error: motivoDeSubida(e) });
    }
  }
  enviando.value = false;
  if (filas.every((f) => f.estado === 'subido')) emit('completa');
}
const cambiar = (fila, archivo) => { Object.assign(fila, { archivo, estado: 'pendiente', error: '' }); };
const reintentar = () => subir(filas.filter((f) => f.archivo));

onMounted(() => subir(filas));
</script>

<template>
  <section data-testid="subida-documentos" class="card mx-auto w-full max-w-3xl space-y-5 p-6" aria-labelledby="t-subida">
    <div>
      <h2 id="t-subida" class="text-lg font-bold text-ink">Subiendo tus documentos</h2>
      <p class="text-sm text-ink-muted">Tu solicitud #{{ solicitudId }} ya se registró. {{ subidos }} de {{ filas.length }} documento(s) guardados.</p>
    </div>

    <div v-for="f in filas" :key="f.tipo" data-testid="fila-subida" :data-tipo="f.tipo" :data-estado="f.estado">
      <p v-if="f.estado === 'subido'" class="flex min-w-0 items-center gap-2 rounded-xl border border-line p-3 text-sm">
        <CircleCheck class="size-5 shrink-0 text-cta dark:text-emerald-300" aria-hidden="true" />
        <span class="min-w-0 flex-1"><span class="block font-semibold text-ink">{{ f.etiqueta }}</span><span class="block truncate text-xs text-ink-muted" :title="f.archivo.name">{{ f.archivo.name }} · Subido</span></span>
      </p>
      <DocumentoUploader v-else :model-value="f.archivo" :etiqueta="f.etiqueta" :estado="f.estado" :progreso="f.progreso" :error="f.error" :deshabilitado="enviando" @update:model-value="(a) => cambiar(f, a)" />
    </div>

    <template v-if="!enviando && subidos < filas.length">
      <p data-testid="subida-incompleta" role="alert" class="flex items-start gap-2 rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">
        <TriangleAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        <span>{{ fallidos ? `No se ${fallidos === 1 ? 'subió 1 documento' : `subieron ${fallidos} documentos`}.` : 'Faltan documentos por enviar.' }} Reintenta o cambia el archivo.</span>
      </p>
      <div class="flex flex-wrap items-center justify-end gap-3">
        <button type="button" data-testid="continuar-sin-documentos" class="btn-ghost min-h-11 px-4 py-2 text-sm" @click="emit('continuar', filas.length - subidos)">Continuar sin ellos y subirlos después</button>
        <button type="button" data-testid="reintentar-subida" class="btn-primary min-h-11 px-5 py-2 text-sm" :disabled="!filas.some((f) => f.archivo && f.estado !== 'subido')" @click="reintentar"><RefreshCw class="size-4" aria-hidden="true" /> Reintentar</button>
      </div>
    </template>
  </section>
</template>
