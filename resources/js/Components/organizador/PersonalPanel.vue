<script setup>
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { Check, KeyRound, Power, Store, Trash2, UserPlus } from 'lucide-vue-next';
import BotonFlotante from '../movil/BotonFlotante.vue';
import FilaCompacta from '../movil/FilaCompacta.vue';
import HojaAcciones from '../movil/HojaAcciones.vue';
import BotonCopiar from '../ui/BotonCopiar.vue';
import EmptyState from '../ui/EmptyState.vue';
import ModalBase from '../ui/ModalBase.vue';
import ConfirmModal from '../ui/ConfirmModal.vue';
import FormField from '../ui/FormField.vue';
import { useApi } from '../../composables/useApi';
import { useEsMovil } from '../../composables/useDispositivo';
import { PATRON_NOMBRE, onKeydownNombre, sanearNombre } from '../../composables/useSaneoFormulario';

/**
 * Alta, baja y claves del personal del organizador. Sirve a dos roles con la misma forma:
 *  - cajeros (`vendedor`): se asignan a una taquilla y se eliminan;
 *  - personal de puerta (`acceso`): se activan o desactivan.
 */
const emit = defineEmits(['lista']);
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

// Móvil (solo cajeros): lista limpia; el alta y las acciones viven en hojas inferiores.
const esMovil = useEsMovil();
const enHojas = computed(() => esMovil.value && esCajero.value);
const altaAbierta = ref(false);
const deSel = ref(null); // cajero del menú «⋯»
const asignando = ref(null);
const aRestablecer = ref(null);
const menuAbierto = ref(false);
const idForm = 'alta-cajero';
watch(lista, (v) => emit('lista', v));

