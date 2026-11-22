<script setup>
import { reactive, watch } from 'vue';
import FormField from '../ui/FormField.vue';

/** Un solo formulario para crear y editar una zona (`zona` = null → nueva). «Orden en el mapa» se muestra desde 1. */
const props = defineProps({
  zona: { type: Object, default: null },
  siguienteOrden: { type: Number, default: 1 },
  errores: { type: Object, default: () => ({}) },
  trabajando: { type: Boolean, default: false },
});
const emit = defineEmits(['guardar', 'cancelar']);

const f = reactive({ nombre: '', color: '#4f46e5', precio_base: '', comision_unitaria: '', ordenVisible: 1 });
const local = reactive({});
watch(() => props.zona, (z) => {
  Object.assign(f, z
    ? { nombre: z.nombre, color: z.color ?? '#4f46e5', precio_base: Number(z.precio_base), comision_unitaria: Number(z.comision_unitaria) || '', ordenVisible: (z.orden ?? 0) + 1 }
    : { nombre: '', color: '#4f46e5', precio_base: '', comision_unitaria: '', ordenVisible: props.siguienteOrden });
  for (const k of Object.keys(local)) delete local[k];
}, { immediate: true });

const enviar = () => {
  for (const k of Object.keys(local)) delete local[k];
  if (!f.nombre.trim()) local.nombre = 'Escribe el nombre de la zona.';
  if (!(Number(f.precio_base) > 0)) local.precio_base = 'Indica una tarifa mayor a 0.';
  if (!Number.isInteger(Number(f.ordenVisible)) || Number(f.ordenVisible) < 1) local.orden = 'Usa un número entero desde 1.';
  if (Object.keys(local).length) return;
  emit('guardar', { nombre: f.nombre, color: f.color, precio_base: f.precio_base, comision_unitaria: f.comision_unitaria, orden: Number(f.ordenVisible) - 1 });
};
</script>

<template>
  <form class="grid gap-4 sm:grid-cols-6" novalidate :aria-label="zona ? `Editar zona ${zona.nombre}` : 'Nueva zona'" data-testid="zona-form" @submit.prevent="enviar">
    <FormField v-slot="{ id, describedby, invalid }" label="Nombre (ej. VIP, General, Preferente)" requerido class="sm:col-span-4" :error="local.nombre || errores.nombre?.[0]"><input :id="id" v-model="f.nombre" class="field" maxlength="100" data-testid="zona-nombre" placeholder="Ej. VIP, General, Preferente" :aria-invalid="invalid" :aria-describedby="describedby" /></FormField>
    <FormField v-slot="{ id }" label="Color" class="sm:col-span-2"><input :id="id" v-model="f.color" type="color" class="field h-10 p-1" /></FormField>
    <FormField v-slot="{ id, describedby, invalid }" label="Tarifa por boleto (MXN)" requerido class="sm:col-span-2" :error="local.precio_base || errores.precio_base?.[0]"><input :id="id" v-model="f.precio_base" type="number" min="0" step="0.01" class="field" data-testid="zona-precio" placeholder="Ej. 1500" :aria-invalid="invalid" :aria-describedby="describedby" /></FormField>
    <FormField v-slot="{ id, describedby }" label="Cargo por servicio por boleto (opcional)" class="sm:col-span-2" ayuda="En MXN."><input :id="id" v-model="f.comision_unitaria" type="number" min="0" step="0.01" class="field" placeholder="Ej. 30" :aria-describedby="describedby" /></FormField>
    <FormField v-slot="{ id, describedby, invalid }" label="Orden en el mapa" class="sm:col-span-2" ayuda="Define el orden en que aparece la zona en la lista de precios. 1 es la más cercana al escenario." :error="local.orden || errores.orden?.[0]"><input :id="id" v-model="f.ordenVisible" type="number" min="1" max="100" class="field" data-testid="zona-orden" placeholder="Ej. 1" :aria-invalid="invalid" :aria-describedby="describedby" /></FormField>
    <div class="flex flex-wrap gap-2 sm:col-span-6">
      <button type="submit" data-testid="zona-guardar" class="btn-primary px-4 py-2 text-sm" :disabled="trabajando">{{ zona ? 'Guardar cambios' : 'Agregar zona' }}</button>
      <button v-if="zona" type="button" class="btn-ghost px-4 py-2 text-sm" @click="emit('cancelar')">Cancelar</button>
    </div>
  </form>
</template>
