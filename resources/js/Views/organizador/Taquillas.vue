<script setup>
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { computed, onMounted, reactive, ref } from 'vue';
import { Pencil, Power, Store, Wallet } from 'lucide-vue-next';
import BotonFlotante from '../../Components/movil/BotonFlotante.vue';
import FilaCompacta from '../../Components/movil/FilaCompacta.vue';
import HojaAcciones from '../../Components/movil/HojaAcciones.vue';
import ControlSegmentado from '../../Components/ui/ControlSegmentado.vue';
import EmptyState from '../../Components/ui/EmptyState.vue';
import ModalBase from '../../Components/ui/ModalBase.vue';
import { useEsMovil } from '../../composables/useDispositivo';
import PersonalPanel from '../../Components/organizador/PersonalPanel.vue';
import ConfirmModal from '../../Components/ui/ConfirmModal.vue';
import FormField from '../../Components/ui/FormField.vue';
import { useApi } from '../../composables/useApi';

const api = useApi();
const taquillas = ref([]);
const teatros = ref([]);
const cargando = ref(true);
const error = ref('');
const errores = ref({});
const nueva = reactive({ teatro_id: '', nombre: '' });

const cargar = async () => {
  try { taquillas.value = await api.get('/api/organizador/taquillas', { silencioso: true }); } catch (e) { error.value = e.message; } finally { cargando.value = false; }
};
// Móvil: dos pestañas con listas limpias; alta y edición en hojas inferiores.
const esMovil = useEsMovil();
const pestana = ref('taquillas');
const cajeros = ref([]);
const totalCajeros = ref(null);
const alRecibirCajeros = (lista) => { cajeros.value = lista; totalCajeros.value = lista.length; };
const PESTANAS = computed(() => [
  { valor: 'taquillas', etiqueta: `Taquillas físicas (${taquillas.value.length})` },
  { valor: 'cajeros', etiqueta: `Cajeros (${totalCajeros.value ?? '…'})` },
]);
const cajerosDe = (t) => cajeros.value.filter((c) => c.taquilla_id === t.id).map((c) => c.nombre).join(', ');
const altaAbierta = ref(false);
const menuAbierto = ref(false);
const sel = ref(null);
const editando = ref(null); // { id, nombre }
const acciones = computed(() => [
  { id: 'editar', etiqueta: 'Editar nombre', icono: Pencil },
  { id: 'alternar', etiqueta: sel.value?.activa ? 'Desactivar taquilla' : 'Activar taquilla', icono: Power, peligro: Boolean(sel.value?.activa) },
]);
const aDesactivar = ref(null);
const limpiarErrores = () => { error.value = ''; errores.value = {}; };
const abrirAlta = () => { limpiarErrores(); altaAbierta.value = true; };
const abrirMenu = (t) => { sel.value = t; menuAbierto.value = true; };
const elegirAccion = (id) => {
  if (id === 'editar') { limpiarErrores(); editando.value = { id: sel.value.id, nombre: sel.value.nombre }; } else if (sel.value.activa) aDesactivar.value = sel.value;
  else alternar(sel.value);
};
const confirmarDesactivar = async () => { const t = aDesactivar.value; aDesactivar.value = null; await alternar(t); };
const guardarNombre = async () => {
  limpiarErrores();
  try {
    await api.put(`/api/organizador/taquillas/${editando.value.id}`, { nombre: editando.value.nombre.trim() }, { silencioso: true });
    editando.value = null;
    await cargar();
  } catch (e) { error.value = e.message; errores.value = e.errores ?? {}; }
};

const crear = async () => {
  error.value = '';
  errores.value = {};
  try {
    await api.post('/api/organizador/taquillas', { teatro_id: Number(nueva.teatro_id), nombre: nueva.nombre.trim() }, { silencioso: true });
    Object.assign(nueva, { nombre: '' });
    altaAbierta.value = false;
    await cargar();
  } catch (e) { error.value = e.message; errores.value = e.errores ?? {}; }
};
const alternar = async (t) => {
  try { await api.put(`/api/organizador/taquillas/${t.id}`, { activa: !t.activa }, { silencioso: true }); await cargar(); } catch (e) { error.value = e.message; }
};

