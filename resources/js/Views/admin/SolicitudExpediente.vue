<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { Download, ShieldCheck, TriangleAlert } from 'lucide-vue-next';
import AprobarRecintos from '../../Components/admin/AprobarRecintos.vue';
import CotizadorModal from '../../Components/admin/CotizadorModal.vue';
import PlanoCanvas from '../../Components/PlanoCanvas.vue';
import ConfirmModal from '../../Components/ui/ConfirmModal.vue';
import DocumentoUploader from '../../Components/ui/DocumentoUploader.vue';
import MoneyText from '../../Components/ui/MoneyText.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import { useApi } from '../../composables/useApi';
import { contarCeldas } from '../../utils/plano';

const route = useRoute();
const api = useApi();
const base = `/api/admin/solicitudes-organizador/${route.params.id}`;

const TIPOS_DOC = { constancia_fiscal: 'Constancia fiscal', identificacion_oficial: 'Identificación oficial', acta_constitutiva: 'Acta constitutiva', contrato: 'Contrato', comprobante_pago: 'Comprobante de pago' };

const cargando = ref(true);
const error = ref('');
const s = ref(null);
const aviso = ref('');
const errorAccion = ref('');
const trabajando = ref(false);
const cotizando = ref(false);
const rechazando = ref(false);
const contrato = ref(null);
const bancarios = ref('');

const fecha = (f) => (f ? new Date(f).toLocaleString('es-MX', { dateStyle: 'long', timeStyle: 'short' }) : '');
const puedeCotizar = computed(() => ['pendiente_cotizacion', 'cotizada'].includes(s.value?.estatus));
const enEspera = computed(() => s.value?.estatus === 'en_espera_pago');
const abierta = computed(() => ['pendiente_cotizacion', 'cotizada', 'en_espera_pago'].includes(s.value?.estatus));
const asientos = (r) => (r.layout_json ? contarCeldas(r.layout_json).asiento : null);

const cargar = async () => {
  try {
    s.value = await api.get(base, { params: { plano: 1 }, silencioso: true });
    bancarios.value ||= s.value.datos_bancarios_pago ?? '';
  } catch (e) {
    error.value = e.message;
  } finally {
    cargando.value = false;
  }
};

const accion = async (fn, ok) => {
  errorAccion.value = '';
  aviso.value = '';
  trabajando.value = true;
  try {
    const r = await fn();
    aviso.value = r?.message ?? ok ?? '';
    await cargar();
  } catch (e) {
    errorAccion.value = e.message;
  } finally {
    trabajando.value = false;
  }
};

const descargar = async (doc) => {
  errorAccion.value = '';
  try {
    // Enlace firmado de 10 min: se pide al descargar y nunca se guarda.
    const { url } = await api.get(`/api/solicitudes-organizador/${s.value.id}/documentos/${doc.id}/enlace`, { silencioso: true });
    window.open(url, '_blank', 'noopener');
  } catch (e) {
    errorAccion.value = e.message;
  }
};
const verificar = (doc) => accion(() => api.put(`/api/admin/solicitud-documentos/${doc.id}/verificar`, {}, { silencioso: true }));
const confirmarPago = () => accion(() => api.put(`${base}/confirmar-pago`, {}, { silencioso: true }));
const rechazar = (motivo) => {
  rechazando.value = false;
  return accion(() => api.put(`${base}/rechazar`, { motivo: motivo || undefined }, { silencioso: true }));
};
const guardarContrato = () => accion(async () => {
  if (contrato.value) {
    const fd = new FormData();
    fd.append('tipo', 'contrato');
    fd.append('archivo', contrato.value);
    await api.post(`${base}/documentos`, fd, { silencioso: true });
    contrato.value = null;
  }

  return api.put(`${base}/contrato`, { datos_bancarios_pago: bancarios.value.trim() || undefined }, { silencioso: true });
}, 'Contrato y datos de pago registrados.');

onMounted(cargar);
</script>

