<script setup>
import { ZONA } from '../../utils/zona';
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { Check, Circle, FileSignature, Info, TriangleAlert } from 'lucide-vue-next';
import AprobarRecintos from '../../Components/admin/AprobarRecintos.vue';
import CotizadorModal from '../../Components/admin/CotizadorModal.vue';
import DocumentoExpedienteFila from '../../Components/admin/DocumentoExpedienteFila.vue';
import PlanoCanvas from '../../Components/PlanoCanvas.vue';
import AclaracionesPanel from '../../Components/solicitud/AclaracionesPanel.vue';
import CuentaPagoCard from '../../Components/solicitud/CuentaPagoCard.vue';
import ConfirmModal from '../../Components/ui/ConfirmModal.vue';
import DocumentoUploader from '../../Components/ui/DocumentoUploader.vue';
import MoneyText from '../../Components/ui/MoneyText.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import { useApi } from '../../composables/useApi';
import { contarCeldas } from '../../utils/plano';

const route = useRoute();
const api = useApi();
const base = `/api/admin/solicitudes-organizador/${route.params.id}`;

const TIPOS_DOC = { constancia_fiscal: 'Constancia fiscal', identificacion_oficial: 'Identificación oficial', acta_constitutiva: 'Acta constitutiva' };

const cargando = ref(true);
const error = ref('');
const s = ref(null);
const aviso = ref('');
const errorAccion = ref('');
const trabajando = ref(false);
const cotizando = ref(false);
const rechazando = ref(false);
const rechazandoDoc = ref(null);
const rechazandoRecinto = ref(null);
const contrato = ref(null);
const firmaUrl = ref('');

const fecha = (f) => (f ? new Date(f).toLocaleString('es-MX', { timeZone: ZONA, dateStyle: 'long', timeStyle: 'short' }) : '');
const puedeCotizar = computed(() => ['pendiente_cotizacion', 'cotizada'].includes(s.value?.estatus));
// RN-27: el servidor decide; aquí solo se muestra qué falta.
const requeridos = computed(() => s.value?.documentos_requeridos ?? []);
const verificados = computed(() => requeridos.value.filter((d) => d.estatus === 'verificado').length);
const listoParaCotizar = computed(() => s.value?.puede_cotizar === true);
// RN-26/RN-27: una ampliación hereda el expediente legal del alta aprobada.
const heredados = computed(() => s.value?.documentos_heredados === true);
// RN-30: primero se dictamina cada recinto; solo después se cotiza (y solo lo aprobado).
const dictaminable = computed(() => s.value?.estatus === 'pendiente_cotizacion');
const sinDictamen = computed(() => (s.value?.recintos ?? []).filter((r) => r.estatus_revision === 'pendiente').length);
const aprobadosN = computed(() => (s.value?.recintos ?? []).filter((r) => r.estatus_revision === 'aprobado').length);
const faltaParaCotizar = computed(() => {
  const falta = [];
  if (!heredados.value && verificados.value < requeridos.value.length) falta.push(`verifica los ${requeridos.value.length} documentos requeridos`);
  if (sinDictamen.value) falta.push(`aprueba o rechaza ${sinDictamen.value === 1 ? 'el recinto pendiente' : `los ${sinDictamen.value} recintos pendientes`}`);
  else if (!aprobadosN.value) falta.push('aprueba al menos un recinto');

  return falta;
});
const firmaDoc = computed(() => s.value?.documentos?.find((d) => d.tipo === 'firma_digital') ?? null);
const enEspera = computed(() => s.value?.estatus === 'en_espera_pago');
const abierta = computed(() => ['pendiente_cotizacion', 'cotizada', 'en_espera_pago'].includes(s.value?.estatus));
const asientos = (r) => (r.layout_json ? contarCeldas(r.layout_json).asiento : null);

const cargar = async () => {
  try {
    s.value = await api.get(base, { params: { plano: 1 }, silencioso: true });
    cargarFirma();
  } catch (e) {
    error.value = e.message;
  } finally {
    cargando.value = false;
  }
};

