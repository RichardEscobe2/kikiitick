<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';

const props = defineProps({
  /** Nombre del módulo («Administración», «Operación en sitio»…). */
  titulo: { type: String, required: true },
  /** [{ label, to, icon }] — salen de config/navConfig.js */
  secciones: { type: Array, default: () => [] },
  /** El título es el encabezado de la pantalla (operación en sitio); en los paneles lo pone cada vista. */
  comoH1: { type: Boolean, default: false },
  /** Nombre accesible de la navegación; por defecto «Secciones de {titulo}». */
  etiquetaNav: { type: String, default: '' },
});

const route = useRoute();
// Por prefijo de ruta: /admin/solicitudes/7 sigue marcando «Solicitudes».
const esExacto = (to) => route.path === to;
const esActivo = (to) => esExacto(to) || route.path.startsWith(`${to}/`);
const mostrarPestanas = computed(() => props.secciones.length > 1);
</script>

<template>
  <div data-testid="subnavegacion" class="sticky top-14 z-30 border-b border-line/60 bg-surface/95 backdrop-blur md:top-16">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-6 gap-y-1 px-4 sm:px-6 lg:px-8">
      <component :is="comoH1 ? 'h1' : 'p'" class="titulo-pagina py-3 text-sm font-bold text-ink">{{ titulo }}</component>

      <nav v-if="mostrarPestanas" :aria-label="etiquetaNav || `Secciones de ${titulo}`" class="-mb-px hidden min-w-0 flex-1 overflow-x-auto escritorio:block">
        <ul class="flex gap-1">
          <li v-for="s in secciones" :key="s.to">
            <router-link v-slot="{ href, navigate }" :to="s.to" custom>
              <!-- 'page' en la ruta exacta; 'true' en una pantalla hija de esta sección. -->
              <a
                :href="href"
                :aria-current="esExacto(s.to) ? 'page' : esActivo(s.to) ? 'true' : undefined"
                class="block whitespace-nowrap border-b-2 px-3 py-3 text-sm font-semibold transition-colors"
                :class="esActivo(s.to) ? 'border-brand text-brand-text' : 'border-transparent text-ink-muted hover:text-ink'"
                @click="navigate"
              >{{ s.label }}</a>
            </router-link>
          </li>
        </ul>
      </nav>

      <div class="ml-auto flex items-center gap-3 py-2"><slot /></div>
    </div>
  </div>
</template>
