<script setup>
import { ZONA } from '../../utils/zona';
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { ArrowLeft, Download, TriangleAlert } from 'lucide-vue-next';
import { useRouter } from 'vue-router';
import AceptacionCotizacion from '../../Components/solicitud/AceptacionCotizacion.vue';
import AclaracionesPanel from '../../Components/solicitud/AclaracionesPanel.vue';
import CuentaPagoCard from '../../Components/solicitud/CuentaPagoCard.vue';
import DocumentoDevuelto from '../../Components/solicitud/DocumentoDevuelto.vue';
import DocumentosSolicitud from '../../Components/solicitud/DocumentosSolicitud.vue';
import ResumenSolicitud from '../../Components/solicitud/ResumenSolicitud.vue';
import ConfirmModal from '../../Components/ui/ConfirmModal.vue';
import DocumentoUploader from '../../Components/ui/DocumentoUploader.vue';
import FormField from '../../Components/ui/FormField.vue';
import MoneyText from '../../Components/ui/MoneyText.vue';
import SlaCountdown from '../../Components/ui/SlaCountdown.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import { useApi } from '../../composables/useApi';
import { useSolicitudWizard } from '../../composables/useSolicitudWizard';
import { useRutasSolicitud } from '../../composables/useRutasSolicitud';

const { enPerfil, rutas } = useRutasSolicitud();
const route = useRoute();
const router = useRouter();
const wizard = useSolicitudWizard();
const api = useApi();
const base = `/api/solicitudes-organizador/${route.params.id}`;

const cargando = ref(true);
const error = ref('');
const s = ref(null);
const aviso = ref('');
const errorAccion = ref('');
const trabajando = ref(false);
const declinando = ref(false);
const referencia = ref('');
const comprobante = ref(null);
const errorComprobante = ref('');

