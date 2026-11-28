<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { KeyRound, ShieldCheck, Trash2, UserCog } from 'lucide-vue-next';
import BentoGrid from '../../Components/ui/BentoGrid.vue';
import BentoKpiCard from '../../Components/ui/BentoKpiCard.vue';
import ConfirmModal from '../../Components/ui/ConfirmModal.vue';
import DataTable from '../../Components/ui/DataTable.vue';
import InputContrasena from '../../Components/ui/InputContrasena.vue';
import FormField from '../../Components/ui/FormField.vue';
import ModalBase from '../../Components/ui/ModalBase.vue';
import StatusBadge from '../../Components/ui/StatusBadge.vue';
import Buscador from '../../Components/movil/Buscador.vue';
import Chips from '../../Components/movil/Chips.vue';
import FilaCompacta from '../../Components/movil/FilaCompacta.vue';
import HojaAcciones from '../../Components/movil/HojaAcciones.vue';
import { useEsMovil } from '../../composables/useDispositivo';
import { ROLES_ETIQUETA } from '../../config/navConfig';
import { useApi } from '../../composables/useApi';
import { requisitosContrasena } from '../../composables/useSaneoFormulario';
import { useToast } from '../../composables/useToast';

const api = useApi();
const toast = useToast();

const COLUMNAS = [
  { key: 'nombre', label: 'Nombre' },
  { key: 'correo', label: 'Correo' },
  { key: 'rol', label: 'Rol' },
  { key: 'estatus_organizador', label: 'Organizador' },
  { key: 'acciones', label: 'Acciones', align: 'right' },
];

const resumen = ref(null);
const usuarios = ref([]);
const meta = ref(null);
const cargando = ref(true);
const error = ref('');
const filtros = reactive({ q: '', rol: '', estatus_organizador: '', page: 1 });

const modalRol = ref(null); // usuario
const nuevoRol = ref('');
const modalPass = ref(null);
const pass = ref('');
const errorModal = ref('');
const aEliminar = ref(null);
const eliminando = ref(false);

const kpis = computed(() => (resumen.value ? [
  ['Usuarios', resumen.value.total], ['Clientes', resumen.value.por_rol.cliente], ['Organizadores', resumen.value.por_rol.organizador],
  ['Personal de taquilla y puerta', resumen.value.por_rol.vendedor + resumen.value.por_rol.acceso], ['Recintos activos', resumen.value.recintos_activos],
] : []));

const cargar = async () => {
  cargando.value = true;
  error.value = '';
  try {
    const params = Object.fromEntries(['q', 'rol', 'estatus_organizador'].filter((k) => filtros[k] !== '').map((k) => [k, filtros[k]]));
    if (filtros.page > 1) params.page = filtros.page;
    const r = await api.get('/api/admin/usuarios', { params, silencioso: true });
    usuarios.value = r.data;
    meta.value = r.meta;
  } catch (e) {
    error.value = e.message;
  } finally {
    cargando.value = false;
  }
};
const cargarResumen = async () => { try { resumen.value = await api.get('/api/admin/usuarios/resumen', { silencioso: true }); } catch { /* las tarjetas quedan vacías */ } };
const filtrar = () => { filtros.page = 1; cargar(); };

// ── Móvil: búsqueda instantánea (el servidor filtra; se espera a que se deje de teclear), píldoras y hoja de acciones ──
const esMovil = useEsMovil();
let espera = 0;
watch(() => filtros.q, () => { if (!esMovil.value) return; clearTimeout(espera); espera = setTimeout(filtrar, 300); });
const chipsRol = [{ valor: '', etiqueta: 'Todos' }, ...Object.entries(ROLES_ETIQUETA).map(([valor, etiqueta]) => ({ valor, etiqueta }))];
const chipsOrganizador = [
  { valor: '', etiqueta: 'Cualquier solicitud' }, { valor: 'pendiente', etiqueta: 'Pendientes' }, { valor: 'aprobado', etiqueta: 'Aprobados' },
  { valor: 'rechazado', etiqueta: 'Rechazados' }, { valor: 'ninguno', etiqueta: 'Sin solicitud' },
];
const elegirChip = (campo, valor) => { filtros[campo] = valor; filtrar(); };
const limpiarFiltros = () => { Object.assign(filtros, { q: '', rol: '', estatus_organizador: '' }); clearTimeout(espera); filtrar(); };
const seleccionado = ref(null);
const hojaAbierta = ref(false);
const acciones = [
  { id: 'rol', etiqueta: 'Cambiar rol', icono: UserCog },
  { id: 'contrasena', etiqueta: 'Restablecer contraseña', icono: KeyRound },
  { id: 'eliminar', etiqueta: 'Eliminar usuario', icono: Trash2, peligro: true },
];
const elegirAccion = (id) => {
  const u = seleccionado.value;
  if (id === 'rol') abrirRol(u);
  else if (id === 'contrasena') abrirPass(u);
  else aEliminar.value = u;
};

