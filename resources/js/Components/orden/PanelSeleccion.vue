<script setup>
import { Lock } from 'lucide-vue-next';

/** «Tu selección»: butacas elegidas, totales y reserva. En escritorio es el panel lateral; en móvil, la hoja inferior. */
defineProps({
  seleccionados: { type: Array, required: true },
  maxBoletos: { type: Number, required: true },
  subtotal: { type: Number, required: true },
  comisiones: { type: Number, required: true },
  total: { type: Number, required: true },
  mensaje: { type: String, default: '' },
  reservando: { type: Boolean, default: false },
  /** El panel lateral lleva su propio encabezado; la hoja ya tiene título. */
  conEncabezado: { type: Boolean, default: false },
});
const emit = defineEmits(['quitar', 'reservar']);
const formatearPrecio = (v) => { const n = Number(v); return isNaN(n) ? '0.00' : n.toFixed(2); };
</script>

<template>
  <div class="space-y-4">
    <div v-if="conEncabezado" class="flex items-center justify-between gap-2 pb-3 border-b border-line/50">
      <div>
        <h2 class="text-base font-bold text-ink">Tu Selección</h2>
        <p class="text-xs text-ink-muted">Máximo {{ maxBoletos }} boletos por persona</p>
      </div>
      <span class="badge-brand font-mono tabular-nums">{{ seleccionados.length }} / {{ maxBoletos }}</span>
    </div>

    <p v-if="mensaje" role="alert" class="p-3 bg-danger-soft border border-danger/30 text-danger dark:text-rose-300 text-xs rounded-lg">{{ mensaje }}</p>

    <div v-if="seleccionados.length === 0" class="py-8 text-center border border-dashed border-line rounded-xl">
      <p class="text-sm font-medium text-ink">Ningún asiento seleccionado</p>
      <p class="text-xs text-ink-muted mt-1 px-4">Haz clic en los asientos disponibles del mapa para agregarlos.</p>
    </div>
    <ul v-else class="divide-y divide-line/50 max-h-64 overflow-y-auto pr-1">
      <li v-for="s in seleccionados" :key="s.id" class="py-2.5 flex items-center justify-between gap-3">
        <div class="min-w-0">
          <p class="text-xs font-semibold text-ink truncate">{{ s.nombre_zona }} · Asiento <span class="font-mono">{{ s.etiqueta }}</span></p>
          <p class="text-[11px] text-ink-muted tabular-nums">${{ formatearPrecio(s.precio_base) }} + ${{ formatearPrecio(s.comision) }} com.</p>
        </div>
        <button type="button" @click="emit('quitar', s.id)" :disabled="reservando" :aria-label="`Quitar asiento ${s.etiqueta}`" class="flex min-h-11 min-w-11 items-center justify-center text-ink-muted hover:text-danger dark:text-rose-300 cursor-pointer escritorio:min-h-0 escritorio:min-w-0 escritorio:p-1">✕</button>
      </li>
    </ul>

    <dl class="pt-3 border-t border-line/50 space-y-2 text-sm">
      <div class="flex justify-between text-ink-muted"><dt>Subtotal boletos</dt><dd class="tabular-nums">${{ formatearPrecio(subtotal) }}</dd></div>
      <div class="flex justify-between text-ink-muted"><dt>Cargos por servicio</dt><dd class="tabular-nums">${{ formatearPrecio(comisiones) }}</dd></div>
      <div class="flex justify-between text-base font-black text-ink pt-2 border-t border-line/50">
        <dt>Total</dt><dd class="text-brand-text tabular-nums">${{ formatearPrecio(total) }} MXN</dd>
      </div>
    </dl>

    <button type="button" @click="emit('reservar')" :disabled="seleccionados.length === 0 || reservando" class="btn-cta w-full py-4 text-base">
      <Lock class="size-4" aria-hidden="true" /> {{ reservando ? 'Apartando asientos…' : 'Reservar y pagar' }}
    </button>
    <p class="text-[11px] text-ink-muted text-center">Tus asientos se apartan por unos minutos mientras completas el pago; verás el tiempo restante al reservar.</p>
  </div>
</template>