const cargarFirma = async () => {
  firmaUrl.value = '';
  if (!firmaDoc.value) return;
  try { firmaUrl.value = (await api.get(`/api/solicitudes-organizador/${s.value.id}/documentos/${firmaDoc.value.id}/enlace`, { silencioso: true })).url; } catch { /* la vista previa es opcional */ }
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
// El modal sigue abierto si el servidor rechaza el motivo (422): el error se muestra bajo el textarea.
const errorRechazoDoc = ref('');
const rechazarDocumento = async (motivo) => {
  const doc = rechazandoDoc.value;
  errorRechazoDoc.value = '';
  trabajando.value = true;
  try {
    const r = await api.put(`/api/admin/solicitud-documentos/${doc.id}/rechazar`, { motivo }, { silencioso: true });
    rechazandoDoc.value = null;
    aviso.value = r?.message ?? 'Documento devuelto al solicitante.';
    await cargar();   // la fila pasa de inmediato a «Devuelto / Rechazado» con su motivo
  } catch (e) {
    errorRechazoDoc.value = e.errores?.motivo?.[0] ?? e.message;
  } finally {
    trabajando.value = false;
  }
};
// RN-30: el dictamen se guarda al instante y la pantalla refleja el estado sin recargar (se conserva el plano ya cargado).
const dictaminar = async (recinto, decision, motivo) => {
  errorAccion.value = '';
  aviso.value = '';
  trabajando.value = true;
  try {
    const r = await api.put(`${base}/recintos/${recinto.id}/dictamen`, { decision, motivo: motivo || undefined }, { silencioso: true });
    for (const nuevo of r.solicitud.recintos) {
      const actual = s.value.recintos.find((x) => x.id === nuevo.id);
      if (actual) Object.assign(actual, { estatus_revision: nuevo.estatus_revision, motivo_rechazo: nuevo.motivo_rechazo, renta_anual_cotizada: nuevo.renta_anual_cotizada });
    }
    s.value.puede_cotizar = r.solicitud.puede_cotizar;
    s.value.recintos_sin_dictamen = r.solicitud.recintos_sin_dictamen;
  } catch (e) {
    errorAccion.value = e.message;
  } finally {
    trabajando.value = false;
  }
};
const rechazarRecinto = (motivo) => {
  const r = rechazandoRecinto.value;
  rechazandoRecinto.value = null;
  return dictaminar(r, 'rechazado', motivo);
};
const confirmarPago = () => accion(() => api.put(`${base}/confirmar-pago`, {}, { silencioso: true }));
const rechazar = (motivo) => {
  rechazando.value = false;
  return accion(() => api.put(`${base}/rechazar`, { motivo: motivo || undefined }, { silencioso: true }));
};
const subirContrato = () => accion(async () => {
  const fd = new FormData();
  fd.append('tipo', 'contrato');
  fd.append('archivo', contrato.value);
  const r = await api.post(`${base}/documentos`, fd, { silencioso: true });
  contrato.value = null;

  return { message: r?.message ?? 'Contrato guardado.' };
});

onMounted(cargar);
</script>

<template>
  <div class="space-y-6">
    <Esqueleto v-if="cargando" tipo="detalle" texto="Cargando expediente…" class="py-16 text-center text-sm text-ink-muted" />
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
        <dl class="grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2 [&>div]:min-w-0 [&_dd]:break-words" data-testid="fiscales">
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

      <section v-if="puedeCotizar && heredados" class="card flex items-start gap-3 p-6" data-testid="documentos-heredados">
        <Info class="mt-0.5 size-5 shrink-0 text-brand-text" aria-hidden="true" />
        <div>
          <h2 class="text-sm font-bold text-ink">Documentos legales cubiertos por alta de organizador aprobada</h2>
          <p class="mt-1 text-xs text-ink-muted">Esta es una ampliación: el solicitante ya fue dictaminado en su alta. Dictamina los recintos solicitados y cotiza.</p>
        </div>
      </section>

      <section v-else-if="puedeCotizar && requeridos.length" class="card p-6" aria-labelledby="t-req" data-testid="requisitos-cotizar">
        <h2 id="t-req" class="mb-1 flex items-center justify-between gap-2 text-sm font-bold text-ink">Requisitos para cotizar <span data-testid="contador-requisitos" class="badge-brand">{{ verificados }} de {{ requeridos.length }}</span></h2>
        <p class="mb-3 text-xs text-ink-muted">{{ s.rfc?.length === 12 ? 'Persona moral: constancia fiscal, identificación oficial y acta constitutiva.' : 'Persona física: constancia fiscal e identificación oficial.' }} Verifica cada documento para habilitar la cotización.</p>
        <ul class="space-y-1.5 text-sm">
          <li v-for="d in requeridos" :key="d.tipo" class="flex items-center gap-2" :class="d.estatus === 'verificado' ? 'font-semibold text-cta dark:text-emerald-300' : 'text-ink-muted'">
            <Check v-if="d.estatus === 'verificado'" class="size-4" aria-hidden="true" />
            <Circle v-else class="size-4" aria-hidden="true" />
            {{ TIPOS_DOC[d.tipo] }}
            <span class="text-xs font-normal">({{ d.estatus === 'faltante' ? 'no entregado' : d.estatus === 'verificado' ? 'verificado' : d.estatus === 'rechazado' ? 'rechazado, espera nueva versión' : 'pendiente de revisión' }})</span>
          </li>
        </ul>
      </section>

      <section v-if="!heredados || s.documentos?.length" class="card p-6" aria-labelledby="t-docs">
        <h2 id="t-docs" class="mb-3 text-sm font-bold text-ink">Documentos</h2>
        <p v-if="!s.documentos?.length" class="text-sm text-ink-muted">El solicitante no ha subido documentos.</p>
        <ul v-else class="divide-y divide-line/50">
          <DocumentoExpedienteFila v-for="d in s.documentos" :key="d.id" :documento="d" :trabajando="trabajando" :revisable="abierta" @verificar="verificar" @rechazar="(doc) => (rechazandoDoc = doc)" @descargar="descargar" />
        </ul>
      </section>

      <section class="space-y-4" aria-labelledby="t-recintos">
        <h2 id="t-recintos" class="flex flex-wrap items-center justify-between gap-2 text-sm font-bold text-ink">Recintos solicitados
          <span v-if="dictaminable" data-testid="contador-dictamen" class="badge-brand">{{ s.recintos.length - sinDictamen }} de {{ s.recintos.length }} dictaminados</span>
        </h2>
        <p v-if="dictaminable" class="text-xs text-ink-muted">Aprueba o rechaza cada recinto antes de cotizar: la cotización y el cobro se calculan solo sobre los aprobados.</p>
        <article v-for="r in s.recintos" :key="r.id" data-testid="recinto" class="card space-y-3 p-6">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h3 class="font-bold text-ink">{{ r.nombre }}</h3>
              <p class="text-xs text-ink-muted">{{ r.ubicacion }} · {{ r.tipo_escenario === 'centro' ? 'Arena 360°' : 'Frontal 2D' }} · aforo declarado {{ r.capacidad_declarada }}<template v-if="asientos(r) !== null"> · {{ asientos(r) }} asientos en el plano</template></p>
            </div>
            <span class="inline-flex flex-wrap items-center gap-2"><MoneyText v-if="r.renta_anual_cotizada" :valor="r.renta_anual_cotizada" class="text-sm font-semibold text-ink" /><StatusBadge dominio="revision" :valor="r.estatus_revision" /></span>
          </div>
          <div v-if="dictaminable" class="flex flex-wrap items-center gap-2" role="group" :aria-label="`Dictamen de ${r.nombre}`" data-testid="dictamen">
            <button type="button" data-testid="aprobar-recinto" :aria-pressed="r.estatus_revision === 'aprobado'" :disabled="trabajando" :class="['rounded-lg border-2 px-3 py-1.5 text-xs font-bold', r.estatus_revision === 'aprobado' ? 'border-cta bg-cta text-white' : 'border-line text-ink hover:border-cta']" @click="dictaminar(r, 'aprobado')">Aprobar recinto</button>
            <button type="button" data-testid="rechazar-recinto" :aria-pressed="r.estatus_revision === 'rechazado'" :disabled="trabajando" :class="['rounded-lg border-2 px-3 py-1.5 text-xs font-bold', r.estatus_revision === 'rechazado' ? 'border-danger bg-danger text-white' : 'border-line text-ink hover:border-danger']" @click="rechazandoRecinto = r">Rechazar recinto</button>
          </div>
          <p v-if="r.estatus_revision === 'rechazado' && r.motivo_rechazo" data-testid="motivo-recinto" class="rounded-lg bg-danger-soft px-3 py-2 text-xs text-danger dark:text-rose-200"><strong>Motivo:</strong> {{ r.motivo_rechazo }}</p>
          <PlanoCanvas v-if="r.layout_json" :celdas="r.layout_json" :columnas="r.columnas" solo-lectura :etiqueta="`Plano de ${r.nombre}`" />
        </article>
      </section>

      <section v-if="s.monto_anual_cotizado !== null" class="card p-6" aria-labelledby="t-cot">
        <h2 id="t-cot" class="mb-3 text-sm font-bold text-ink">Cotización vigente</h2>
        <dl class="space-y-1 text-sm">
          <div class="flex justify-between text-ink-muted"><dt>Renta anual</dt><dd><MoneyText :valor="s.monto_anual_cotizado" /></dd></div>
          <div class="flex justify-between text-ink-muted"><dt>IVA</dt><dd><MoneyText :valor="s.iva" /></dd></div>
          <div class="flex justify-between font-black text-ink"><dt>Total con IVA</dt><dd><MoneyText :valor="s.total_con_iva" /></dd></div>
          <div class="flex justify-between text-ink-muted"><dt>Comisión por boleto</dt><dd data-testid="comision-cotizada">{{ s.comision_porcentaje }} % del precio</dd></div>
          <div class="flex justify-between text-ink-muted"><dt>Duración del contrato</dt><dd data-testid="meses-cotizados">{{ s.meses_contrato }} {{ s.meses_contrato === 1 ? 'mes' : 'meses' }}</dd></div>
        </dl>
        <CuentaPagoCard v-if="s.datos_bancarios" class="mt-4" :cuenta="s.datos_bancarios" :referencia="s.referencia_pago" />
        <p v-if="s.cotizacion_vencida" class="mt-2 text-sm font-semibold text-amber-700 dark:text-amber-300">Venció el {{ fecha(s.cotizacion_vigente_hasta) }}.</p>
      </section>

      <section v-if="s.aceptacion" class="card space-y-3 p-6" aria-labelledby="t-acept" data-testid="aceptacion">
        <h2 id="t-acept" class="flex items-center gap-2 text-sm font-bold text-ink"><FileSignature class="size-4 text-brand-text" aria-hidden="true" /> Aceptación formal</h2>
        <dl class="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2 [&>div]:min-w-0 [&_dd]:break-words">
          <div><dt class="text-xs text-ink-muted">Aceptada el</dt><dd class="text-ink">{{ fecha(s.aceptacion.aceptada_en) }}</dd></div>
          <div><dt class="text-xs text-ink-muted">Versión de los términos</dt><dd class="text-ink">{{ s.aceptacion.terminos_version }}</dd></div>
          <div><dt class="text-xs text-ink-muted">Huella del contenido aceptado</dt><dd class="font-mono text-ink">{{ s.aceptacion.huella }}…</dd></div>
          <div v-if="s.aceptacion.ip"><dt class="text-xs text-ink-muted">IP de la aceptación</dt><dd class="font-mono text-ink">{{ s.aceptacion.ip }}</dd></div>
        </dl>
        <div v-if="firmaUrl" class="rounded-xl border border-line bg-white p-2"><img :src="firmaUrl" alt="Firma digital del solicitante" data-testid="firma-previa" class="mx-auto max-h-32" /></div>
        <p class="text-xs text-ink-muted">Verifica la firma contra la identificación oficial antes de confirmar el pago. Es una firma electrónica simple: el sistema conserva la evidencia técnica.</p>
      </section>

      <section v-if="enEspera" class="card space-y-4 p-6" aria-labelledby="t-pago">
        <h2 id="t-pago" class="text-sm font-bold text-ink">Contrato y pago</h2>
        <DocumentoUploader v-model="contrato" etiqueta="Contrato firmable (PDF)" descripcion="Opcional. El solicitante lo descarga desde su solicitud." />
        <div class="flex flex-wrap items-center justify-between gap-3">
          <p v-if="s.pago_confirmado_at" data-testid="pago-confirmado" class="badge-ok">Pago confirmado el {{ fecha(s.pago_confirmado_at) }}</p>
          <p v-else-if="s.pago_reportado_at" class="text-sm text-ink-muted">El solicitante reportó su transferencia el {{ fecha(s.pago_reportado_at) }}.</p>
          <p v-else class="text-sm text-ink-muted">El solicitante aún no reporta su transferencia.</p>
          <span class="inline-flex gap-2">
            <button v-if="contrato" type="button" class="btn-ghost px-4 py-2 text-sm" :disabled="trabajando" @click="subirContrato">Subir contrato</button>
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
        <button v-if="puedeCotizar" type="button" data-testid="cotizar" class="btn-primary px-5 py-2 text-sm" :disabled="trabajando || !listoParaCotizar" :aria-describedby="!listoParaCotizar ? 'motivo-cotizar' : undefined" @click="cotizando = true">{{ s.estatus === 'cotizada' ? 'Volver a cotizar' : 'Cotizar' }}</button>
        <p v-if="puedeCotizar && !listoParaCotizar" id="motivo-cotizar" data-testid="motivo-cotizar" class="basis-full text-right text-xs text-ink-muted">Para cotizar: {{ faltaParaCotizar.join(' y ') }}.</p>
      </div>

      <AclaracionesPanel :solicitud-id="s.id" autor="admin" />

      <CotizadorModal v-model="cotizando" :solicitud="s" @cotizada="(r) => { aviso = r.message; cargar(); }" />
      <ConfirmModal :model-value="!!rechazandoRecinto" :titulo="`¿Rechazar «${rechazandoRecinto?.nombre ?? ''}»?`" mensaje="El recinto no se cotiza ni se cobra. El solicitante verá tu motivo." confirmar="Rechazar recinto" tono="danger" pedir-motivo motivo-requerido motivo-etiqueta="Motivo del rechazo" @update:model-value="(v) => { if (!v) rechazandoRecinto = null; }" @confirm="rechazarRecinto" />
      <ConfirmModal :model-value="!!rechazandoDoc" titulo="¿Rechazar este documento?" mensaje="El solicitante recibe tu motivo por correo y en la plataforma, y podrá volver a subirlo." confirmar="Rechazar documento" tono="danger" pedir-motivo motivo-requerido :motivo-minimo="10" :error-externo="errorRechazoDoc" :cargando="trabajando" motivo-etiqueta="Motivo para el solicitante" @update:model-value="(v) => { if (!v) { rechazandoDoc = null; errorRechazoDoc = ''; } }" @confirm="rechazarDocumento" />
      <ConfirmModal v-model="rechazando" titulo="¿Rechazar la solicitud?" mensaje="Los recintos pendientes se rechazarán y se notificará al solicitante." confirmar="Rechazar" tono="danger" pedir-motivo motivo-requerido motivo-etiqueta="Motivo del rechazo" @confirm="rechazar" />
    </template>
  </div>
</template>
