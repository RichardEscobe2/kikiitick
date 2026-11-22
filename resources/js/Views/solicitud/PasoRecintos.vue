<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { ArrowLeft, Plus } from 'lucide-vue-next';
import RecintoCard from '../../Components/solicitud/RecintoCard.vue';
import { useApi } from '../../composables/useApi';
import { useAuth } from '../../composables/useAuth';
import { MAX_RECINTOS, TIPOS_DOCUMENTO, armarPayload, useSolicitudWizard, validarDatos, validarRecinto } from '../../composables/useSolicitudWizard';

const router = useRouter();
const api = useApi();
const { user } = useAuth();
const w = useSolicitudWizard();
const { estado, archivos } = w;

const errores = reactive({}); // por uid de recinto
const errorGeneral = ref('');
const enviando = ref(false);

const enviar = async () => {
  errorGeneral.value = '';
  const amplia = user.value?.rol === 'organizador';
  if (!amplia && Object.keys(validarDatos(estado.datos)).length) {
    router.replace({ name: 'SolicitudNueva' });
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
  if (hayError) return;

  enviando.value = true;
  try {
    const { solicitud } = await api.post('/api/solicitud-organizador', armarPayload(estado.datos, estado.recintos, { incluirFiscales: !amplia }), { silencioso: true });
    // Los documentos van aparte (multipart): si alguno falla la solicitud ya existe y se reintenta desde «Mi solicitud».
    let fallaron = 0;
    for (const tipo of TIPOS_DOCUMENTO) {
      if (!archivos[tipo]) continue;
      const fd = new FormData();
      fd.append('tipo', tipo);
      fd.append('archivo', archivos[tipo]);
      try { await api.post(`/api/solicitudes-organizador/${solicitud.id}/documentos`, fd, { silencioso: true }); } catch { fallaron++; }
    }
    w.reiniciar();
    router.push({ name: 'MiSolicitud', params: { id: solicitud.id }, query: fallaron ? { docs: String(fallaron) } : {} });
  } catch (e) {
    errorGeneral.value = e.message;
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
  if (!estado.datosListos && user.value?.rol !== 'organizador') router.replace({ name: 'SolicitudNueva' });
  else if (!estado.recintos.length) w.agregarRecinto();
});
</script>

<template>
  <form class="mx-auto w-full max-w-4xl space-y-6" novalidate @submit.prevent="enviar">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-2xl font-black text-ink">Recintos y planos</h1>
        <p class="mt-1 text-sm text-ink-muted">Hasta {{ MAX_RECINTOS }} recintos. El administrador revisa cada plano antes de cotizar.</p>
      </div>
      <p data-testid="aforo-total" class="rounded-full bg-brand-soft px-3 py-1.5 text-sm font-bold text-brand-text">Aforo total: {{ w.totalAforo.value }} asientos</p>
    </header>

    <p v-if="errorGeneral" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ errorGeneral }}</p>

    <RecintoCard v-for="(r, n) in estado.recintos" :key="r.uid" :recinto="r" :numero="n + 1" :errores="errores[r.uid] ?? {}" @quitar="w.quitarRecinto(r.uid)" @guardar="w.guardar()" />

    <button v-if="estado.recintos.length < MAX_RECINTOS" type="button" class="btn-ghost px-4 py-2 text-sm" @click="w.agregarRecinto()"><Plus class="size-4" aria-hidden="true" /> Agregar otro recinto</button>

    <div class="flex items-center justify-between">
      <router-link :to="{ name: 'SolicitudNueva' }" class="btn-secondary px-5 py-3 text-sm"><ArrowLeft class="size-4" aria-hidden="true" /> Volver a datos fiscales</router-link>
      <button type="submit" class="btn-cta px-6 py-3 text-sm" :disabled="enviando">{{ enviando ? 'Enviando…' : 'Enviar solicitud' }}</button>
    </div>
  </form>
</template>