const taquillaDe = (p) => props.taquillas.find((t) => t.id === p.taquilla_id)?.nombre ?? '';
const ACCIONES = [
  { id: 'asignar', etiqueta: 'Asignar o cambiar taquilla', icono: Store },
  { id: 'restablecer', etiqueta: 'Restablecer contraseña', icono: KeyRound },
  { id: 'eliminar', etiqueta: 'Eliminar cajero', icono: Trash2, peligro: true },
];
const abrirMenu = (p) => { deSel.value = p; menuAbierto.value = true; };
const abrirAlta = () => { error.value = ''; errores.value = {}; altaAbierta.value = true; };
const elegirAccion = (id) => {
  if (id === 'asignar') asignando.value = deSel.value;
  else if (id === 'restablecer') aRestablecer.value = deSel.value;
  else aEliminar.value = deSel.value;
};
const asignar = async (id) => { const p = asignando.value; asignando.value = null; await cambiarTaquilla(p, id); };
const confirmarRestablecer = async () => { const p = aRestablecer.value; aRestablecer.value = null; await restablecer(p); };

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
    altaAbierta.value = false;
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
  <section v-if="enHojas" class="space-y-3 pb-20" :aria-label="titulo">
    <p v-if="error && !altaAbierta" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>
    <div v-if="claveNueva" data-testid="clave" role="status" class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
      <p class="break-words">Contraseña temporal de <strong>{{ claveNueva.correo }}</strong>. Cópiala ahora: no se vuelve a mostrar.</p>
      <p class="mt-2 flex items-center justify-between gap-2"><code class="min-w-0 break-all font-mono text-base font-bold">{{ claveNueva.password }}</code><BotonCopiar :texto="claveNueva.password" etiqueta="contraseña temporal" class="min-h-11 shrink-0 px-3" /></p>
      <button type="button" class="mt-1 min-h-11 font-semibold underline" @click="claveNueva = null">Cerrar aviso</button>
    </div>

    <Esqueleto v-if="cargando" texto="Cargando…" class="text-sm text-ink-muted" />
    <div v-else-if="!lista.length" class="card"><EmptyState titulo="Aún no hay cajeros" descripcion="Agrega a la primera persona que venderá en tus taquillas." /></div>
    <ul v-else class="card divide-y divide-line/50 overflow-hidden">
      <li v-for="p in lista" :key="p.id" data-testid="persona">
        <FilaCompacta :titulo="p.nombre" :subtitulo="p.correo" menu pulsable @abrir="abrirMenu(p)" @menu="abrirMenu(p)">
          <template #insignias><span :class="taquillaDe(p) ? 'badge-ok' : 'badge-neutral'" data-testid="taquilla-asignada">{{ taquillaDe(p) || 'Sin taquilla' }}</span></template>
        </FilaCompacta>
      </li>
    </ul>

    <BotonFlotante etiqueta="Nuevo cajero" @click="abrirAlta" />

    <ModalBase v-model="altaAbierta" titulo="Nuevo cajero" tamano="sm">
      <form :id="idForm" class="space-y-4" novalidate @submit.prevent="crear">
        <p v-if="error" role="alert" class="text-sm font-semibold text-danger dark:text-rose-300">{{ error }}</p>
        <FormField v-slot="{ id }" label="Nombre" requerido :error="errores.nombre?.[0]"><input :id="id" v-model="f.nombre" class="field" maxlength="255" autocomplete="off" @keydown="onKeydownNombre" @input="f.nombre = sanearNombre(f.nombre)" /></FormField>
        <FormField v-slot="{ id }" label="Correo" requerido :error="errores.correo?.[0]"><input :id="id" v-model="f.correo" type="email" inputmode="email" class="field" maxlength="255" autocomplete="off" /></FormField>
        <FormField v-slot="{ id }" label="Taquilla" ayuda="Opcional."><select :id="id" v-model="f.taquilla_id" class="field"><option value="">Sin asignar</option><option v-for="t in taquillas" :key="t.id" :value="t.id">{{ t.nombre }}</option></select></FormField>
      </form>
      <template #footer><button type="submit" :form="idForm" data-testid="crear" class="btn-primary min-h-12 w-full text-sm" :disabled="guardando || !f.nombre || !f.correo">{{ guardando ? 'Guardando…' : 'Agregar cajero' }}</button></template>
    </ModalBase>

    <HojaAcciones v-model="menuAbierto" :titulo="deSel?.nombre ?? 'Cajero'" :subtitulo="deSel?.correo" :acciones="ACCIONES" @elegir="elegirAccion" />

    <ModalBase :model-value="!!asignando" titulo="Asignar taquilla" tamano="sm" @update:model-value="(v) => { if (!v) asignando = null; }">
      <ul role="radiogroup" :aria-label="`Taquilla de ${asignando?.nombre}`" class="divide-y divide-line/50">
        <li v-for="o in [{ id: null, nombre: 'Sin asignar' }, ...taquillas]" :key="o.id ?? 'sin'" role="none">
          <button type="button" role="radio" :data-taquilla="o.id ?? ''" :aria-checked="(asignando?.taquilla_id ?? null) === o.id" class="flex min-h-12 w-full cursor-pointer items-center gap-3 py-2 text-left text-sm" @click="asignar(o.id)">
            <span class="min-w-0 flex-1"><span class="block truncate font-semibold text-ink">{{ o.nombre }}</span><span v-if="o.teatro" class="block truncate text-xs text-ink-muted">{{ o.teatro.nombre }}{{ o.activa ? '' : ' · Inactiva' }}</span></span>
            <Check class="size-5 shrink-0 text-brand-text" :class="(asignando?.taquilla_id ?? null) === o.id ? '' : 'invisible'" aria-hidden="true" />
          </button>
        </li>
      </ul>
    </ModalBase>

    <ConfirmModal :model-value="!!aRestablecer" titulo="¿Restablecer contraseña?" :mensaje="`Se generará una contraseña temporal para ${aRestablecer?.nombre}; la actual dejará de funcionar.`" confirmar="Restablecer" @update:model-value="(v) => { if (!v) aRestablecer = null; }" @confirm="confirmarRestablecer" />
    <ConfirmModal :model-value="!!aEliminar" titulo="¿Eliminar cajero?" :mensaje="`${aEliminar?.nombre} ya no podrá iniciar sesión.`" confirmar="Eliminar" tono="danger" @update:model-value="(v) => { if (!v) aEliminar = null; }" @confirm="eliminar" />
  </section>

  <section v-else class="card space-y-5 p-6" :aria-label="titulo">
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
