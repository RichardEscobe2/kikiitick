<script setup>
import { computed, reactive } from 'vue';
import DocumentoUploader from '../ui/DocumentoUploader.vue';
import { useApi } from '../../composables/useApi';
import { motivoDeSubida, subirDocumentoSolicitud } from '../../utils/documentos';

/**
 * Documentos de una solicitud abierta: subir los que faltan o reemplazar los que aún no se verifican. Cada archivo se
 * envía al elegirlo y por separado. Los devueltos tienen su propio aviso con el motivo (`DocumentoDevuelto`).
 */
const props = defineProps({ solicitud: { type: Object, required: true } });
const emit = defineEmits(['subido']);
const api = useApi();

const TIPOS = [
  ['constancia_fiscal', 'Constancia de situación fiscal'],
  ['identificacion_oficial', 'Identificación oficial del representante'],
  ['acta_constitutiva', 'Acta constitutiva'],
];
const envios = reactive(Object.fromEntries(TIPOS.map(([t]) => [t, { archivo: null, estado: '', progreso: 0, error: '' }])));
const existente = (tipo) => props.solicitud.documentos?.find((d) => d.tipo === tipo) ?? null;
const filas = computed(() => TIPOS.map(([tipo, etiqueta]) => ({ tipo, etiqueta, doc: existente(tipo) })).filter((f) => f.doc?.estatus !== 'rechazado'));
const verificado = (d) => d?.estatus === 'verificado' || Boolean(d?.verificado_at);

async function subir(tipo) {
  const envio = envios[tipo];
  Object.assign(envio, { estado: 'subiendo', progreso: 0, error: '' });
  try {
    await subirDocumentoSolicitud(api, props.solicitud.id, tipo, envio.archivo, (p) => { envio.progreso = p; });
    Object.assign(envio, { archivo: null, estado: '' });
    emit('subido');
  } catch (e) {
    Object.assign(envio, { estado: 'error', error: motivoDeSubida(e) });
  }
}
const elegir = (tipo, archivo) => {
  Object.assign(envios[tipo], { archivo, estado: '', error: '' });
  if (archivo) subir(tipo);
};
</script>

<template>
  <section data-testid="documentos-solicitud" class="card space-y-5 p-6" aria-labelledby="t-mis-docs">
    <div>
      <h2 id="t-mis-docs" class="font-bold text-ink">Tus documentos</h2>
      <p class="text-xs text-ink-muted">PDF, JPG o PNG de hasta 10 MB. Cada archivo se envía al elegirlo; los ya verificados no se cambian.</p>
    </div>
    <div v-for="f in filas" :key="f.tipo" data-testid="mi-documento" :data-tipo="f.tipo">
      <template v-if="verificado(f.doc)">
        <p class="text-sm font-semibold text-ink">{{ f.etiqueta }}</p>
        <p class="truncate text-xs text-cta dark:text-emerald-300" :title="f.doc.nombre_original">Verificado · {{ f.doc.nombre_original }}</p>
      </template>
      <template v-else>
        <DocumentoUploader :model-value="envios[f.tipo].archivo" :etiqueta="f.etiqueta" :existente="f.doc" :estado="envios[f.tipo].estado" :progreso="envios[f.tipo].progreso" :error="envios[f.tipo].error"
          :deshabilitado="envios[f.tipo].estado === 'subiendo'" @update:model-value="(a) => elegir(f.tipo, a)" />
        <button v-if="envios[f.tipo].estado === 'error'" type="button" data-testid="reintentar-documento" class="btn-secondary mt-2 min-h-11 px-4 py-2 text-sm" @click="subir(f.tipo)">Reintentar</button>
      </template>
    </div>
  </section>
</template>
