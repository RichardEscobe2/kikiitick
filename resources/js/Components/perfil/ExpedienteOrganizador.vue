<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { ArrowLeft, Download, Eye, FileText, Pencil, RefreshCw } from 'lucide-vue-next';
import FormField from '../ui/FormField.vue';
import CodigoSeguridad from './CodigoSeguridad.vue';
import AccionesFormulario from './AccionesFormulario.vue';
import { useApi } from '../../composables/useApi';
import { useNativo } from '../../composables/useNativo';
import { ACCEPT_DOCUMENTO, validarArchivo } from '../../utils/documentos';

/** Expediente vigente del organizador: ver y descargar documentos; los cambios quedan «En revisión». */
const emit = defineEmits(['cambio']);
const api = useApi();
const { abrirEnlaceExterno } = useNativo();
const e = ref(null);
const cargando = ref(true);
const otp = ref(false);
const codigo = ref('');
const error = ref('');
const aviso = ref('');
const trabajando = ref(false);
const reemplazo = ref(null); // documento
const archivo = ref(null);
const editando = ref(false);
const f = reactive({});
const CAMPOS = [['razon_social', 'Razón social'], ['rfc', 'RFC'], ['regimen_fiscal', 'Régimen fiscal'], ['domicilio_fiscal', 'Domicilio fiscal'], ['codigo_postal_fiscal', 'Código postal'], ['representante_legal', 'Representante legal'], ['correo_facturacion', 'Correo de facturación']];
const pendientes = computed(() => new Set((e.value?.cambios ?? []).filter((c) => c.estatus === 'en_revision').map((c) => c.documento_tipo ?? 'fiscales')));
const ETIQUETA = { en_revision: ['En revisión', 'badge-warn'], aprobado: ['Aprobado', 'badge-ok'], rechazado: ['No aprobado', 'badge-danger'] };

const cargar = async () => {
  try {
    e.value = (await api.get('/api/perfil/expediente', { silencioso: true }))?.data ?? null;
    emit('cambio', e.value);
    if (e.value) otp.value = Boolean((await api.get('/api/perfil/seguridad', { silencioso: true }))?.otp_exigido);
  } catch (x) { error.value = x.message; } finally { cargando.value = false; }
};
onMounted(cargar);

// La descarga usa un enlace firmado de 10 minutos.
const abrir = async (d) => {
  error.value = '';
  try { abrirEnlaceExterno((await api.get(`/api/solicitudes-organizador/${d.solicitud_id}/documentos/${d.id}/enlace`, { silencioso: true })).url); } catch (x) { error.value = x.message; }
};
const empezar = (doc) => { reemplazo.value = doc; archivo.value = null; codigo.value = ''; error.value = ''; };
const empezarFiscales = () => { Object.assign(f, e.value.fiscales); editando.value = true; codigo.value = ''; error.value = ''; };
const elegir = (ev) => {
  const a = ev.target.files?.[0] ?? null;
  const motivo = a ? validarArchivo(a, { maxMb: 5 }) : '';
  error.value = motivo || '';
  archivo.value = motivo ? null : a;
};
const volver = () => { reemplazo.value = null; editando.value = false; error.value = ''; };
const enviar = async (fn) => {
  trabajando.value = true;
  error.value = '';
  try {
    aviso.value = (await fn()).message;
    reemplazo.value = null;
    editando.value = false;
    await cargar();
  } catch (x) { error.value = Object.values(x.errores ?? {})[0]?.[0] ?? x.message; } finally { trabajando.value = false; }
};
const enviarDocumento = () => enviar(() => {
  const d = new FormData();
  d.append('tipo', reemplazo.value.tipo);
  d.append('archivo', archivo.value);
  if (codigo.value) d.append('codigo', codigo.value);

  return api.post('/api/perfil/expediente/documento', d, { silencioso: true });
});
const enviarFiscales = () => enviar(() => api.post('/api/perfil/expediente/fiscales', { ...f, codigo: codigo.value || null }, { silencioso: true }));
</script>

