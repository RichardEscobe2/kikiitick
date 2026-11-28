<script setup>
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { onMounted, reactive, ref } from 'vue';
import { Power, Store, Wallet } from 'lucide-vue-next';
import PersonalPanel from '../../Components/organizador/PersonalPanel.vue';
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
const crear = async () => {
  error.value = '';
  errores.value = {};
  try {
    await api.post('/api/organizador/taquillas', { teatro_id: Number(nueva.teatro_id), nombre: nueva.nombre.trim() }, { silencioso: true });
    Object.assign(nueva, { nombre: '' });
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
  <div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3"><div><h1 class="titulo-pagina text-2xl font-black text-ink">Taquillas</h1><p class="titulo-pagina text-sm text-ink-muted">Cajas físicas de tus recintos y el personal que vende en ellas.</p></div><router-link :to="{ name: 'OrganizadorCorteCaja' }" data-testid="ir-corte" class="btn-secondary px-4 py-2 text-sm"><Wallet class="size-4" aria-hidden="true" /> Corte de caja</router-link></header>

    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>

    <section class="card space-y-4 p-6" aria-labelledby="t-cajas">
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
