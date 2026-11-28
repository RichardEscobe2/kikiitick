<script setup>
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { computed, onMounted, reactive, ref } from 'vue';
import { KeyRound, Power, Trash2, UserPlus } from 'lucide-vue-next';
import ConfirmModal from '../ui/ConfirmModal.vue';
import FormField from '../ui/FormField.vue';
import { useApi } from '../../composables/useApi';
import { PATRON_NOMBRE, onKeydownNombre, sanearNombre } from '../../composables/useSaneoFormulario';

/**
 * Alta, baja y claves del personal del organizador. Sirve a dos roles con la misma forma:
 *  - cajeros (`vendedor`): se asignan a una taquilla y se eliminan;
 *  - personal de puerta (`acceso`): se activan o desactivan.
 */
const props = defineProps({
  titulo: { type: String, required: true },
  /** p. ej. /api/organizador/cajeros */
  url: { type: String, required: true },
  tipo: { type: String, required: true, validator: (v) => ['cajero', 'acceso'].includes(v) },
  taquillas: { type: Array, default: () => [] },
});

const api = useApi();
const lista = ref([]);
const cargando = ref(true);
const error = ref('');
const errores = ref({});
const f = reactive({ nombre: '', correo: '', taquilla_id: '' });
const guardando = ref(false);
const claveNueva = ref(null); // { correo, password } — se muestra una sola vez
const aEliminar = ref(null);

const esCajero = computed(() => props.tipo === 'cajero');
const activo = (p) => (esCajero.value ? true : p.activo);

const cargar = async () => {
  try { lista.value = await api.get(props.url, { silencioso: true }); } catch (e) { error.value = e.message; } finally { cargando.value = false; }
};
const crear = async () => {
  error.value = '';
  errores.value = {};
  if (!PATRON_NOMBRE.test(f.nombre.trim())) { errores.value = { nombre: ['Solo letras y espacios (sin números ni símbolos).'] }; return; }
  guardando.value = true;
  try {
    const cuerpo = { nombre: f.nombre.trim(), correo: f.correo.trim() };
    if (esCajero.value && f.taquilla_id) cuerpo.taquilla_id = Number(f.taquilla_id);
    const r = await api.post(props.url, cuerpo, { silencioso: true });
    claveNueva.value = { correo: r.correo, password: r.password_inicial };
    Object.assign(f, { nombre: '', correo: '', taquilla_id: '' });
    await cargar();
  } catch (e) { error.value = e.message; errores.value = e.errores ?? {}; } finally { guardando.value = false; }
};
const restablecer = async (p) => {
  error.value = '';
  try {
    const r = await api.put(`${props.url}/${p.id}/contrasena`, {}, { silencioso: true });
    claveNueva.value = { correo: r.correo, password: r.password_inicial };
  } catch (e) { error.value = e.message; }
};
const alternar = async (p) => {
  try { await api.put(`${props.url}/${p.id}`, { activo: !p.activo }, { silencioso: true }); await cargar(); } catch (e) { error.value = e.message; }
};
const cambiarTaquilla = async (p, id) => {
  try { await api.put(`${props.url}/${p.id}`, { taquilla_id: id ? Number(id) : null }, { silencioso: true }); await cargar(); } catch (e) { error.value = e.message; }
};
const eliminar = async () => {
  try { await api.del(`${props.url}/${aEliminar.value.id}`, { silencioso: true }); await cargar(); } catch (e) { error.value = e.message; } finally { aEliminar.value = null; }
};

onMounted(cargar);
</script>

<template>
  <section class="card space-y-5 p-6" :aria-label="titulo">
    <h2 class="font-bold text-ink">{{ titulo }}</h2>

    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>
    <div v-if="claveNueva" data-testid="clave" role="status" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
      Contraseña temporal de <strong>{{ claveNueva.correo }}</strong>: <code class="font-mono font-bold">{{ claveNueva.password }}</code>. Cópiala ahora: no se vuelve a mostrar.
      <button type="button" class="ml-2 underline" @click="claveNueva = null">Cerrar</button>
    </div>

    <form class="grid gap-3 sm:grid-cols-4" novalidate @submit.prevent="crear">
      <FormField v-slot="{ id }" label="Nombre" requerido :error="errores.nombre?.[0]"><input :id="id" v-model="f.nombre" class="field" maxlength="255" @keydown="onKeydownNombre" @input="f.nombre = sanearNombre(f.nombre)" /></FormField>
      <FormField v-slot="{ id }" label="Correo" requerido :error="errores.correo?.[0]"><input :id="id" v-model="f.correo" type="email" class="field" maxlength="255" autocomplete="off" /></FormField>
      <FormField v-if="esCajero" v-slot="{ id }" label="Taquilla" ayuda="Opcional."><select :id="id" v-model="f.taquilla_id" class="field"><option value="">Sin asignar</option><option v-for="t in taquillas" :key="t.id" :value="t.id">{{ t.nombre }}</option></select></FormField>
      <div class="flex items-end"><button type="submit" data-testid="crear" class="btn-primary w-full px-4 py-2 text-sm" :disabled="guardando || !f.nombre || !f.correo"><UserPlus class="size-4" aria-hidden="true" /> Agregar</button></div>
    </form>

    <Esqueleto v-if="cargando" texto="Cargando…" class="text-sm text-ink-muted" />
    <p v-else-if="!lista.length" class="text-sm text-ink-muted">Aún no hay personas registradas.</p>
    <ul v-else class="divide-y divide-line/50">
      <li v-for="p in lista" :key="p.id" data-testid="persona" class="flex flex-wrap items-center justify-between gap-3 py-3">
        <div class="min-w-0"><p class="font-semibold text-ink" :class="activo(p) ? '' : 'line-through opacity-70'">{{ p.nombre }}</p><p class="text-xs text-ink-muted">{{ p.correo }}<template v-if="!esCajero && !p.activo"> · desactivado</template></p></div>
        <div class="flex flex-wrap items-center gap-2">
          <select v-if="esCajero" class="field w-40 py-1.5" :aria-label="`Taquilla de ${p.nombre}`" :value="p.taquilla_id ?? ''" @change="cambiarTaquilla(p, $event.target.value)"><option value="">Sin asignar</option><option v-for="t in taquillas" :key="t.id" :value="t.id">{{ t.nombre }}</option></select>
          <button type="button" class="btn-ghost px-2 py-1" :aria-label="`Restablecer contraseña de ${p.nombre}`" @click="restablecer(p)"><KeyRound class="size-4" aria-hidden="true" /></button>
          <button v-if="!esCajero" type="button" class="btn-ghost px-2 py-1 text-xs" @click="alternar(p)"><Power class="size-4" aria-hidden="true" /> {{ p.activo ? 'Desactivar' : 'Activar' }}</button>
          <button v-else type="button" class="btn-ghost px-2 py-1" :aria-label="`Eliminar a ${p.nombre}`" @click="aEliminar = p"><Trash2 class="size-4" aria-hidden="true" /></button>
        </div>
      </li>
    </ul>

    <ConfirmModal :model-value="!!aEliminar" titulo="¿Eliminar cajero?" :mensaje="`${aEliminar?.nombre} ya no podrá iniciar sesión.`" confirmar="Eliminar" tono="danger" @update:model-value="(v) => { if (!v) aEliminar = null; }" @confirm="eliminar" />
  </section>
</template>