onMounted(async () => {
  try { teatros.value = await api.get('/api/organizador/teatros', { silencioso: true }); } catch { /* sin recintos no se pueden crear cajas */ }
  cargar();
});
</script>

<template>
  <div v-if="esMovil" class="space-y-3" data-testid="taquillas-movil">
    <h1 class="sr-only">Taquillas y cajeros</h1>
    <ControlSegmentado v-model="pestana" rol="tablist" etiqueta="Taquillas y cajeros" :opciones="PESTANAS" />
    <p v-if="error && !altaAbierta && !editando" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>

    <section v-show="pestana === 'taquillas'" id="panel-taquillas" role="tabpanel" aria-labelledby="tab-taquillas" class="space-y-3 pb-20">
      <Esqueleto v-if="cargando" texto="Cargando…" class="text-sm text-ink-muted" />
      <div v-else-if="!taquillas.length" class="card"><EmptyState titulo="Aún no tienes taquillas" descripcion="Crea la primera caja en uno de tus recintos." /></div>
      <ul v-else class="card divide-y divide-line/50 overflow-hidden">
        <li v-for="t in taquillas" :key="t.id" data-testid="taquilla">
          <FilaCompacta :titulo="t.nombre" :subtitulo="t.teatro?.nombre" :icono="Store" :tono="t.activa ? 'brand' : 'neutral'" menu pulsable @abrir="abrirMenu(t)" @menu="abrirMenu(t)">
            <template #insignias>
              <span :class="t.activa ? 'badge-ok' : 'badge-neutral'">{{ t.activa ? 'Activa' : 'Inactiva' }}</span>
              <span v-if="totalCajeros !== null" class="min-w-0 truncate text-xs text-ink-muted" data-testid="cajero-asignado">{{ cajerosDe(t) || 'Sin cajero' }}</span>
            </template>
          </FilaCompacta>
        </li>
      </ul>
      <BotonFlotante etiqueta="Nueva taquilla" @click="abrirAlta" />
    </section>

    <div v-show="pestana === 'cajeros'" id="panel-cajeros" role="tabpanel" aria-labelledby="tab-cajeros">
      <PersonalPanel titulo="Cajeros" url="/api/organizador/cajeros" tipo="cajero" :taquillas="taquillas" @lista="alRecibirCajeros" />
    </div>

    <ModalBase v-model="altaAbierta" titulo="Nueva taquilla" tamano="sm">
      <form id="alta-taquilla" class="space-y-4" novalidate @submit.prevent="crear">
        <p v-if="error" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>
        <FormField v-slot="{ id }" label="Recinto" requerido :error="errores.teatro_id?.[0]"><select :id="id" v-model="nueva.teatro_id" class="field"><option value="">Elige un recinto</option><option v-for="t in teatros" :key="t.id" :value="t.id">{{ t.nombre }}</option></select></FormField>
        <FormField v-slot="{ id }" label="Nombre de la caja" requerido :error="errores.nombre?.[0]"><input :id="id" v-model="nueva.nombre" class="field" maxlength="255" placeholder="Caja 1" autocomplete="off" /></FormField>
      </form>
      <template #footer><button type="submit" form="alta-taquilla" data-testid="crear-taquilla" class="btn-primary min-h-12 w-full text-sm" :disabled="!nueva.teatro_id || !nueva.nombre.trim()">Agregar taquilla</button></template>
    </ModalBase>

    <ModalBase :model-value="!!editando" titulo="Editar taquilla" tamano="sm" @update:model-value="(v) => { if (!v) editando = null; }">
      <form v-if="editando" id="editar-taquilla" class="space-y-4" novalidate @submit.prevent="guardarNombre">
        <p v-if="error" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>
        <FormField v-slot="{ id }" label="Nombre de la caja" requerido :error="errores.nombre?.[0]"><input :id="id" v-model="editando.nombre" class="field" maxlength="255" autocomplete="off" /></FormField>
      </form>
      <template #footer><button type="submit" form="editar-taquilla" data-testid="guardar-taquilla" class="btn-primary min-h-12 w-full text-sm" :disabled="!editando?.nombre.trim()">Guardar</button></template>
    </ModalBase>

    <HojaAcciones v-model="menuAbierto" :titulo="sel?.nombre ?? 'Taquilla'" :subtitulo="sel?.teatro?.nombre" :acciones="acciones" @elegir="elegirAccion" />
    <ConfirmModal :model-value="!!aDesactivar" titulo="¿Desactivar taquilla?" :mensaje="`«${aDesactivar?.nombre}» quedará inactiva: sus cajeros no podrán vender hasta que la actives de nuevo.`" confirmar="Desactivar" tono="danger" @update:model-value="(v) => { if (!v) aDesactivar = null; }" @confirm="confirmarDesactivar" />
  </div>

  <div v-else class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3"><div><h1 class="titulo-pagina text-2xl font-black text-ink">Taquillas</h1><p class="titulo-pagina text-sm text-ink-muted">Cajas físicas de tus recintos y el personal que vende en ellas.</p></div><router-link :to="{ name: 'OrganizadorCorteCaja' }" data-testid="ir-corte" class="btn-secondary px-4 py-2 text-sm"><Wallet class="size-4" aria-hidden="true" /> Corte de caja</router-link></header>

    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>

    <section class="card space-y-4 p-6" data-tour="taquillas" aria-labelledby="t-cajas">
      <h2 id="t-cajas" class="font-bold text-ink">Taquillas físicas</h2>
      <form class="grid gap-3 sm:grid-cols-3" novalidate @submit.prevent="crear">
        <FormField v-slot="{ id }" label="Recinto" requerido :error="errores.teatro_id?.[0]"><select :id="id" v-model="nueva.teatro_id" class="field"><option value="">Elige un recinto</option><option v-for="t in teatros" :key="t.id" :value="t.id">{{ t.nombre }}</option></select></FormField>
        <FormField v-slot="{ id }" label="Nombre de la caja" requerido :error="errores.nombre?.[0]"><input :id="id" v-model="nueva.nombre" class="field" maxlength="255" placeholder="Caja 1" /></FormField>
        <div class="flex items-end"><button type="submit" data-testid="crear-taquilla" class="btn-primary w-full px-4 py-2 text-sm" :disabled="!nueva.teatro_id || !nueva.nombre.trim()">Agregar taquilla</button></div>
      </form>
      <Esqueleto v-if="cargando" texto="Cargando…" class="text-sm text-ink-muted" />
      <p v-else-if="!taquillas.length" class="text-sm text-ink-muted">Aún no tienes taquillas.</p>
      <ul v-else class="grid gap-3 sm:grid-cols-2">
        <li v-for="t in taquillas" :key="t.id" data-testid="taquilla" class="flex items-center justify-between gap-3 rounded-xl border border-line p-4">
          <span class="flex items-center gap-2 text-sm"><Store class="size-5 text-brand-text" aria-hidden="true" /><span><span class="block font-semibold text-ink">{{ t.nombre }}</span><span class="text-xs text-ink-muted">{{ t.teatro?.nombre }} · {{ t.activa ? 'Activa' : 'Inactiva' }}</span></span></span>
          <button type="button" class="btn-ghost px-2 py-1 text-xs" :aria-label="`${t.activa ? 'Desactivar' : 'Activar'} ${t.nombre}`" @click="alternar(t)"><Power class="size-4" aria-hidden="true" /></button>
        </li>
      </ul>
    </section>

    <PersonalPanel titulo="Cajeros" url="/api/organizador/cajeros" tipo="cajero" :taquillas="taquillas" />
  </div>
</template>