const abrirRol = (u) => { modalRol.value = u; nuevoRol.value = u.rol; errorModal.value = ''; };
const guardarRol = async () => {
  try {
    await api.put(`/api/admin/usuarios/${modalRol.value.id}/rol`, { rol: nuevoRol.value }, { silencioso: true });
    toast.exito('Rol actualizado.');
    modalRol.value = null;
    await Promise.all([cargar(), cargarResumen()]);
  } catch (e) { errorModal.value = e.message; }
};
const abrirPass = (u) => { modalPass.value = u; pass.value = ''; errorModal.value = ''; };
const guardarPass = async () => {
  if (!requisitosContrasena(pass.value).every((r) => r.cumplido)) { errorModal.value = 'Mínimo 8 caracteres, con mayúscula, minúscula, número y un carácter especial.'; return; }
  try {
    await api.put(`/api/admin/usuarios/${modalPass.value.id}/contrasena`, { contrasena: pass.value }, { silencioso: true });
    toast.exito('Contraseña restablecida.');
    modalPass.value = null;
  } catch (e) { errorModal.value = e.message; }
};
const eliminar = async () => {
  eliminando.value = true;
  try {
    await api.del(`/api/admin/usuarios/${aEliminar.value.id}`, { silencioso: true });
    toast.exito('Usuario eliminado.');
    aEliminar.value = null;
    await Promise.all([cargar(), cargarResumen()]);
  } catch (e) {
    toast.error(e.message);
    aEliminar.value = null;
  } finally { eliminando.value = false; }
};

onMounted(() => { cargar(); cargarResumen(); });
</script>

