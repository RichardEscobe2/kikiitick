<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { ChevronDown, Eye, FileImage, FileText, Pencil, RefreshCw, ShieldCheck } from 'lucide-vue-next';
import ModalBase from '../ui/ModalBase.vue';
import ControlSegmentado from '../ui/ControlSegmentado.vue';
import FormField from '../ui/FormField.vue';
import CodigoSeguridad from './CodigoSeguridad.vue';
import { useApi } from '../../composables/useApi';
import { useNativo } from '../../composables/useNativo';
import { ACCEPT_DOCUMENTO, validarArchivo } from '../../utils/documentos';

/**
 * Expediente vigente del organizador en dos secciones: documentos por categoría (con historial) y ficha fiscal de solo
 * lectura. Editar o reemplazar abre una hoja o modal con el código de seguridad; los cambios quedan «En revisión».
 */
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

// ───────── Documentos: una categoría por tipo; lo demás es historial ─────────
const CATEGORIAS = [
  ['constancia_fiscal', 'Constancia de situación fiscal'], ['identificacion_oficial', 'Identificación oficial'], ['acta_constitutiva', 'Acta constitutiva'],
  ['contrato', 'Contrato firmado'], ['comprobante_pago', 'Comprobante de pago'], ['firma_digital', 'Firma digital'],
];
const NOMBRES = Object.fromEntries(CATEGORIAS);
const ESTADO_DOCUMENTO = { verificado: ['Verificado', 'badge-ok'], rechazado: ['Devuelto', 'badge-danger'], pendiente: ['Sin verificar', 'badge-warn'] };
const categorias = computed(() => {
  const docs = e.value?.documentos ?? [];
  const tipos = [...CATEGORIAS.map(([t]) => t), ...docs.map((d) => d.tipo).filter((t) => !NOMBRES[t])];

  return [...new Set(tipos)].map((tipo) => {
    // Vigente: el del expediente actual; si no está ahí, el de la solicitud más reciente.
    const versiones = docs.filter((d) => d.tipo === tipo).sort((a, b) => (b.solicitud_id === e.value.solicitud_id) - (a.solicitud_id === e.value.solicitud_id) || b.solicitud_id - a.solicitud_id || b.id - a.id);

    return versiones.length ? { tipo, nombre: NOMBRES[tipo] ?? versiones[0].etiqueta, vigente: versiones[0], anteriores: versiones.slice(1) } : null;
  }).filter(Boolean);
});
const historial = computed(() => categorias.value.flatMap((c) => c.anteriores.map((d) => ({ ...d, categoria: c.nombre }))));
const historialAbierto = ref(false);
const esImagen = (d) => /\.(png|jpe?g|webp)$/i.test(d.nombre ?? '');
const estadoDe = (d) => (pendientes.value.has(d.tipo) && d.reemplazable ? ['En revisión', 'badge-warn'] : ESTADO_DOCUMENTO[d.estatus] ?? ESTADO_DOCUMENTO.pendiente);
// Un documento con un cambio pendiente se muestra «En revisión»: no se cuenta como verificado.
const verificados = computed(() => categorias.value.filter((c) => estadoDe(c.vigente)[0] === 'Verificado').length);
const enRevision = computed(() => pendientes.value.size > 0);
// Un cambio sin tipo de documento es de datos fiscales.
const cambiosDe = (fiscales) => (e.value?.cambios ?? []).filter((c) => !c.documento_tipo === fiscales).slice(0, 4);

