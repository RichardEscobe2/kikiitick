<template>
  <!-- Móvil: tarjeta compacta; toda ella lleva al mapa de asientos. -->
  <router-link v-if="esMovil" :to="{ name: 'EventoLanding', params: { id: evento?.id } }" data-testid="tarjeta-evento" class="card flex gap-3 p-3" @touchstart.passive="precargar('evento')">
    <img :src="evento?.imagen_url" :alt="evento?.titulo" class="size-24 shrink-0 rounded-xl bg-brand-soft object-cover" loading="lazy" @error="e => e.target.src = imagenFallback" />
    <span class="flex min-w-0 flex-1 flex-col">
      <span v-if="fechaCorta" class="text-[11px] font-bold uppercase text-brand-text">{{ fechaCorta.dia }} {{ fechaCorta.mes }}</span>
      <span class="line-clamp-2 text-sm font-bold leading-snug text-ink">{{ evento?.titulo }}</span>
      <span class="truncate text-xs text-ink-muted">{{ lugar }}</span>
      <span class="mt-auto flex items-end justify-between gap-2 pt-1">
        <span v-if="evento?.precio_desde" class="text-sm font-extrabold text-ink"><span class="text-[10px] font-semibold uppercase text-ink-muted">Desde </span>{{ formatMxn(evento.precio_desde, { sinCentavos: true }) }}</span>
        <span v-else class="text-xs italic text-ink-muted">Precio por confirmar</span>
        <span :class="estadoBadge.clase">{{ estadoBadge.texto }}</span>
      </span>
    </span>
  </router-link>
  <div
    v-else
    class="group card-hover overflow-hidden flex flex-col h-full cursor-pointer"
    @pointerenter="precargar('evento')"
    @click="irAlEvento"
  >
    <!-- IMAGEN + BADGE DE CATEGORÍA -->
    <div class="relative overflow-hidden bg-brand-soft">
      <img
        :src="evento?.imagen_url"
        :alt="evento?.titulo"
        class="w-full aspect-[16/10] object-cover group-hover:scale-105 transition-transform duration-500"
        @error="e => e.target.src = imagenFallback"
        loading="lazy"
      />
      <span
        v-if="evento?.categoria"
        class="absolute top-3 left-3 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-white bg-black/60 backdrop-blur-sm rounded-full"
      >
        {{ evento.categoria }}
      </span>
      <span v-if="fechaCorta" class="absolute top-3 right-3 px-2.5 py-1.5 text-center leading-none bg-surface rounded-xl shadow-card">
        <span class="block text-[9px] font-bold uppercase text-brand-text">{{ fechaCorta.mes }}</span>
        <span class="block text-base font-black text-ink">{{ fechaCorta.dia }}</span>
      </span>
      <span :class="[estadoBadge.clase, 'absolute bottom-3 left-3']">{{ estadoBadge.texto }}</span>
    </div>

    <!-- CONTENIDO -->
    <div class="p-4 sm:p-5 flex flex-col flex-1">
      <h3 class="text-base sm:text-lg font-bold text-ink line-clamp-1">{{ evento?.titulo }}</h3>

      <p v-if="evento?.subtitulo" class="mt-0.5 text-xs sm:text-sm text-ink-muted line-clamp-1">{{ evento.subtitulo }}</p>

      <p class="flex items-center gap-1 text-xs sm:text-sm text-ink-muted mt-1.5">
        <MapPin class="size-3.5 shrink-0" aria-hidden="true" />
        <span class="truncate">{{ lugar }}</span>
      </p>

      <div class="mt-auto pt-4 flex items-center justify-between gap-3">
        <div v-if="evento?.precio_desde" class="leading-tight">
          <p class="text-[10px] font-semibold text-ink-muted uppercase tracking-wide">Desde</p>
          <p class="text-lg font-extrabold text-ink">{{ formatMxn(evento.precio_desde, { sinCentavos: true }) }} <span class="text-[10px] font-bold text-ink-muted">MXN</span></p>
        </div>
        <p v-else class="text-xs text-ink-muted italic">Precio por confirmar</p>

        <button
          @click.stop="irAlEvento"
          type="button"
          class="btn-primary px-4 py-2 text-xs shrink-0"
        >
          Ver boletos
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { MapPin } from 'lucide-vue-next';
import { formatFechaCorta, formatMxn } from '../utils/format';
import { useEsMovil } from '../composables/useDispositivo';
import { precargar } from '../utils/precarga';

const props = defineProps({
  evento: Object
});

const router = useRouter();
const esMovil = useEsMovil();

// data: URI en vez de una URL externa (placeholder.com) — no depende de que un
// tercero siga en línea para que la tarjeta se vea bien ante una imagen rota.
const imagenFallback = 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(
  '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="200" viewBox="0 0 400 200"><rect width="400" height="200" fill="#e0e7ff"/><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" fill="#6366f1" font-family="sans-serif" font-size="18" font-weight="bold">KikiiTick</text></svg>'
);

const fechaCorta = computed(() => formatFechaCorta(props.evento?.fecha_hora));
const lugar = computed(() => [props.evento?.teatro_nombre, props.evento?.teatro_ciudad].filter(Boolean).join(', '));

// Insignia derivada de lo que entrega el API (aforo, fecha y precio): nada inventado.
const estadoBadge = computed(() => {
  const e = props.evento;
  const total = Number(e?.butacas_totales ?? 0);
  const libres = Number(e?.butacas_disponibles ?? 0);
  const f = e?.fecha_hora ? new Date(e.fecha_hora) : null;

  if (total > 0 && libres === 0) return { texto: 'Agotado', clase: 'badge bg-gray-900/80 text-white' };
  if (total > 0 && libres / total <= 0.1) return { texto: 'Últimos lugares', clase: 'badge bg-amber-400 text-amber-950' };
  if (f && f - Date.now() < 7 * 86400000 && f > Date.now()) return { texto: 'Esta semana', clase: 'badge bg-amber-400 text-amber-950' };
  if (!e?.precio_desde) return { texto: 'Próximamente', clase: 'badge bg-gray-900/70 text-white' };

  return { texto: 'Boletos disponibles', clase: 'badge bg-cta text-white' };
});

const irAlEvento = () => {
  if (props.evento && props.evento.id) {
    router.push({ name: 'EventoLanding', params: { id: props.evento.id } });
  }
};
</script>