<template>
  <div class="space-y-6">
    <p v-if="cargando" role="status" class="py-16 text-center text-sm text-ink-muted">Cargando expediente…</p>
    <div v-else-if="error" class="card p-8 text-center">
      <TriangleAlert class="mx-auto mb-3 size-9 text-amber-600" aria-hidden="true" />
      <p role="alert" class="text-sm text-ink-muted">{{ error }}</p>
    </div>

    <template v-else>
      <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-2xl font-black text-ink">Expediente #{{ s.id }}</h1>
          <p class="text-sm text-ink-muted">{{ s.solicitante?.nombre }} · {{ s.solicitante?.correo }} · enviada el {{ fecha(s.created_at) }}</p>
        </div>
        <StatusBadge dominio="solicitud" :valor="s.estatus" />
      </header>

      <p v-if="aviso" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ aviso }}</p>
      <p v-if="errorAccion" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ errorAccion }}</p>

      <section class="card p-6" aria-labelledby="t-fiscal">
        <h2 id="t-fiscal" class="mb-3 text-sm font-bold text-ink">Datos fiscales</h2>
        <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2" data-testid="fiscales">
          <div><dt class="text-xs text-ink-muted">Razón social</dt><dd class="text-ink">{{ s.razon_social || '—' }}</dd></div>
          <div><dt class="text-xs text-ink-muted">RFC</dt><dd class="font-mono text-ink">{{ s.rfc || '—' }}</dd></div>
          <div><dt class="text-xs text-ink-muted">Régimen fiscal</dt><dd class="text-ink">{{ s.regimen_fiscal || '—' }}</dd></div>
          <div><dt class="text-xs text-ink-muted">Domicilio fiscal</dt><dd class="text-ink">{{ s.domicilio_fiscal || '—' }} {{ s.codigo_postal_fiscal }}</dd></div>
          <div><dt class="text-xs text-ink-muted">Representante legal</dt><dd class="text-ink">{{ s.representante_legal || '—' }}</dd></div>
          <div><dt class="text-xs text-ink-muted">Teléfono</dt><dd class="text-ink">{{ s.telefono_contacto || '—' }}</dd></div>
          <div class="sm:col-span-2"><dt class="text-xs text-ink-muted">Correo de facturación</dt><dd class="text-ink">{{ s.correo_facturacion || '—' }}</dd></div>
          <div v-if="s.descripcion" class="sm:col-span-2"><dt class="text-xs text-ink-muted">Sobre la empresa</dt><dd class="text-ink">{{ s.descripcion }}</dd></div>
        </dl>
      </section>

      <section class="card p-6" aria-labelledby="t-docs">
        <h2 id="t-docs" class="mb-3 text-sm font-bold text-ink">Documentos</h2>
        <p v-if="!s.documentos?.length" class="text-sm text-ink-muted">El solicitante no ha subido documentos.</p>
        <ul v-else class="divide-y divide-line/50">
          <li v-for="d in s.documentos" :key="d.id" data-testid="documento" class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
            <span><span class="font-semibold text-ink">{{ TIPOS_DOC[d.tipo] ?? d.tipo }}</span> <span class="text-ink-muted">· {{ d.nombre_original }}</span></span>
            <span class="inline-flex items-center gap-2">
              <span v-if="d.verificado_at" class="badge-ok"><ShieldCheck class="size-3.5" aria-hidden="true" /> Verificado</span>
              <button v-else type="button" class="btn-ghost px-3 py-1 text-xs" :disabled="trabajando" @click="verificar(d)">Marcar verificado</button>
              <button type="button" class="btn-ghost px-3 py-1 text-xs" :disabled="trabajando" :aria-label="`Descargar ${d.nombre_original}`" @click="descargar(d)"><Download class="size-3.5" aria-hidden="true" /> Descargar</button>
            </span>
          </li>
        </ul>
      </section>

      <section class="space-y-4" aria-labelledby="t-recintos">
        <h2 id="t-recintos" class="text-sm font-bold text-ink">Recintos solicitados</h2>
        <article v-for="r in s.recintos" :key="r.id" data-testid="recinto" class="card space-y-3 p-6">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h3 class="font-bold text-ink">{{ r.nombre }}</h3>
              <p class="text-xs text-ink-muted">{{ r.ubicacion }} · {{ r.tipo_escenario === 'centro' ? 'Arena 360°' : 'Frontal 2D' }} · aforo declarado {{ r.capacidad_declarada }}<template v-if="asientos(r) !== null"> · {{ asientos(r) }} asientos en el plano</template></p>
            </div>
            <span class="inline-flex items-center gap-2"><MoneyText v-if="r.renta_anual_cotizada" :valor="r.renta_anual_cotizada" class="text-sm font-semibold text-ink" /><StatusBadge dominio="revision" :valor="r.estatus_revision" /></span>
          </div>
          <PlanoCanvas v-if="r.layout_json" :celdas="r.layout_json" :columnas="r.columnas" solo-lectura :etiqueta="`Plano de ${r.nombre}`" />
        </article>
      </section>

      <section v-if="s.monto_anual_cotizado !== null" class="card p-6" aria-labelledby="t-cot">
        <h2 id="t-cot" class="mb-3 text-sm font-bold text-ink">Cotización vigente</h2>
        <dl class="space-y-1 text-sm">
          <div class="flex justify-between text-ink-muted"><dt>Renta anual</dt><dd><MoneyText :valor="s.monto_anual_cotizado" /></dd></div>
          <div class="flex justify-between text-ink-muted"><dt>IVA</dt><dd><MoneyText :valor="s.iva" /></dd></div>
          <div class="flex justify-between font-black text-ink"><dt>Total con IVA</dt><dd><MoneyText :valor="s.total_con_iva" /></dd></div>
          <div class="flex justify-between text-ink-muted"><dt>Comisión por boleto</dt><dd><MoneyText :valor="s.comision_por_boleto_cotizada" /></dd></div>
        </dl>
        <p v-if="s.cotizacion_vencida" class="mt-2 text-sm font-semibold text-amber-700 dark:text-amber-300">Venció el {{ fecha(s.cotizacion_vigente_hasta) }}.</p>
      </section>

      <section v-if="enEspera" class="card space-y-4 p-6" aria-labelledby="t-pago">
        <h2 id="t-pago" class="text-sm font-bold text-ink">Contrato y pago</h2>
        <label class="block text-sm font-semibold text-ink" for="bancarios">Datos bancarios</label>
        <textarea id="bancarios" v-model="bancarios" class="field min-h-20" maxlength="2000" />
        <DocumentoUploader v-model="contrato" etiqueta="Contrato firmable (PDF)" descripcion="Opcional. El solicitante lo descarga desde su solicitud." />
        <div class="flex flex-wrap items-center justify-between gap-3">
          <p v-if="s.pago_confirmado_at" data-testid="pago-confirmado" class="badge-ok">Pago confirmado el {{ fecha(s.pago_confirmado_at) }}</p>
          <p v-else-if="s.pago_reportado_at" class="text-sm text-ink-muted">El solicitante reportó su transferencia el {{ fecha(s.pago_reportado_at) }}.</p>
          <p v-else class="text-sm text-ink-muted">El solicitante aún no reporta su transferencia.</p>
          <span class="inline-flex gap-2">
            <button type="button" class="btn-ghost px-4 py-2 text-sm" :disabled="trabajando" @click="guardarContrato">Guardar contrato y datos</button>
            <button v-if="!s.pago_confirmado_at" type="button" data-testid="confirmar-pago" class="btn-primary px-4 py-2 text-sm" :disabled="trabajando" @click="confirmarPago">Confirmar pago recibido</button>
          </span>
        </div>
      </section>

      <AprobarRecintos v-if="enEspera" :solicitud="s" @aprobada="() => { aviso = 'Solicitud aprobada.'; cargar(); }" />

      <section v-if="s.estatus === 'rechazada'" class="card p-6" data-testid="rechazo">
        <h2 class="mb-1 text-sm font-bold text-ink">Solicitud cerrada</h2>
        <p class="text-sm text-ink-muted">{{ s.motivo_rechazo || 'Sin motivo registrado.' }} <span v-if="s.cerrada_por">(cerrada por {{ s.cerrada_por === 'solicitante' ? 'el solicitante' : 'un administrador' }})</span></p>
      </section>

      <div v-if="abierta" class="flex flex-wrap justify-end gap-3">
        <button type="button" class="btn-danger px-4 py-2 text-sm" :disabled="trabajando" @click="rechazando = true">Rechazar solicitud</button>
        <button v-if="puedeCotizar" type="button" data-testid="cotizar" class="btn-primary px-5 py-2 text-sm" :disabled="trabajando" @click="cotizando = true">{{ s.estatus === 'cotizada' ? 'Volver a cotizar' : 'Cotizar' }}</button>
      </div>

      <CotizadorModal v-model="cotizando" :solicitud="s" @cotizada="(r) => { aviso = r.message; cargar(); }" />
      <ConfirmModal v-model="rechazando" titulo="¿Rechazar la solicitud?" mensaje="Los recintos pendientes se rechazarán y se notificará al solicitante." confirmar="Rechazar" tono="danger" pedir-motivo motivo-requerido motivo-etiqueta="Motivo del rechazo" @confirm="rechazar" />
    </template>
  </div>
</template>
