<script setup>
import { onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { Plus, Trash2 } from 'lucide-vue-next';
import LienzoCeldas from '../../Components/LienzoCeldas.vue';
import FormField from '../../Components/ui/FormField.vue';
import { useApi } from '../../composables/useApi';
import { useAuth } from '../../composables/useAuth';
import { onKeydownNombre, sanearNombre } from '../../composables/useSaneoFormulario';
import { MAX_RECINTOS, TIPOS_DOCUMENTO, armarPayload, useSolicitudWizard, validarDatos, validarRecinto } from '../../composables/useSolicitudWizard';
import { contarCeldas } from '../../utils/plano';

const router = useRouter();
const api = useApi();
const { user } = useAuth();
const w = useSolicitudWizard();
const { estado, archivos } = w;

const errores = reactive({}); // por uid de recinto
const errorGeneral = ref('');
const enviando = ref(false);
const herramienta = ref('asiento');

const HERRAMIENTAS = [
  { id: 'asiento', etiqueta: 'Asiento' },
  { id: 'pasillo', etiqueta: 'Pasillo' },
  { id: 'escenario', etiqueta: 'Escenario' },
  { id: 'vacio', etiqueta: 'Vacío' },
];
const ESTILO = { asiento: 'bg-brand text-white', pasillo: 'bg-surface text-ink-muted border border-dashed border-line', escenario: 'bg-night-1 text-white', vacio: 'bg-transparent' };
const TEXTO = { escenario: 'E', pasillo: '' };

const aforo = (r) => (r.plano ? contarCeldas(r.plano.celdas).asiento : 0);
const generar = (r) => {
  try {
    w.generar(r);
    delete errores[r.uid];
    w.guardar();
  } catch (e) {
    errores[r.uid] = { plano: e.message };
  }
};
const pintar = (r, i) => { if (r.plano) r.plano.celdas[i].tipo = herramienta.value; };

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

    <article v-for="(r, n) in estado.recintos" :key="r.uid" data-testid="recinto" class="card space-y-4 p-6">
      <div class="flex items-center justify-between">
        <h2 class="text-sm font-bold text-ink">Recinto {{ n + 1 }}</h2>
        <button type="button" class="btn-ghost px-2 py-1 text-xs" :aria-label="`Quitar recinto ${n + 1}`" @click="w.quitarRecinto(r.uid)"><Trash2 class="size-4" aria-hidden="true" /> Quitar</button>
      </div>

      <div class="grid gap-4 sm:grid-cols-2">
        <FormField v-slot="{ id, describedby, invalid }" label="Nombre del recinto" requerido :error="errores[r.uid]?.nombre">
          <input :id="id" v-model="r.nombre" class="field" maxlength="250" :aria-invalid="invalid" :aria-describedby="describedby" @keydown="onKeydownNombre" @input="r.nombre = sanearNombre(r.nombre)" @change="w.guardar()" />
        </FormField>
        <FormField v-slot="{ id, describedby, invalid }" label="Ubicación" requerido :error="errores[r.uid]?.ubicacion">
          <input :id="id" v-model="r.ubicacion" class="field" maxlength="255" :aria-invalid="invalid" :aria-describedby="describedby" @change="w.guardar()" />
        </FormField>
        <FormField v-slot="{ id, describedby }" label="Ciudad" ayuda="Opcional. Se usa para el filtro de ciudades de la cartelera.">
          <input :id="id" v-model="r.ciudad" class="field" maxlength="80" :aria-describedby="describedby" @change="w.guardar()" />
        </FormField>
        <FormField v-slot="{ id, describedby, invalid }" label="Aforo máximo" requerido ayuda="Los asientos del plano no pueden superarlo." :error="errores[r.uid]?.capacidad_declarada">
          <input :id="id" v-model="r.capacidad_declarada" type="number" min="1" max="100000" class="field" :aria-invalid="invalid" :aria-describedby="describedby" @change="w.guardar()" />
        </FormField>
        <FormField v-slot="{ id, describedby }" label="Tipo de escenario">
          <select :id="id" v-model="r.tipo" class="field" :aria-describedby="describedby" @change="generar(r)">
            <option value="frontal">Frontal 2D</option>
            <option value="centro">Arena 360°</option>
          </select>
        </FormField>
        <FormField v-slot="{ id, describedby }" label="Filas de asientos">
          <input :id="id" v-model.number="r.filas" type="number" min="1" max="26" class="field" :aria-describedby="describedby" />
        </FormField>
        <FormField v-slot="{ id, describedby }" label="Asientos por fila">
          <input :id="id" v-model.number="r.asientosPorFila" type="number" min="1" max="40" class="field" :aria-describedby="describedby" />
        </FormField>
        <FormField v-slot="{ id, describedby }" label="Pasillos" ayuda="Opcional. Posiciones separadas por coma, por ejemplo 5,10." class="sm:col-span-2">
          <input :id="id" v-model="r.pasillos" class="field" :aria-describedby="describedby" />
        </FormField>
      </div>

      <button type="button" class="btn-ghost px-4 py-2 text-sm" @click="generar(r)">{{ r.plano ? 'Regenerar plano' : 'Generar plano' }}</button>
      <p v-if="errores[r.uid]?.plano" role="alert" class="text-xs font-semibold text-danger dark:text-rose-300">{{ errores[r.uid].plano }}</p>

      <div v-if="r.plano" class="space-y-3">
        <div class="flex flex-wrap items-center gap-2" role="radiogroup" aria-label="Herramienta de dibujo">
          <button v-for="h in HERRAMIENTAS" :key="h.id" type="button" role="radio" :aria-checked="herramienta === h.id"
            :class="['rounded-lg border-2 px-3 py-1.5 text-xs font-bold', herramienta === h.id ? 'border-brand bg-brand-soft text-brand-text' : 'border-line text-ink-muted']" @click="herramienta = h.id">{{ h.etiqueta }}</button>
          <span data-testid="aforo-recinto" class="ml-auto text-xs font-semibold text-ink-muted">{{ aforo(r) }} de {{ r.capacidad_declarada || 0 }} asientos</span>
        </div>
        <LienzoCeldas :celdas="r.plano.celdas" :columnas="r.plano.columnas" :tam="1.5" :etiqueta="`Plano del recinto ${n + 1}`"
          :clases="(c) => ESTILO[c.tipo]" :texto="(c) => TEXTO[c.tipo] ?? ''" :titulo="(c) => c.tipo"
          @pintar="(i) => pintar(r, i)" @fin="w.guardar()" />
      </div>
    </article>

    <button v-if="estado.recintos.length < MAX_RECINTOS" type="button" class="btn-ghost px-4 py-2 text-sm" @click="w.agregarRecinto()"><Plus class="size-4" aria-hidden="true" /> Agregar otro recinto</button>

    <div class="flex items-center justify-between">
      <router-link :to="{ name: 'SolicitudNueva' }" class="btn-ghost px-4 py-2 text-sm">Volver a datos fiscales</router-link>
      <button type="submit" class="btn-cta px-6 py-3 text-sm" :disabled="enviando">{{ enviando ? 'Enviando…' : 'Enviar solicitud' }}</button>
    </div>
  </form>
</template>