<template>
  <div class="space-y-6">
    <header>
      <h1 class="titulo-pagina text-2xl font-black text-ink">Usuarios</h1>
      <p class="titulo-pagina text-sm text-ink-muted">Roles, accesos y contraseñas de la plataforma.</p>
    </header>

    <BentoGrid v-if="resumen && !esMovil">
      <BentoKpiCard v-for="[etiqueta, valor] in kpis" :key="etiqueta" :etiqueta="etiqueta" :valor="valor" />
    </BentoGrid>

    <div v-if="esMovil" class="space-y-3">
      <Buscador v-model="filtros.q" etiqueta="Buscar por nombre o correo" />
      <Chips :model-value="filtros.rol" :opciones="chipsRol" etiqueta="Rol" @update:model-value="(v) => elegirChip('rol', v)" />
      <Chips :model-value="filtros.estatus_organizador" :opciones="chipsOrganizador" etiqueta="Solicitud de organizador" @update:model-value="(v) => elegirChip('estatus_organizador', v)" />
      <p v-if="meta" class="text-xs font-semibold text-ink-muted" role="status">{{ meta.total }} {{ meta.total === 1 ? 'usuario' : 'usuarios' }}</p>
    </div>

    <form v-else class="card flex flex-wrap items-end gap-3 p-4" role="search" @submit.prevent="filtrar">
      <div class="min-w-48 flex-1"><label for="f-q" class="mb-1 block text-xs font-semibold text-ink">Buscar</label><input id="f-q" v-model="filtros.q" class="field" maxlength="100" placeholder="Nombre o correo" /></div>
      <div><label for="f-rol" class="mb-1 block text-xs font-semibold text-ink">Rol</label>
        <select id="f-rol" v-model="filtros.rol" class="field" @change="filtrar"><option value="">Todos</option><option v-for="(l, v) in ROLES_ETIQUETA" :key="v" :value="v">{{ l }}</option></select></div>
      <div><label for="f-org" class="mb-1 block text-xs font-semibold text-ink">Organizador</label>
        <select id="f-org" v-model="filtros.estatus_organizador" class="field" @change="filtrar"><option value="">Todos</option><option value="ninguno">Sin solicitud</option><option value="pendiente">Pendiente</option><option value="aprobado">Aprobado</option><option value="rechazado">Rechazado</option></select></div>
      <button type="submit" class="btn-primary px-4 py-2 text-sm">Buscar</button>
    </form>

    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>

    <DataTable titulo="Usuarios" :columnas="COLUMNAS" :filas="usuarios" :cargando="cargando" :meta="meta" vacio-titulo="No hay usuarios con esos filtros" @pagina="(p) => { filtros.page = p; cargar(); }">
      <template #fila-movil="{ fila }">
        <FilaCompacta :titulo="fila.nombre" :subtitulo="fila.correo" :menu="!fila.protegido" @menu="seleccionado = fila; hojaAbierta = true">
          <template #insignias>
            <span class="badge-brand">{{ ROLES_ETIQUETA[fila.rol] ?? fila.rol }}</span>
            <StatusBadge v-if="fila.estatus_organizador && fila.estatus_organizador !== 'ninguno'" dominio="organizador" :valor="fila.estatus_organizador" />
            <span v-if="fila.protegido" data-testid="cuenta-protegida" class="badge-neutral"><ShieldCheck class="size-3.5" aria-hidden="true" /> Protegida</span>
          </template>
        </FilaCompacta>
      </template>
      <template #vacio-acciones><button type="button" class="btn-primary min-h-11 px-5 text-sm" @click="limpiarFiltros">Limpiar filtros</button></template>
      <template #celda-rol="{ fila }">{{ ROLES_ETIQUETA[fila.rol] ?? fila.rol }}</template>
      <template #celda-estatus_organizador="{ fila }"><StatusBadge dominio="organizador" :valor="fila.estatus_organizador" /></template>
      <template #celda-acciones="{ fila }">
        <!-- RN-23: una cuenta administradora no se degrada, no se elimina y no se le restablece la contraseña; el servidor lo decide (`protegido`). -->
        <span v-if="fila.protegido" data-testid="cuenta-protegida" class="badge-neutral" :aria-label="`${fila.nombre} es una cuenta de administrador protegida: no se puede degradar, eliminar ni restablecer su contraseña desde aquí`" title="Cuenta protegida"><ShieldCheck class="size-3.5" aria-hidden="true" /> Cuenta protegida</span>
        <span v-else class="inline-flex gap-1">
          <button type="button" class="btn-ghost px-2 py-1" :aria-label="`Cambiar rol de ${fila.nombre}`" @click="abrirRol(fila)"><UserCog class="size-4" aria-hidden="true" /></button>
          <button type="button" class="btn-ghost px-2 py-1" :aria-label="`Restablecer contraseña de ${fila.nombre}`" @click="abrirPass(fila)"><KeyRound class="size-4" aria-hidden="true" /></button>
          <button type="button" class="btn-ghost px-2 py-1" :aria-label="`Eliminar a ${fila.nombre}`" @click="aEliminar = fila"><Trash2 class="size-4" aria-hidden="true" /></button>
        </span>
      </template>
    </DataTable>

    <HojaAcciones v-if="esMovil" :model-value="hojaAbierta" :titulo="seleccionado?.nombre ?? ''" :subtitulo="seleccionado?.correo" :acciones="acciones" @update:model-value="(v) => { hojaAbierta = v; }" @elegir="elegirAccion" />

    <ModalBase :model-value="!!modalRol" titulo="Cambiar rol" tamano="sm" @update:model-value="(v) => { if (!v) modalRol = null; }">
      <p v-if="errorModal" role="alert" class="mb-3 text-sm font-semibold text-danger dark:text-rose-300">{{ errorModal }}</p>
      <FormField v-slot="{ id }" :label="`Rol de ${modalRol?.nombre}`"><select :id="id" v-model="nuevoRol" class="field"><option v-for="(l, v) in ROLES_ETIQUETA" :key="v" :value="v">{{ l }}</option></select></FormField>
      <template #footer><button type="button" class="btn-ghost px-4 py-2 text-sm" @click="modalRol = null">Cancelar</button><button type="button" data-testid="guardar-rol" class="btn-primary px-4 py-2 text-sm" @click="guardarRol">Guardar</button></template>
    </ModalBase>

    <ModalBase :model-value="!!modalPass" titulo="Restablecer contraseña" tamano="sm" @update:model-value="(v) => { if (!v) modalPass = null; }">
      <p v-if="errorModal" role="alert" class="mb-3 text-sm font-semibold text-danger dark:text-rose-300">{{ errorModal }}</p>
      <FormField v-slot="{ id }" :label="`Nueva contraseña para ${modalPass?.nombre}`" ayuda="Mínimo 8 caracteres, una mayúscula, un número y un carácter especial."><InputContrasena :id="id" v-model="pass" autocomplete="new-password" /></FormField>
      <template #footer><button type="button" class="btn-ghost px-4 py-2 text-sm" @click="modalPass = null">Cancelar</button><button type="button" data-testid="guardar-pass" class="btn-primary px-4 py-2 text-sm" @click="guardarPass">Restablecer</button></template>
    </ModalBase>

    <ConfirmModal :model-value="!!aEliminar" titulo="¿Eliminar usuario?" :mensaje="`Se eliminará la cuenta de ${aEliminar?.nombre}. Esta acción no se puede deshacer.`" confirmar="Eliminar" tono="danger" :cargando="eliminando" @update:model-value="(v) => { if (!v) aEliminar = null; }" @confirm="eliminar" />
  </div>
</template>
