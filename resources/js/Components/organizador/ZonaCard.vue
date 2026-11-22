<script setup>
import { Check, Pencil, Trash2 } from 'lucide-vue-next';
import MoneyText from '../ui/MoneyText.vue';

/** Tarjeta de una zona: su color, tarifa, orden y butacas, con acciones Elegir (zona activa), Editar y Eliminar. */
defineProps({ zona: { type: Object, required: true }, activa: { type: Boolean, default: false }, trabajando: { type: Boolean, default: false } });
const emit = defineEmits(['elegir', 'editar', 'eliminar']);
</script>

<template>
  <article data-testid="zona" :class="['flex flex-wrap items-center justify-between gap-3 rounded-xl border-2 p-4', activa ? 'border-brand bg-brand-soft' : 'border-line']">
    <div class="min-w-0">
      <p class="flex items-center gap-2 font-semibold text-ink"><span class="size-3.5 shrink-0 rounded-full border border-line" :style="{ background: zona.color }" aria-hidden="true" /> <span class="break-words">{{ zona.nombre }}</span></p>
      <p class="text-xs text-ink-muted"><MoneyText :valor="zona.precio_base" /> por boleto<template v-if="Number(zona.comision_unitaria)"> · cargo <MoneyText :valor="zona.comision_unitaria" /></template> · orden {{ (zona.orden ?? 0) + 1 }} · {{ zona.asientos }} butacas</p>
    </div>
    <div class="flex flex-wrap gap-2">
      <button type="button" data-testid="zona-elegir" class="btn-ghost px-3 py-1.5 text-xs" :aria-pressed="activa" :aria-label="`Usar la zona ${zona.nombre} para asignar filas`" @click="emit('elegir', zona)"><Check v-if="activa" class="size-4" aria-hidden="true" /> {{ activa ? 'Zona activa' : 'Usar para asignar' }}</button>
      <button type="button" data-testid="zona-editar" class="btn-ghost px-3 py-1.5 text-xs" :disabled="trabajando" :aria-label="`Editar zona ${zona.nombre}`" @click="emit('editar', zona)"><Pencil class="size-4" aria-hidden="true" /> Editar</button>
      <button type="button" class="btn-ghost px-3 py-1.5 text-xs" :disabled="trabajando" :aria-label="`Eliminar zona ${zona.nombre}`" @click="emit('eliminar', zona)"><Trash2 class="size-4" aria-hidden="true" /></button>
    </div>
  </article>
</template>