// ───────── Secciones y ficha fiscal ─────────
const seccion = ref('documentos');
const SECCIONES = [{ valor: 'documentos', etiqueta: 'Documentos' }, { valor: 'fiscales', etiqueta: 'Datos fiscales' }];
const ANCHOS = ['razon_social', 'domicilio_fiscal', 'representante_legal', 'correo_facturacion'];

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
  const motivo = a ? validarArchivo(a) : '';
  error.value = motivo || '';
  archivo.value = motivo ? null : a;
};
const cerrar = () => { reemplazo.value = null; editando.value = false; error.value = ''; };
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
  <div class="min-w-0 space-y-4" data-testid="expediente">
    <p v-if="cargando" class="text-sm text-ink-muted" role="status">Cargando tu expediente…</p>
    <p v-else-if="!e && !error" class="text-sm text-ink-muted">Todavía no hay un expediente aprobado en tu cuenta.</p>
    <p v-if="aviso" role="status" class="rounded-xl bg-brand-soft p-3 text-sm font-semibold text-brand-text">{{ aviso }}</p>
    <p v-if="error && !reemplazo && !editando" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>

    <template v-if="e">
      <div class="flex min-w-0 items-center gap-3 rounded-2xl border border-line/70 bg-surface-low p-3.5" data-testid="estado-expediente">
        <span class="flex size-11 shrink-0 items-center justify-center rounded-xl" :class="enRevision ? 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'" aria-hidden="true"><ShieldCheck class="size-6" /></span>
        <div class="min-w-0 flex-1">
          <p class="text-sm font-extrabold text-ink">{{ enRevision ? 'Expediente en revisión' : 'Expediente aprobado' }}</p>
          <p class="tabular text-xs text-ink-muted">{{ verificados }} {{ verificados === 1 ? 'documento verificado' : 'documentos verificados' }}</p>
          <p class="tabular truncate text-xs text-ink-muted">RFC <span class="font-bold text-ink">{{ e.fiscales.rfc }}</span></p>
        </div>
      </div>

      <ControlSegmentado v-model="seccion" rol="tablist" etiqueta="Secciones del expediente" :opciones="SECCIONES" />

      <div v-if="seccion === 'documentos'" id="panel-documentos" role="tabpanel" aria-labelledby="tab-documentos" class="aparece space-y-3">
        <p v-if="!categorias.length" class="text-sm text-ink-muted">Todavía no hay documentos en tu expediente.</p>
        <ul class="space-y-2.5">
          <li v-for="c in categorias" :key="c.tipo" data-testid="documento-vigente" :data-tipo="c.tipo" class="flex min-w-0 items-start gap-3 rounded-2xl border border-line/70 bg-surface p-3">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-brand-text" aria-hidden="true"><component :is="esImagen(c.vigente) ? FileImage : FileText" class="size-5" /></span>
            <div class="min-w-0 flex-1">
              <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                <h3 class="text-sm font-bold leading-snug text-ink">{{ c.nombre }}</h3>
                <span :class="estadoDe(c.vigente)[1]" data-testid="estado-documento">{{ estadoDe(c.vigente)[0] }}</span>
              </div>
              <p class="text-xs text-ink-muted">{{ esImagen(c.vigente) ? 'Imagen' : 'PDF' }} · Vigente</p>
              <p class="truncate text-[11px] text-ink-muted/80" :title="c.vigente.nombre">{{ c.vigente.nombre }}</p>
              <div class="mt-2 flex flex-wrap gap-2">
                <button type="button" data-testid="ver-documento" class="btn-ghost min-h-11 px-3 text-xs" :aria-label="`Ver o descargar ${c.nombre}`" @click="abrir(c.vigente)"><Eye class="size-4" aria-hidden="true" /> Ver</button>
                <button v-if="c.vigente.reemplazable && !pendientes.has(c.tipo)" type="button" data-testid="actualizar-documento" class="btn-soft min-h-11 px-3 text-xs" :aria-label="`Actualizar ${c.nombre}`" @click="empezar(c.vigente)"><RefreshCw class="size-4" aria-hidden="true" /> Actualizar</button>
              </div>
            </div>
          </li>
        </ul>

        <div v-if="historial.length" class="rounded-2xl border border-line/70">
          <button type="button" data-testid="ver-historial" class="flex min-h-12 w-full cursor-pointer items-center justify-between gap-2 px-3 text-left text-sm font-bold text-ink" :aria-expanded="historialAbierto" aria-controls="historial-documentos" @click="historialAbierto = !historialAbierto">
            Historial de versiones anteriores ({{ historial.length }})
            <ChevronDown class="size-4 shrink-0 transition-transform" :class="historialAbierto ? 'rotate-180' : ''" aria-hidden="true" />
          </button>
          <div v-if="historialAbierto" id="historial-documentos" class="aparece border-t border-line/50 px-3">
            <p class="pt-2 text-[11px] text-ink-muted">Documentos de solicitudes anteriores, incluidos sus contratos y comprobantes.</p>
            <ul class="divide-y divide-line/50">
              <li v-for="d in historial" :key="d.id" data-testid="documento-anterior" class="flex min-w-0 items-center gap-2 py-2">
                <div class="min-w-0 flex-1">
                  <p class="truncate text-xs font-bold text-ink">{{ d.categoria }} · Solicitud #{{ d.solicitud_id }}</p>
                  <p class="truncate text-[11px] text-ink-muted" :title="d.nombre">{{ d.nombre }}</p>
                </div>
                <button type="button" class="flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-ink-muted" :aria-label="`Ver ${d.categoria} de la solicitud ${d.solicitud_id}`" @click="abrir(d)"><Eye class="size-5" aria-hidden="true" /></button>
              </li>
            </ul>
          </div>
        </div>
      </div>

      <div v-else id="panel-fiscales" role="tabpanel" aria-labelledby="tab-fiscales" class="aparece space-y-3">
        <div class="rounded-2xl border border-line/70 bg-surface p-4" data-testid="ficha-fiscal">
          <div class="mb-3 flex items-center justify-between gap-2">
            <h3 class="text-sm font-extrabold text-ink">Ficha fiscal</h3>
            <span v-if="pendientes.has('fiscales')" class="badge-warn">En revisión</span>
          </div>
          <dl class="grid grid-cols-2 gap-x-4 gap-y-3">
            <div v-for="[campo, etiqueta] in CAMPOS" :key="campo" class="min-w-0" :class="ANCHOS.includes(campo) ? 'col-span-2' : ''" :data-campo="campo">
              <dt class="text-[11px] font-medium text-ink-muted">{{ etiqueta }}</dt>
              <dd class="tabular break-words text-sm font-bold text-ink">{{ e.fiscales[campo] || '—' }}</dd>
            </div>
          </dl>
        </div>
        <p v-if="pendientes.has('fiscales')" role="status" class="text-xs text-ink-muted">Hay un cambio de datos fiscales en revisión. Podrás editar de nuevo cuando un administrador lo resuelva.</p>
        <button v-else type="button" data-testid="editar-expediente" class="btn-primary min-h-12 w-full text-sm escritorio:w-auto escritorio:px-6" @click="empezarFiscales"><Pencil class="size-4" aria-hidden="true" /> Editar datos fiscales</button>
      </div>

      <div v-if="cambiosDe(seccion === 'fiscales').length" data-testid="cambios-recientes">
        <h3 class="mb-1 text-xs font-bold uppercase tracking-wide text-ink-muted">Solicitudes de cambio recientes</h3>
        <ul class="space-y-1 text-xs">
          <li v-for="c in cambiosDe(seccion === 'fiscales')" :key="c.id" class="flex min-w-0 items-center justify-between gap-2"><span class="min-w-0 break-words text-ink-muted">{{ c.etiqueta }}<template v-if="c.motivo_rechazo"> · {{ c.motivo_rechazo }}</template></span><span :class="ETIQUETA[c.estatus]?.[1]" class="shrink-0">{{ ETIQUETA[c.estatus]?.[0] }}</span></li>
        </ul>
      </div>
    </template>

    <ModalBase :model-value="!!reemplazo" :titulo="`Actualizar ${NOMBRES[reemplazo?.tipo] ?? 'documento'}`" tamano="sm" :cerrar-al-click-fuera="false" @update:model-value="(v) => { if (!v) cerrar(); }">
      <form v-if="reemplazo" id="form-documento" class="space-y-4" @submit.prevent="enviarDocumento">
        <p class="text-sm text-ink-muted">El documento actual sigue vigente hasta que un administrador apruebe el nuevo.</p>
        <input type="file" :accept="ACCEPT_DOCUMENTO" class="field" aria-label="Archivo nuevo (PDF, JPG o PNG)" @change="elegir" />
        <CodigoSeguridad v-if="otp" v-model="codigo" proposito="expediente" />
        <p v-if="error" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>
      </form>
      <template #footer>
        <button type="submit" form="form-documento" class="btn-primary min-h-12 w-full text-sm" :disabled="trabajando || !archivo">Guardar y enviar a revisión</button>
      </template>
    </ModalBase>

    <ModalBase :model-value="editando" titulo="Editar datos fiscales" tamano="md" :cerrar-al-click-fuera="false" @update:model-value="(v) => { if (!v) cerrar(); }">
      <form v-if="editando" id="form-fiscales-expediente" class="space-y-3" @submit.prevent="enviarFiscales">
        <div class="grid gap-3 sm:grid-cols-2">
          <FormField v-for="[campo, etiqueta] in CAMPOS" :key="campo" v-slot="{ id }" :label="etiqueta" :class="ANCHOS.includes(campo) ? 'sm:col-span-2' : ''"><input :id="id" v-model="f[campo]" :name="campo" class="field" :type="campo === 'correo_facturacion' ? 'email' : 'text'" :inputmode="campo === 'codigo_postal_fiscal' ? 'numeric' : undefined" maxlength="255" /></FormField>
        </div>
        <CodigoSeguridad v-if="otp" v-model="codigo" proposito="expediente" />
        <p v-if="error" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>
      </form>
      <template #footer>
        <button type="submit" form="form-fiscales-expediente" class="btn-primary min-h-12 w-full text-sm" :disabled="trabajando">Guardar y enviar a revisión</button>
      </template>
    </ModalBase>
  </div>
</template>