const formatoMxn = (n) => (n === null || n === undefined ? '' : new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' }).format(n));
const fecha = (f) => (f ? new Date(f).toLocaleString('es-MX', { timeZone: ZONA, dateStyle: 'long', timeStyle: 'short' }) : '');
const contrato = computed(() => s.value?.documentos?.find((d) => d.tipo === 'contrato') ?? null);
const docsFaltantes = Number(route.query.docs ?? 0);
const aceptando = ref(false);
const terminosVersion = ref('');
const devueltos = computed(() => s.value?.documentos?.filter((d) => d.estatus === 'rechazado') ?? []);
// RN-30: lo que se cotiza y se cobra son SOLO los recintos aprobados en la revisión.
const contratados = computed(() => (s.value?.recintos ?? []).filter((r) => r.estatus_revision !== 'rechazado'));
const noAprobados = computed(() => (s.value?.recintos ?? []).filter((r) => r.estatus_revision === 'rechazado'));
const enProceso = computed(() => route.query.aviso === 'en-proceso');

const cargar = async () => {
  try {
    s.value = await api.get(base, { silencioso: true });
    api.get('/api/catalogos', { silencioso: true }).then((c) => { terminosVersion.value = c.reglas?.terminos_version ?? ''; }).catch(() => {});
  } catch (e) {
    error.value = e.message;
  } finally {
    cargando.value = false;
  }
};

// Todas las acciones devuelven la solicitud actualizada en `solicitud`; si fallan, el mensaje es el del servidor.
const accion = async (fn) => {
  errorAccion.value = '';
  trabajando.value = true;
  try {
    const r = await fn();
    if (r?.solicitud) s.value = r.solicitud;
    aviso.value = r?.message ?? '';
  } catch (e) {
    errorAccion.value = e.message;
  } finally {
    trabajando.value = false;
  }
};

// La aceptación formal (términos + firma + identificación) la hace AceptacionCotizacion; aquí solo se refleja el resultado.
const alAceptar = (r) => {
  if (r?.solicitud) s.value = r.solicitud;
  aviso.value = r?.message ?? '';
};
// «Volver a aplicar»: el borrador arranca con los datos de la solicitud cerrada para corregir lo observado.
const volverAAplicar = () => {
  wizard.precargarDesde(s.value);
  router.push({ name: rutas.nueva });
};
const declinar = (motivo) => {
  declinando.value = false;
  return accion(() => api.post(`${base}/declinar-cotizacion`, { motivo: motivo || undefined }, { silencioso: true }));
};
const reportarPago = async () => {
  errorComprobante.value = '';
  await accion(async () => {
    if (comprobante.value) {
      const fd = new FormData();
      fd.append('tipo', 'comprobante_pago');
      fd.append('archivo', comprobante.value);
      try { await api.post(`${base}/documentos`, fd, { silencioso: true }); } catch (e) { errorComprobante.value = e.message; throw e; }
    }

    return api.post(`${base}/reportar-pago`, { referencia: referencia.value.trim() || undefined }, { silencioso: true });
  });
};
const descargarContrato = () => accion(async () => {
  // Enlace firmado de 10 minutos: se pide al momento de descargar, nunca se guarda.
  const { url } = await api.get(`${base}/documentos/${contrato.value.id}/enlace`, { silencioso: true });
  window.open(url, '_blank', 'noopener');
});

onMounted(cargar);
</script>

<template>
  <div class="mx-auto w-full max-w-3xl space-y-6">
    <Esqueleto v-if="cargando" tipo="detalle" texto="Cargando tu solicitud…" class="py-20 text-center text-sm text-ink-muted" />

    <div v-else-if="error" class="card p-8 text-center">
      <TriangleAlert class="mx-auto mb-3 size-9 text-amber-600" aria-hidden="true" />
      <h1 class="mb-1 text-lg font-bold text-ink">No pudimos abrir esta solicitud</h1>
      <p role="alert" class="text-sm text-ink-muted">{{ error }}</p>
    </div>

    <template v-else>
      <nav v-if="enPerfil" aria-label="Navegación de la solicitud">
        <router-link :to="{ name: rutas.lista }" data-testid="volver-lista" class="btn-secondary px-4 py-2 text-sm"><ArrowLeft class="size-4" aria-hidden="true" /> Volver a mis solicitudes</router-link>
      </nav>
      <nav v-else class="flex flex-wrap items-center gap-3" aria-label="Navegación de la solicitud">
        <router-link to="/" data-testid="volver-inicio" class="btn-secondary px-4 py-2 text-sm"><ArrowLeft class="size-4" aria-hidden="true" /> Volver al inicio</router-link>
        <router-link :to="{ name: rutas.lista }" class="text-sm font-semibold text-brand-text hover:underline">Mis solicitudes</router-link>
      </nav>

      <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 v-if="!enPerfil" class="text-2xl font-black text-ink">Mi solicitud de organizador</h1>
          <p class="text-sm text-ink-muted">Enviada el {{ fecha(s.created_at) }} · {{ s.recintos?.length ?? 0 }} recinto(s)</p>
        </div>
        <span data-testid="estatus"><StatusBadge dominio="solicitud" :valor="s.estatus" /></span>
      </header>

      <p v-if="enProceso" data-testid="aviso-en-proceso" role="status" class="rounded-xl border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900 dark:border-sky-800 dark:bg-sky-950 dark:text-sky-100">
        Ya tienes una solicitud en proceso. Podrás enviar otra cuando se resuelva (por ejemplo, si es rechazada).
      </p>
      <p v-if="docsFaltantes" role="status" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
        Tu solicitud se envió, pero {{ docsFaltantes }} documento(s) no se subieron. Súbelos en «Tus documentos», más abajo.
      </p>
      <p v-if="aviso" role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ aviso }}</p>
      <p v-if="errorAccion" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ errorAccion }}</p>

      <!-- 1. Pendiente de cotización -->
      <section v-if="s.estatus === 'pendiente_cotizacion'" data-testid="panel-pendiente" class="card space-y-3 p-6">
        <h2 class="font-bold text-ink">Estamos preparando tu cotización</h2>
        <p class="text-sm text-ink-muted">Un administrador revisa tus datos y los planos de tus recintos.</p>
        <SlaCountdown v-if="s.sla && !s.sla.vencido" :hasta="s.sla.vence_en" formato="largo" etiqueta="Tiempo restante de respuesta:" />
        <p v-else-if="s.sla?.vencido" data-testid="sla-vencido" class="text-sm font-semibold text-amber-700 dark:text-amber-300">Superamos las {{ s.sla.horas_limite }} horas de respuesta comprometidas; tu solicitud sigue en revisión.</p>
      </section>

      <!-- 2. Cotizada -->
      <section v-else-if="s.estatus === 'cotizada'" data-testid="panel-cotizada" class="card space-y-4 p-6">
        <h2 class="font-bold text-ink">Tu cotización</h2>
        <ul class="divide-y divide-line/50 text-sm">
          <li v-for="r in contratados" :key="r.id" class="flex justify-between gap-3 py-2"><span class="text-ink">{{ r.nombre }}</span><MoneyText :valor="r.renta_anual_cotizada" class="font-semibold text-ink" /></li>
        </ul>
        <ul v-if="noAprobados.length" data-testid="recintos-no-aprobados" class="space-y-1 rounded-xl bg-surface-low p-3 text-xs text-ink-muted">
          <li v-for="r in noAprobados" :key="r.id"><strong class="text-ink">{{ r.nombre }}</strong> no se incluye en esta cotización: {{ r.motivo_rechazo || 'rechazado en la revisión' }}.</li>
        </ul>
        <dl class="space-y-1.5 border-t border-line pt-3 text-sm">
          <div class="flex justify-between text-ink-muted"><dt>Renta anual</dt><dd data-testid="monto"><MoneyText :valor="s.monto_anual_cotizado" /></dd></div>
          <div class="flex justify-between text-ink-muted"><dt>IVA</dt><dd data-testid="iva"><MoneyText :valor="s.iva" /></dd></div>
          <div class="flex justify-between font-black text-ink"><dt>Total con IVA</dt><dd data-testid="total" class="text-brand-text"><MoneyText :valor="s.total_con_iva" /></dd></div>
          <div class="flex justify-between text-ink-muted"><dt>Comisión por boleto</dt><dd data-testid="comision">{{ s.comision_porcentaje }} % del precio</dd></div>
          <div class="flex justify-between text-ink-muted"><dt>Duración del contrato</dt><dd data-testid="meses">{{ s.meses_contrato }} {{ s.meses_contrato === 1 ? 'mes' : 'meses' }}</dd></div>
        </dl>
        <p v-if="s.notas_cotizacion" class="rounded-xl bg-surface-low p-3 text-sm text-ink-muted">{{ s.notas_cotizacion }}</p>
        <p v-if="s.cotizacion_vencida" data-testid="vencida" role="alert" class="text-sm font-semibold text-amber-700 dark:text-amber-300">Esta cotización venció el {{ fecha(s.cotizacion_vigente_hasta) }}. Pide a un administrador que la renueve.</p>
        <p v-else-if="s.cotizacion_vigente_hasta" class="text-xs text-ink-muted">Vigente hasta el {{ fecha(s.cotizacion_vigente_hasta) }}.</p>
        <div class="flex flex-wrap justify-end gap-3">
          <button type="button" class="btn-ghost px-4 py-2 text-sm" :disabled="trabajando" @click="declinando = true">Declinar</button>
          <button type="button" data-testid="aceptar" class="btn-cta px-5 py-2 text-sm" :disabled="trabajando || s.cotizacion_vencida" @click="aceptando = true">Aceptar cotización</button>
        </div>
      </section>

      <!-- 3. En espera de pago -->
      <section v-else-if="s.estatus === 'en_espera_pago'" data-testid="panel-pago" class="card space-y-4 p-6">
        <h2 class="font-bold text-ink">Contrato y pago</h2>
        <p class="text-sm text-ink-muted">Total a transferir: <MoneyText :valor="s.total_con_iva" class="font-bold text-ink" /></p>
        <CuentaPagoCard v-if="s.datos_bancarios" :cuenta="s.datos_bancarios" :referencia="s.referencia_pago" :total="formatoMxn(s.total_con_iva)" />
        <div v-else-if="s.datos_bancarios_pago" class="rounded-xl bg-surface-low p-4">
          <p class="text-xs font-bold text-ink-muted">Datos para tu transferencia</p>
          <p data-testid="bancarios" class="mt-1 whitespace-pre-line text-sm text-ink">{{ s.datos_bancarios_pago }}</p>
        </div>
        <button v-if="contrato" type="button" data-testid="contrato" class="btn-ghost px-4 py-2 text-sm" :disabled="trabajando" @click="descargarContrato"><Download class="size-4" aria-hidden="true" /> Descargar contrato</button>
        <p v-else class="text-sm text-ink-muted">El contrato aún no está disponible; te avisaremos cuando un administrador lo suba.</p>

        <p v-if="s.pago_reportado_at" data-testid="pago-reportado" class="rounded-xl bg-brand-soft p-3 text-sm text-brand-strong dark:text-indigo-200">Reportaste tu transferencia el {{ fecha(s.pago_reportado_at) }}. Un administrador la confirmará.</p>
        <form v-else class="space-y-4" @submit.prevent="reportarPago">
          <FormField v-slot="{ id, describedby }" label="Referencia de la transferencia" ayuda="Opcional.">
            <input :id="id" v-model="referencia" class="field" maxlength="120" :aria-describedby="describedby" />
          </FormField>
          <DocumentoUploader v-model="comprobante" etiqueta="Comprobante de pago" descripcion="Opcional. PDF, JPG o PNG." :error="errorComprobante" />
          <div class="flex justify-end"><button type="submit" data-testid="reportar" class="btn-primary px-5 py-2 text-sm" :disabled="trabajando">Ya realicé mi transferencia</button></div>
        </form>
      </section>

      <!-- 4. Aprobada -->
      <section v-else-if="s.estatus === 'aprobada'" data-testid="panel-aprobada" class="card space-y-3 p-6">
        <h2 class="font-bold text-ink">Tu solicitud fue aprobada</h2>
        <ul class="divide-y divide-line/50 text-sm">
          <li v-for="r in s.recintos" :key="r.id" class="flex items-start justify-between gap-3 py-2">
            <span><span class="text-ink">{{ r.nombre }}</span><span v-if="r.motivo_rechazo" class="block text-xs text-ink-muted">{{ r.motivo_rechazo }}</span></span>
            <StatusBadge dominio="revision" :valor="r.estatus_revision" />
          </li>
        </ul>
        <router-link to="/organizador/recintos" class="btn-primary px-4 py-2 text-sm">Ir a mis recintos</router-link>
      </section>

      <!-- 5. Rechazada -->
      <section v-else data-testid="panel-rechazada" class="card space-y-2 p-6">
        <h2 class="font-bold text-ink">Tu solicitud no continuó</h2>
        <p data-testid="motivo" class="rounded-xl bg-surface-low p-3 text-sm text-ink"><strong>Motivo:</strong> {{ s.motivo_rechazo || 'No se registró un motivo.' }}</p>
        <p v-if="s.cerrada_por === 'solicitante'" class="text-xs text-ink-muted">La declinaste tú el {{ fecha(s.resuelta_at) }}.</p>
        <button type="button" data-testid="volver-a-aplicar" class="btn-primary mt-2 px-4 py-2 text-sm" @click="volverAAplicar">Volver a aplicar</button>
        <p class="text-xs text-ink-muted">Conservamos tus datos y tus recintos para que solo corrijas lo observado; los documentos se vuelven a subir.</p>
      </section>

      <section v-if="devueltos.length && ['pendiente_cotizacion', 'cotizada', 'en_espera_pago'].includes(s.estatus)" class="space-y-3" aria-label="Documentos devueltos">
        <DocumentoDevuelto v-for="d in devueltos" :key="d.id" :solicitud-id="s.id" :documento="d" @resubido="cargar" />
      </section>

      <DocumentosSolicitud v-if="['pendiente_cotizacion', 'cotizada', 'en_espera_pago'].includes(s.estatus) && !s.documentos_heredados" :solicitud="s" @subido="cargar" />

      <ResumenSolicitud :solicitud="s" />

      <AclaracionesPanel :solicitud-id="s.id" autor="solicitante" />

      <AceptacionCotizacion v-model="aceptando" :solicitud="s" :terminos-version="terminosVersion" @aceptada="alAceptar" />

      <ConfirmModal v-model="declinando" titulo="¿Declinar la cotización?" mensaje="La solicitud se cierra y no podrás retomarla; podrás enviar una nueva." confirmar="Declinar" tono="danger" pedir-motivo @confirm="declinar" />
    </template>
  </div>
</template>
