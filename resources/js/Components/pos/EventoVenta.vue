<script setup>
import { ZONA } from '../../utils/zona';
import { computed } from 'vue';
import { Ticket } from 'lucide-vue-next';
import MoneyText from '../ui/MoneyText.vue';

/** Un evento por vender: fila (`lista`) o mosaico (`cuadricula`). */
const props = defineProps({
  evento: { type: Object, required: true },
  vista: { type: String, default: 'lista' },
});
defineEmits(['vender']);

const fechaLarga = computed(() => new Date(props.evento.fecha_hora).toLocaleString('es-MX', { timeZone: ZONA, dateStyle: 'medium', timeStyle: 'short' }));
const fechaCorta = computed(() => new Date(props.evento.fecha_hora).toLocaleString('es-MX', { timeZone: ZONA, day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).replace(/\./g, '').replace(/ de /g, ' '));
const disponibilidad = computed(() => {
  const n = Number(props.evento.disponibles);
  if (n <= 0) return { texto: 'Agotado', clase: 'badge-danger' };

  return { texto: `${n} ${n === 1 ? 'libre' : 'libres'}`, clase: n <= 10 ? 'badge-warn' : 'badge-ok' };
});
// Sin portada, la cabecera toma el color de su categoría.
const COLORES = { concierto: 'from-indigo-500 to-violet-600', teatro: 'from-rose-500 to-fuchsia-600', deportes: 'from-emerald-500 to-teal-600', conferencia: 'from-sky-500 to-blue-600', 'stand up': 'from-amber-500 to-orange-600', standup: 'from-amber-500 to-orange-600', festival: 'from-fuchsia-500 to-purple-600' };
const color = computed(() => COLORES[String(props.evento.categoria ?? '').toLowerCase()] ?? 'from-slate-500 to-slate-700');
</script>

<template>
  <li v-if="vista === 'lista'" data-testid="evento" data-vista="lista" class="card flex min-w-0 items-center justify-between gap-3 p-4">
    <div class="min-w-0">
      <p class="truncate font-bold text-ink">{{ evento.titulo }}</p>
      <p class="text-xs text-ink-muted">{{ fechaLarga }} · {{ evento.disponibles }} disponibles<template v-if="evento.precio_desde !== null"> · desde <MoneyText :valor="evento.precio_desde" :mostrar-moneda="false" /></template></p>
    </div>
    <button type="button" class="btn-primary min-h-11 shrink-0 px-4 py-3 text-sm" :aria-label="`Vender boletos de ${evento.titulo}`" @click="$emit('vender')">Vender</button>
  </li>

  <li v-else data-testid="evento" data-vista="cuadricula" class="card flex min-w-0 flex-col overflow-hidden">
    <div class="relative h-20 shrink-0 bg-gradient-to-br escritorio:h-28" :class="color" data-testid="portada">
      <img v-if="evento.imagen_url" :src="evento.imagen_url" alt="" loading="lazy" class="absolute inset-0 size-full object-cover" @error="$event.target.style.display = 'none'" />
      <span v-else class="absolute inset-0 flex items-center justify-center text-white/80" aria-hidden="true"><Ticket class="size-7" /></span>
      <span class="absolute left-2 top-2" :class="disponibilidad.clase" data-testid="disponibilidad">{{ disponibilidad.texto }}</span>
    </div>
    <div class="flex min-w-0 flex-1 flex-col gap-1 p-2.5">
      <p class="tabular text-[11px] font-bold uppercase text-brand-text">{{ fechaCorta }}</p>
      <p class="line-clamp-2 text-sm font-bold leading-snug text-ink" :title="evento.titulo">{{ evento.titulo }}</p>
      <p class="tabular mt-auto pt-1 text-sm font-extrabold text-ink" data-testid="precio">
        <template v-if="evento.precio_desde !== null"><span class="text-[10px] font-semibold uppercase text-ink-muted">Desde </span><MoneyText :valor="evento.precio_desde" :mostrar-moneda="false" /></template>
        <span v-else class="text-xs font-normal italic text-ink-muted">Sin precio</span>
      </p>
      <button type="button" class="btn-primary mt-1 min-h-11 w-full text-sm" :aria-label="`Vender boletos de ${evento.titulo}`" @click="$emit('vender')">Vender</button>
    </div>
  </li>
</template>
