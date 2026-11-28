<script setup>
import Esqueleto from '../../../Components/ui/Esqueleto.vue';
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import AsignadorFilas from '../../../Components/organizador/AsignadorFilas.vue';
import CoberturaZonas from '../../../Components/organizador/CoberturaZonas.vue';
import EventoPasos from '../../../Components/organizador/EventoPasos.vue';
import ZonaCard from '../../../Components/organizador/ZonaCard.vue';
import ZonaForm from '../../../Components/organizador/ZonaForm.vue';
import ConfirmModal from '../../../Components/ui/ConfirmModal.vue';
import { useApi } from '../../../composables/useApi';
import { useConfiguracionZonas } from '../../../composables/useConfiguracionZonas';

/** «Zonas y tarifas»: cobertura → zonas (crear/editar/eliminar) → asignación de filas con la zona activa. El estado vive en `useConfiguracionZonas`. */
const route = useRoute();
const z = useConfiguracionZonas(useApi(), route.params.id);
const { cfg, cargando, trabajando, error, errores, aviso, zonas, filas, cobertura } = z;

const editando = ref(null);       // zona en edición, o 'nueva'
const activaId = ref(null);
const aEliminar = ref(null);
const zonaActiva = computed(() => zonas.value.find((x) => x.id === activaId.value) ?? zonas.value[0] ?? null);
const siguienteOrden = computed(() => (zonas.value.length ? Math.max(...zonas.value.map((x) => x.orden ?? 0)) + 2 : 1));

const guardar = async (datos) => {
  const ok = editando.value === 'nueva' ? await z.crear(datos) : await z.actualizar(editando.value.id, datos);
  if (ok) { editando.value = null; if (!activaId.value && zonas.value.length) activaId.value = zonas.value.at(-1).id; }
};
const eliminar = async () => { const zona = aEliminar.value; aEliminar.value = null; if (await z.eliminar(zona) && activaId.value === zona.id) activaId.value = null; };

onMounted(z.iniciar);
</script>

<template>
  <div class="mx-auto w-full max-w-4xl space-y-5">
    <header><h1 class="titulo-pagina text-2xl font-black text-ink">Zonas y tarifas</h1><p v-if="cfg" class="text-sm text-ink-muted">{{ cfg.evento.titulo }}</p></header>
    <EventoPasos actual="zonas" />

    <p v-if="error" role="alert" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-medium text-danger dark:text-rose-200">{{ error }}</p>
    <p role="status" aria-live="polite" data-testid="aviso-zonas" :class="aviso ? 'rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' : 'sr-only'">{{ aviso }}</p>
    <Esqueleto v-if="cargando" tipo="detalle" texto="Cargando configuración…" class="py-10 text-center text-sm text-ink-muted" />

    <template v-else-if="cfg">
      <CoberturaZonas :total="cobertura.total" :asignadas="cobertura.asignadas" />

      <section class="card space-y-4 p-6" aria-labelledby="t-zonas">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 id="t-zonas" class="text-sm font-bold text-ink">Zonas y tarifas</h2>
          <button v-if="!editando" type="button" data-testid="agregar-zona" class="btn-primary px-4 py-2 text-sm" @click="editando = 'nueva'">Agregar zona</button>
        </div>
        <p v-if="!zonas.length && !editando" class="text-sm text-ink-muted">Crea tu primera zona (por ejemplo «General» o «VIP») con su tarifa por boleto.</p>
        <ZonaForm v-if="editando" :zona="editando === 'nueva' ? null : editando" :siguiente-orden="siguienteOrden" :errores="errores" :trabajando="trabajando" class="rounded-xl border border-line p-4" @guardar="guardar" @cancelar="editando = null" />
        <ZonaCard v-for="zona in zonas" :key="zona.id" :zona="zona" :activa="zonaActiva?.id === zona.id" :trabajando="trabajando" @elegir="(x) => (activaId = x.id)" @editar="(x) => (editando = x)" @eliminar="(x) => (aEliminar = x)" />
      </section>

      <section v-if="zonas.length" class="card space-y-3 p-6" aria-labelledby="t-asig">
        <h2 id="t-asig" class="text-sm font-bold text-ink">Asignar filas a zonas</h2>
        <AsignadorFilas :filas="filas" :zonas="zonas" :zona-activa="zonaActiva" :trabajando="trabajando" @asignar="(r) => z.asignarFila(r, zonaActiva.id)" @quitar="z.quitarFila" @asignar-pendientes="(zona) => z.asignarPendientes(zona.id)" />
      </section>

      <div class="flex flex-wrap items-center justify-between gap-3">
        <router-link :to="{ name: 'EventoEditar', params: { id: route.params.id } }" class="btn-ghost px-4 py-2 text-sm">Volver a datos</router-link>
        <router-link :to="{ name: 'EventoPublicacion', params: { id: route.params.id } }" data-testid="continuar" :class="[cobertura.completa ? 'btn-cta' : 'btn-primary', 'px-6 py-2 text-sm']">Continuar a publicación</router-link>
      </div>
      <p v-if="!cobertura.completa" class="text-right text-xs text-ink-muted" data-testid="aviso-pendientes">Para publicar, todas las butacas deben tener zona. Aún hay {{ cobertura.pendientes }} pendientes.</p>
    </template>

    <ConfirmModal :model-value="!!aEliminar" :titulo="`¿Eliminar la zona «${aEliminar?.nombre ?? ''}»?`" :mensaje="aEliminar?.asientos ? `Sus ${aEliminar.asientos} butacas quedarán pendientes por asignar.` : 'Esta zona no tiene butacas asignadas.'" confirmar="Eliminar zona" tono="danger" @update:model-value="(v) => { if (!v) aEliminar = null; }" @confirm="eliminar" />
  </div>
</template>
