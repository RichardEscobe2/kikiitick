<script setup>
import Esqueleto from '../../Components/ui/Esqueleto.vue';
import { onMounted } from 'vue';
import { RefreshCw, ShoppingCart, TriangleAlert } from 'lucide-vue-next';
import ResumenCaja from '../../Components/pos/ResumenCaja.vue';
import VentasDelDia from '../../Components/pos/VentasDelDia.vue';
import EmptyState from '../../Components/ui/EmptyState.vue';
import { useApi } from '../../composables/useApi';
import { useVentasHoy } from '../../composables/useVentasHoy';

/** «Mis ventas de hoy» (RF-30): solo lectura, para cuadrar la caja al terminar la jornada. No hay forma de editar ni borrar ventas. */
const { resumen, cargando, error, vacio, cuadra, actualizar } = useVentasHoy(useApi());
const fechaLarga = (f) => new Date(`${f}T12:00:00`).toLocaleDateString('es-MX', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

onMounted(actualizar);
</script>

<template>
  <div class="mx-auto w-full max-w-3xl min-w-0 space-y-5 px-4 py-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="titulo-pagina text-2xl font-black text-ink">Mis ventas de hoy</h1>
        <p v-if="resumen" class="text-sm capitalize text-ink-muted">{{ fechaLarga(resumen.fecha) }}</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button type="button" class="btn-ghost px-3 py-2 text-sm" :disabled="cargando" data-testid="actualizar" @click="actualizar"><RefreshCw class="size-4" aria-hidden="true" /> Actualizar</button>
        <router-link :to="{ name: 'POSTaquilla' }" class="btn-primary px-4 py-2 text-sm"><ShoppingCart class="size-4" aria-hidden="true" /> Volver a vender</router-link>
      </div>
    </header>

    <Esqueleto v-if="cargando && !resumen" texto="Calculando tu jornada…" class="py-16 text-center text-sm text-ink-muted" />
    <div v-else-if="error" class="card p-8 text-center">
      <TriangleAlert class="mx-auto mb-3 size-9 text-amber-600" aria-hidden="true" />
      <p role="alert" class="mb-3 text-sm text-ink-muted">{{ error }}</p>
      <button type="button" class="btn-primary px-4 py-2 text-sm" @click="actualizar">Reintentar</button>
    </div>

    <template v-else-if="resumen">
      <p v-if="!cuadra" role="alert" data-testid="no-cuadra" class="rounded-xl border border-danger/30 bg-danger-soft p-3 text-sm font-semibold text-danger dark:text-rose-200">El total no coincide con efectivo + terminal. Avisa a tu organizador antes de cerrar tu caja.</p>
      <div v-if="vacio" class="card"><EmptyState titulo="Aún no registras ventas hoy" descripcion="Cuando vendas boletos en taquilla, aquí verás tu total, el efectivo y la terminal." /></div>
      <template v-else>
        <ResumenCaja :resumen="resumen" />
        <section class="card p-5" aria-labelledby="t-ventas">
          <h2 id="t-ventas" class="mb-1 text-sm font-bold text-ink">Detalle del día</h2>
          <VentasDelDia :ventas="resumen.ventas" />
        </section>
        <p class="text-xs text-ink-muted">Es un resumen de solo lectura. Tu organizador hace el corte de caja con el efectivo que cuentes.</p>
      </template>
    </template>
  </div>
</template>
