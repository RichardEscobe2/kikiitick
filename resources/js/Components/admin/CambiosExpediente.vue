<script setup>
import { onMounted, ref } from 'vue';
import { Download } from 'lucide-vue-next';
import ConfirmModal from '../ui/ConfirmModal.vue';
import { useApi } from '../../composables/useApi';
import { useNativo } from '../../composables/useNativo';
import { useToast } from '../../composables/useToast';

/** Cambios de expediente de organizadores activos que esperan aprobación. Solo aparece si hay alguno. */
const api = useApi();
const toast = useToast();
const { abrirEnlaceExterno } = useNativo();
const cambios = ref([]);
const rechazo = ref(null);
const trabajando = ref(false);

const CAMPOS = { razon_social: 'Razón social', rfc: 'RFC', regimen_fiscal: 'Régimen fiscal', domicilio_fiscal: 'Domicilio fiscal', codigo_postal_fiscal: 'Código postal', representante_legal: 'Representante legal', correo_facturacion: 'Correo de facturación' };
const cargar = async () => {
  try {
    const r = await api.get('/api/admin/cambios-expediente', { silencioso: true });
    cambios.value = Array.isArray(r) ? r.filter((c) => c.estatus === 'en_revision' && c.etiqueta) : [];
  } catch { cambios.value = []; }
};
onMounted(cargar);

const resolver = async (c, decision, motivo) => {
  trabajando.value = true;
  try {
    await api.put(`/api/admin/cambios-expediente/${c.id}`, { decision, motivo }, { silencioso: true });
    toast.exito(decision === 'aprobado' ? 'Cambio aprobado.' : 'Cambio rechazado.');
    rechazo.value = null;
    await cargar();
  } catch (e) { toast.error(Object.values(e.errores ?? {})[0]?.[0] ?? e.message); } finally { trabajando.value = false; }
};
</script>

<template>
  <section v-if="cambios.length" class="card min-w-0 p-4" aria-labelledby="t-cambios" data-testid="cambios-expediente">
    <h2 id="t-cambios" class="text-sm font-bold text-ink">Cambios de expediente por revisar ({{ cambios.length }})</h2>
    <ul class="mt-2 divide-y divide-line/50">
      <li v-for="c in cambios" :key="c.id" class="min-w-0 space-y-2 py-3 text-sm">
        <div class="flex min-w-0 items-center gap-2">
          <div class="min-w-0 flex-1">
            <p class="truncate font-bold text-ink">{{ c.usuario?.nombre }} · {{ c.etiqueta }}</p>
            <p v-if="c.tipo === 'documento'" class="truncate text-xs text-ink-muted" :title="c.propuesto.nombre">{{ c.propuesto.nombre }}</p>
            <ul v-else class="text-xs text-ink-muted"><li v-for="(v, k) in c.propuesto" :key="k" class="break-words">{{ CAMPOS[k] ?? k }}: <s>{{ c.vigente?.[k] }}</s> → <strong class="text-ink">{{ v }}</strong></li></ul>
          </div>
          <button v-if="c.enlace" type="button" class="flex size-11 shrink-0 items-center justify-center rounded-full text-ink-muted" aria-label="Descargar el archivo propuesto" @click="abrirEnlaceExterno(c.enlace)"><Download class="size-5" aria-hidden="true" /></button>
        </div>
        <div class="flex gap-2">
          <button type="button" class="btn-primary min-h-11 flex-1 text-sm" :disabled="trabajando" @click="resolver(c, 'aprobado')">Aprobar</button>
          <button type="button" class="btn-ghost min-h-11 flex-1 text-sm text-danger dark:text-rose-300" :disabled="trabajando" @click="rechazo = c">Rechazar</button>
        </div>
      </li>
    </ul>
    <ConfirmModal :model-value="!!rechazo" titulo="Rechazar cambio" mensaje="El organizador recibirá el motivo y conservará la información anterior." confirmar="Rechazar" tono="danger" pedir-motivo motivo-requerido :motivo-minimo="10" :cargando="trabajando" @update:model-value="(v) => { if (!v) rechazo = null; }" @confirm="(m) => resolver(rechazo, 'rechazado', m)" />
  </section>
</template>
