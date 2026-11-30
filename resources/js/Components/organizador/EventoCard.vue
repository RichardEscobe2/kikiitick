<script setup>
import { ZONA } from '../../utils/zona';
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { Ban, BarChart3, CircleCheck, MapPin, Pencil, Settings2, Trash2 } from 'lucide-vue-next';
import StatusBadge from '../ui/StatusBadge.vue';
import FilaCompacta from '../movil/FilaCompacta.vue';
import HojaAcciones from '../movil/HojaAcciones.vue';
import EventoMosaico from './EventoMosaico.vue';
import { useEsMovil } from '../../composables/useDispositivo';

/** Un evento en la lista del organizador: fila (`vista="lista"`) o tarjeta vertical con portada (`vista="cuadricula"`). */
const props = defineProps({
  evento: { type: Object, required: true },
  vista: { type: String, default: 'lista', validator: (v) => ['lista', 'cuadricula'].includes(v) },
});
const emit = defineEmits(['eliminar', 'finalizar', 'cancelar']);

const fecha = (f) => new Date(f).toLocaleString('es-MX', { timeZone: ZONA, dateStyle: 'medium', timeStyle: 'short' });
// RN-14: con butacas reservadas o vendidas no se elimina (y el servidor lo vuelve a verificar).
const bloqueado = (e) => (e.resumen?.butacas_comprometidas ?? 0) > 0;
const editable = (e) => !['finalizado', 'cancelado'].includes(e.estatus);
// Se cancela lo que está a la venta, o lo que ya vendió y aún no ocurre (el servidor decide al final).
const cancelable = (e) => e.estatus === 'activo' || (e.estatus !== 'cancelado' && bloqueado(e) && new Date(e.fecha_hora) > new Date());

// Móvil: fila compacta; las mismas acciones (y las mismas reglas) viven en la hoja inferior.
const esMovil = useEsMovil();
const router = esMovil.value ? useRouter() : null;
const hoja = ref(false);
const acciones = computed(() => {
  const e = props.evento;

  return [
    ...(e.estatus === 'borrador' ? [{ id: 'configurar', etiqueta: 'Configurar zonas y tarifas', icono: Settings2 }] : []),
    ...(editable(e) ? [{ id: 'editar', etiqueta: 'Editar evento', icono: Pencil }] : []),
    { id: 'ventas', etiqueta: 'Ver ventas', icono: BarChart3 },
    ...(e.estatus === 'activo' ? [{ id: 'finalizar', etiqueta: 'Finalizar venta', icono: CircleCheck }] : []),
    ...(cancelable(e) ? [{ id: 'cancelar', etiqueta: 'Cancelar evento', icono: Ban, peligro: true }] : []),
    { id: 'eliminar', etiqueta: 'Eliminar evento', icono: Trash2, peligro: true, deshabilitada: bloqueado(e), nota: bloqueado(e) ? `${e.resumen.butacas_comprometidas} butacas reservadas o vendidas` : '' },
  ];
});
const elegir = (id) => {
  const e = props.evento;
  if (['eliminar', 'finalizar', 'cancelar'].includes(id)) { emit(id, e); return; }
  router.push({ name: { configurar: 'EventoZonas', editar: 'EventoEditar', ventas: 'OrganizadorVentasEvento' }[id], params: { id: e.id } });
};
</script>

