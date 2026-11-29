<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { ArrowLeft, Plus } from 'lucide-vue-next';
import ConfirmarEnvioSolicitud from '../../Components/solicitud/ConfirmarEnvioSolicitud.vue';
import RecintoCard from '../../Components/solicitud/RecintoCard.vue';
import SubidaDocumentos from '../../Components/solicitud/SubidaDocumentos.vue';
import { useApi } from '../../composables/useApi';
import { MAX_RECINTOS, TIPOS_DOCUMENTO, armarPayload, useSolicitudWizard, validarDatos, validarRecinto } from '../../composables/useSolicitudWizard';
import { useRutasSolicitud } from '../../composables/useRutasSolicitud';

const { enPerfil, rutas } = useRutasSolicitud();
const router = useRouter();
const api = useApi();
const w = useSolicitudWizard();
const { estado, archivos } = w;

const errores = reactive({}); // por uid de recinto
const errorGeneral = ref('');
const enviando = ref(false);
const confirmando = ref(false);
const subida = ref(null); // { id, documentos } mientras se envían los documentos de la solicitud ya creada
const ETIQUETAS_DOC = { constancia_fiscal: 'Constancia de situación fiscal', identificacion_oficial: 'Identificación oficial del representante', acta_constitutiva: 'Acta constitutiva' };

const irASolicitud = (id, sinSubir = 0) => router.push({ name: rutas.detalle, params: { id }, query: sinSubir ? { docs: String(sinSubir) } : {} });

/** Enter dentro de un campo NO envía (ni valida): solo el botón «Enviar solicitud» abre la confirmación. */
const ignorarEnter = (e) => { if (e.target.tagName !== 'BUTTON' && e.target.tagName !== 'TEXTAREA') e.preventDefault(); };

/** Valida el borrador y, si está completo, pide la confirmación con el resumen antes de enviar. */
const pedirConfirmacion = () => {
  errorGeneral.value = '';
  if (!estado.hereda && Object.keys(validarDatos(estado.datos)).length) {
    router.replace({ name: rutas.nueva });
    return;
  }
  if (!estado.recintos.length) {
    errorGeneral.value = 'Agrega al menos un recinto.';
    return;
  }
  let hayError = false;
  for (const r of estado.recintos) {
    const e = validarRecinto(r);
    errores[r.uid] = e;
    if (Object.keys(e).length) hayError = true;
  }
  if (!hayError) confirmando.value = true;
};

/** Solo se llama tras la confirmación: el borrador ya se validó en `pedirConfirmacion`. */
const enviar = async () => {
  errorGeneral.value = '';
  enviando.value = true;
  try {
    const { solicitud } = await api.post('/api/solicitud-organizador', armarPayload(estado.datos, estado.recintos, { incluirFiscales: !estado.hereda }), { silencioso: true });
    // Los documentos van aparte (multipart) y a la vista: no se avanza como si todo hubiera llegado si alguno falló.
    const documentos = TIPOS_DOCUMENTO.filter((tipo) => archivos[tipo]).map((tipo) => ({ tipo, etiqueta: ETIQUETAS_DOC[tipo], archivo: archivos[tipo] }));
    confirmando.value = false;
    if (documentos.length) subida.value = { id: solicitud.id, documentos };
    w.reiniciar();
    if (!documentos.length) irASolicitud(solicitud.id);
  } catch (e) {
    confirmando.value = false;
    errorGeneral.value = e.message;
    // Un 422 por datos fiscales faltantes (ampliación sin datos previos) se corrige en el paso 1.
    if (['razon_social', 'rfc', 'telefono_contacto'].some((c) => e.errores?.[c])) { router.replace({ name: rutas.nueva, query: { faltan: Object.keys(e.errores).join(',') } }); return; }
    for (const [campo, msgs] of Object.entries(e.errores ?? {})) {
      const m = campo.match(/^recintos\.(\d+)\./);
      const r = m && estado.recintos[Number(m[1])];
      if (r) errores[r.uid] = { ...(errores[r.uid] ?? {}), plano: msgs[0] };
    }
  } finally {
    enviando.value = false;
  }
};

onMounted(() => {
  // Sin datos del paso 1 no se puede llegar aquí (salvo organizador que amplía).
  if (!estado.datosListos && !estado.hereda) router.replace({ name: rutas.nueva });
  else if (!estado.recintos.length) w.agregarRecinto();
});
</script>

<template>
  <SubidaDocumentos v-if="subida" :solicitud-id="subida.id" :documentos="subida.documentos" @completa="irASolicitud(subida.id)" @continuar="(n) => irASolicitud(subida.id, n)" />
  <form v-else class="mx-auto w-full max-w-4xl space-y-6" novalidate @keydown.enter="ignorarEnter" @submit.prevent="pedirConfirmacion">
    <header class="flex flex-wrap items-end gap-3" :class="enPerfil ? 'justify-end' : 'justify-between'">
      <div v-if="!enPerfil">
        <h1 class="titulo-pagina text-2xl font-black text-ink">Recintos y planos</h1>
        <p class="mt-1 text-sm text-ink-muted">Hasta {{ MAX_RECINTOS }} recintos. El administrador revisa cada plano antes de cotizar.</p>
      </div>
      <p data-testid="aforo-total" class="rounded-full bg-brand-soft px-3 py-1.5 text-sm font-bold text-brand-text">Aforo total: {{ w.totalAforo.value }} asientos</p>
    </header>

    <p v-if="errorGeneral" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ errorGeneral }}</p>

    <RecintoCard v-for="(r, n) in estado.recintos" :key="r.uid" :recinto="r" :numero="n + 1" :errores="errores[r.uid] ?? {}" @quitar="w.quitarRecinto(r.uid)" @guardar="w.guardar()" />

    <button v-if="estado.recintos.length < MAX_RECINTOS" type="button" class="btn-ghost px-4 py-2 text-sm" @click="w.agregarRecinto()"><Plus class="size-4" aria-hidden="true" /> Agregar otro recinto</button>

    <div class="flex flex-wrap items-center justify-between gap-3">
      <router-link :to="{ name: rutas.nueva }" class="btn-secondary px-5 py-3 text-sm"><ArrowLeft class="size-4" aria-hidden="true" /> Volver a datos fiscales</router-link>
      <button type="submit" class="btn-cta px-6 py-3 text-sm" :disabled="enviando">{{ enviando ? 'Enviando…' : 'Enviar solicitud' }}</button>
    </div>

    <ConfirmarEnvioSolicitud v-model="confirmando" :recintos="estado.recintos" :enviando="enviando" @confirmar="enviar" />
  </form>
</template>