<template>
  <div class="min-w-0" data-testid="expediente">
    <p v-if="cargando" class="text-sm text-ink-muted" role="status">Cargando tu expediente…</p>
    <p v-else-if="!e && !error" class="text-sm text-ink-muted">Todavía no hay un expediente aprobado en tu cuenta.</p>
    <p v-if="aviso" role="status" class="mb-2 text-sm font-semibold text-cta dark:text-emerald-300">{{ aviso }}</p>
    <p v-if="error && !reemplazo && !editando" role="alert" class="mb-2 text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>

    <template v-if="reemplazo || editando">
      <button type="button" data-testid="volver-expediente" class="-ml-2 mb-3 flex min-h-11 items-center gap-1.5 rounded-xl px-2 text-sm font-semibold text-brand-text" @click="volver"><ArrowLeft class="size-4" aria-hidden="true" /> Volver al expediente</button>

      <form v-if="reemplazo" class="space-y-4" @submit.prevent="enviarDocumento">
        <h3 class="font-bold text-ink">Reemplazar {{ reemplazo.etiqueta }}</h3>
        <p class="text-sm text-ink-muted">El documento actual sigue vigente hasta que un administrador apruebe el nuevo.</p>
        <input type="file" :accept="ACCEPT_DOCUMENTO" class="field" aria-label="Archivo nuevo (PDF, JPG o PNG)" @change="elegir" />
        <CodigoSeguridad v-if="otp" v-model="codigo" proposito="expediente" />
        <p v-if="error" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>
        <AccionesFormulario><button type="submit" class="btn-primary min-h-12 w-full text-sm escritorio:w-auto escritorio:px-6" :disabled="trabajando || !archivo">Enviar a revisión</button></AccionesFormulario>
      </form>

      <form v-else class="space-y-3" @submit.prevent="enviarFiscales">
        <h3 class="font-bold text-ink">Datos fiscales del expediente</h3>
        <div class="grid gap-3 lg:grid-cols-2">
          <FormField v-for="[campo, etiqueta] in CAMPOS" :key="campo" v-slot="{ id }" :label="etiqueta"><input :id="id" v-model="f[campo]" class="field" :type="campo === 'correo_facturacion' ? 'email' : 'text'" :inputmode="campo === 'codigo_postal_fiscal' ? 'numeric' : undefined" maxlength="255" /></FormField>
        </div>
        <CodigoSeguridad v-if="otp" v-model="codigo" proposito="expediente" />
        <p v-if="error" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>
        <AccionesFormulario><button type="submit" class="btn-primary min-h-12 w-full text-sm escritorio:w-auto escritorio:px-6" :disabled="trabajando">Enviar a revisión</button></AccionesFormulario>
      </form>
    </template>

    <template v-else-if="e">
    <ul class="divide-y divide-line/50">
      <li v-for="d in e.documentos" :key="d.id" data-testid="documento-vigente" class="flex min-w-0 items-center gap-2 py-3">
        <FileText class="size-5 shrink-0 text-brand-text" aria-hidden="true" />
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-bold text-ink">{{ d.etiqueta }}</p>
          <p class="truncate text-xs text-ink-muted" :title="d.nombre">{{ d.nombre }}</p>
          <span v-if="pendientes.has(d.tipo) && d.reemplazable" class="badge-warn mt-1">En revisión</span>
        </div>
        <button type="button" class="flex size-11 shrink-0 items-center justify-center rounded-full text-ink-muted" :aria-label="`Ver o descargar ${d.etiqueta}`" @click="abrir(d)"><Eye v-if="d.nombre?.match(/\.(png|jpe?g)$/i)" class="size-5" aria-hidden="true" /><Download v-else class="size-5" aria-hidden="true" /></button>
        <button v-if="d.reemplazable && !pendientes.has(d.tipo)" type="button" class="flex size-11 shrink-0 items-center justify-center rounded-full text-ink-muted" :aria-label="`Reemplazar ${d.etiqueta}`" @click="empezar(d)"><RefreshCw class="size-5" aria-hidden="true" /></button>
      </li>
    </ul>

    <div class="mt-3 flex min-w-0 items-center gap-2 rounded-2xl bg-surface-low p-3">
      <div class="min-w-0 flex-1 text-sm">
        <p class="truncate font-bold text-ink">{{ e.fiscales.razon_social }}</p>
        <p class="truncate font-mono text-xs text-ink-muted">{{ e.fiscales.rfc }}</p>
        <span v-if="pendientes.has('fiscales')" class="badge-warn mt-1">En revisión</span>
      </div>
      <button v-if="!pendientes.has('fiscales')" type="button" data-testid="editar-expediente" class="flex size-11 shrink-0 items-center justify-center rounded-full text-brand-text" aria-label="Editar datos fiscales del expediente" @click="empezarFiscales"><Pencil class="size-4" aria-hidden="true" /></button>
    </div>

    <ul v-if="e.cambios.length" class="mt-3 space-y-1 text-xs">
      <li v-for="c in e.cambios.slice(0, 4)" :key="c.id" class="flex min-w-0 items-center justify-between gap-2"><span class="min-w-0 break-words text-ink-muted">{{ c.etiqueta }}<template v-if="c.motivo_rechazo"> · {{ c.motivo_rechazo }}</template></span><span :class="ETIQUETA[c.estatus]?.[1]" class="shrink-0">{{ ETIQUETA[c.estatus]?.[0] }}</span></li>
    </ul>

    </template>
  </div>
</template>