<template>
  <li v-if="esMovil" data-testid="evento" :data-vista="vista === 'cuadricula' ? 'cuadricula' : 'movil'" class="card min-w-0 overflow-hidden">
    <EventoMosaico v-if="vista === 'cuadricula'" :evento="evento" @abrir="hoja = true" />
    <FilaCompacta v-else :titulo="evento.titulo" :subtitulo="`${fecha(evento.fecha_hora)} · ${evento.resumen.butacas} butacas`" :imagen="evento.imagen_url" menu pulsable @abrir="hoja = true" @menu="hoja = true">
      <template #insignias>
        <StatusBadge dominio="evento" :valor="evento.estatus" />
        <span v-if="evento.resumen.butacas_sin_zona" class="badge-warn">{{ evento.resumen.butacas_sin_zona }} sin zona</span>
        <span v-if="bloqueado(evento)" data-testid="bloqueo" class="badge-neutral">{{ evento.resumen.butacas_comprometidas }} comprometidas</span>
      </template>
    </FilaCompacta>
    <HojaAcciones v-model="hoja" :titulo="evento.titulo" :subtitulo="evento.teatro?.nombre" :acciones="acciones" @elegir="elegir" />
  </li>
  <li v-else data-testid="evento" :data-vista="vista" :class="['card min-w-0', vista === 'lista' ? 'flex flex-wrap items-center justify-between gap-4 p-5' : 'flex flex-col overflow-hidden']">
    <img v-if="vista === 'cuadricula'" :src="evento.imagen_url" :alt="`Portada de ${evento.titulo}`" loading="lazy" class="h-36 w-full bg-surface-low object-cover" />
    <div :class="['min-w-0', vista === 'cuadricula' ? 'flex-1 space-y-1 p-4' : '']">
      <p class="flex flex-wrap items-center gap-2 font-bold text-ink"><span class="min-w-0 break-words">{{ evento.titulo }}</span> <StatusBadge dominio="evento" :valor="evento.estatus" /></p>
      <p class="flex items-center gap-1 text-xs text-ink-muted"><MapPin class="size-3.5 shrink-0" aria-hidden="true" /> {{ evento.teatro?.nombre }}</p>
      <p class="text-xs text-ink-muted">{{ fecha(evento.fecha_hora) }} · {{ evento.resumen.zonas }} zona(s) · {{ evento.resumen.butacas }} butacas<template v-if="evento.resumen.butacas_sin_zona"> ({{ evento.resumen.butacas_sin_zona }} sin zona)</template></p>
      <p v-if="bloqueado(evento)" data-testid="bloqueo" class="text-xs font-semibold text-amber-700 dark:text-amber-300">{{ evento.resumen.butacas_comprometidas }} butacas reservadas o vendidas: no se puede eliminar.</p>
    </div>
    <div :class="['flex flex-wrap gap-2', vista === 'cuadricula' ? 'border-t border-line p-3' : '']">
      <router-link v-if="evento.estatus === 'borrador'" :to="{ name: 'EventoZonas', params: { id: evento.id } }" class="btn-ghost px-3 py-1.5 text-xs"><Settings2 class="size-4" aria-hidden="true" /> Configurar</router-link>
      <router-link v-if="editable(evento)" :to="{ name: 'EventoEditar', params: { id: evento.id } }" class="btn-ghost px-3 py-1.5 text-xs" :aria-label="`Editar ${evento.titulo}`"><Pencil class="size-4" aria-hidden="true" /> Editar</router-link>
      <router-link :to="{ name: 'OrganizadorVentasEvento', params: { id: evento.id } }" class="btn-ghost px-3 py-1.5 text-xs"><BarChart3 class="size-4" aria-hidden="true" /> Ventas</router-link>
      <button v-if="evento.estatus === 'activo'" type="button" class="btn-ghost px-3 py-1.5 text-xs" @click="emit('finalizar', evento)">Finalizar</button>
      <button v-if="cancelable(evento)" type="button" data-testid="cancelar-evento" class="btn-ghost px-3 py-1.5 text-xs text-danger dark:text-rose-300" :aria-label="`Cancelar ${evento.titulo}`" @click="emit('cancelar', evento)"><Ban class="size-4" aria-hidden="true" /> Cancelar</button>
      <button type="button" class="btn-ghost px-3 py-1.5 text-xs" :disabled="bloqueado(evento)" :aria-label="`Eliminar ${evento.titulo}`" @click="emit('eliminar', evento)"><Trash2 class="size-4" aria-hidden="true" /></button>
    </div>
  </li>
</template>
