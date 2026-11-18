<template>
  <div>
    <div v-if="cargando" class="py-16 text-center text-sm text-gray-500">Cargando configuración del evento…</div>
    <p v-else-if="errorCarga" role="alert" class="p-4 bg-rose-50 border border-rose-200 text-rose-700 rounded-xl text-sm">{{ errorCarga }}</p>

    <div v-else class="grid grid-cols-1 lg:grid-cols-[320px_1fr] gap-6">
      <!-- Panel de zonas -->
      <aside class="space-y-5 min-w-0">
        <section aria-label="Zonas del evento">
          <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">Zonas y tarifas</h4>
          <p v-if="zonas.length === 0" class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg p-2.5">Crea al menos una zona con tarifa para poder asignar butacas.</p>

          <ul class="space-y-2">
            <li v-for="z in zonas" :key="z.id"
              :class="['p-2.5 rounded-xl border-2 transition-all', zonaActivaId === z.id && modo === 'pincel' ? 'border-gray-900 bg-gray-50' : 'border-gray-200']">
              <div class="flex items-center gap-2">
                <input type="color" :value="z.color" @change="actualizarZona(z, { color: $event.target.value })" :aria-label="`Color de ${z.nombre}`"
                  class="w-7 h-7 p-0 border border-gray-300 rounded cursor-pointer shrink-0" />
                <button type="button" @click="elegirZona(z)" class="flex-1 min-w-0 text-left cursor-pointer" :aria-pressed="zonaActivaId === z.id && modo === 'pincel'">
                  <span class="block text-sm font-bold text-gray-900 truncate">{{ z.nombre }}</span>
                  <span class="block text-[11px] text-gray-500">{{ z.asientos }} butacas · {{ z.nivel_proximidad }}</span>
                </button>
                <button type="button" @click="eliminarZona(z)" class="text-rose-500 hover:text-rose-700 cursor-pointer" :aria-label="`Eliminar zona ${z.nombre}`">🗑️</button>
              </div>
              <div class="mt-2 flex items-center gap-2">
                <label class="text-[11px] text-gray-500 shrink-0" :for="`precio-${z.id}`">Tarifa $</label>
                <input :id="`precio-${z.id}`" type="number" min="0.01" step="0.01" :value="z.precio_base"
                  @change="cambiarPrecio(z, $event)" class="w-full px-2 py-1 border border-gray-300 rounded-lg text-xs font-bold" />
              </div>
              <div class="mt-1.5 flex items-center gap-2">
                <label class="text-[11px] text-gray-500 shrink-0" :for="`comision-${z.id}`">Comisión $</label>
                <input :id="`comision-${z.id}`" type="number" min="0" step="0.01" :value="z.comision_unitaria"
                  @change="cambiarComision(z, $event)" class="w-full px-2 py-1 border border-gray-300 rounded-lg text-xs" title="Cargo por servicio por boleto de esta zona (opcional)" />
              </div>
              <p v-if="Number(z.precio_base) <= 0" class="text-[11px] text-rose-600 mt-1">Sin tarifa: no se podrá publicar.</p>
            </li>
          </ul>

          <form @submit.prevent="crearZona" class="mt-3 p-3 bg-indigo-50/60 border border-indigo-100 rounded-xl space-y-2" aria-label="Nueva zona">
            <p class="text-xs font-bold text-indigo-900">➕ Nueva zona</p>
            <input v-model="nueva.nombre" type="text" required maxlength="100" placeholder="Nombre (ej. VIP)" aria-label="Nombre de la zona"
              class="w-full px-2.5 py-1.5 bg-white border border-gray-300 rounded-lg text-xs" />
            <div class="grid grid-cols-[auto_minmax(0,1fr)] gap-2 items-center">
              <input v-model="nueva.color" type="color" aria-label="Color de la nueva zona" class="w-9 h-8 p-0 border border-gray-300 rounded cursor-pointer" />
              <select v-model="nueva.nivel" aria-label="Nivel de proximidad" class="min-w-0 px-2 py-1.5 bg-white border border-gray-300 rounded-lg text-xs">
                <option value="0x">0x Cortesías</option><option value="1x">1x Cercano</option><option value="2x">2x Media</option>
                <option value="3x">3x Lejano</option><option value="4x">4x Muy lejano</option>
              </select>
            </div>
            <input v-model.number="nueva.precio" type="number" min="0.01" step="0.01" required placeholder="Tarifa $ (mayor a 0)" aria-label="Tarifa en pesos"
              class="w-full min-w-0 px-2.5 py-1.5 bg-white border border-gray-300 rounded-lg text-xs" />
            <input v-model.number="nueva.comision" type="number" min="0" step="0.01" placeholder="Comisión por boleto $ (opcional, 0 por defecto)" aria-label="Comisión por boleto"
              class="w-full min-w-0 px-2.5 py-1.5 bg-white border border-gray-300 rounded-lg text-xs" />
            <button type="submit" :disabled="creando || !(nueva.precio > 0)" class="w-full px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg disabled:opacity-50 cursor-pointer">
              {{ creando ? 'Creando…' : 'Agregar zona' }}
            </button>
          </form>
        </section>

        <section aria-label="Herramienta de asignación">
          <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">Pincel</h4>
          <div class="grid grid-cols-2 gap-2">
            <button type="button" @click="modo = 'pincel'" :aria-pressed="modo === 'pincel'"
              :class="['px-3 py-2 text-xs font-semibold rounded-lg border cursor-pointer', modo === 'pincel' ? 'border-indigo-600 bg-indigo-50 text-indigo-700' : 'border-gray-200 text-gray-600 hover:bg-gray-50']">🖌️ Asignar zona</button>
            <button type="button" @click="modo = 'borrador'" :aria-pressed="modo === 'borrador'"
              :class="['px-3 py-2 text-xs font-semibold rounded-lg border cursor-pointer', modo === 'borrador' ? 'border-indigo-600 bg-indigo-50 text-indigo-700' : 'border-gray-200 text-gray-600 hover:bg-gray-50']">🧽 Quitar zona</button>
          </div>
        </section>

        <section aria-label="Asignar por filas" class="p-3 bg-gray-50 border border-gray-100 rounded-xl space-y-2">
          <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider">Atajo por filas</h4>
          <p class="text-[11px] text-gray-500">Asigna un rango completo a la zona activa{{ zonaActiva ? ` («${zonaActiva.nombre}»)` : '' }}.</p>
          <div class="grid grid-cols-2 gap-2">
            <label class="text-[11px] text-gray-600">Desde
              <select v-model="rango.desde" class="mt-1 w-full px-2 py-1.5 bg-white border border-gray-300 rounded-lg text-xs font-mono">
                <option v-for="r in rotulos" :key="r" :value="r">{{ r }}</option>
              </select>
            </label>
            <label class="text-[11px] text-gray-600">Hasta
              <select v-model="rango.hasta" class="mt-1 w-full px-2 py-1.5 bg-white border border-gray-300 rounded-lg text-xs font-mono">
                <option v-for="r in rotulos" :key="r" :value="r">{{ r }}</option>
              </select>
            </label>
          </div>
          <div class="grid grid-cols-2 gap-2">
            <button type="button" @click="asignarRango" :disabled="!zonaActiva || ocupado" class="px-2 py-1.5 bg-gray-900 text-white text-xs font-semibold rounded-lg disabled:opacity-40 cursor-pointer">Asignar filas</button>
            <button type="button" @click="asignarTodo" :disabled="!zonaActiva || ocupado" class="px-2 py-1.5 bg-white border border-gray-300 text-gray-700 text-xs font-semibold rounded-lg disabled:opacity-40 cursor-pointer">Todo el plano</button>
          </div>
        </section>
      </aside>

      <!-- Plano -->
      <section class="min-w-0 space-y-3" aria-label="Plano del evento">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
          <span class="font-bold text-gray-700">{{ totalButacas }} butacas · <span :class="sinZona > 0 ? 'text-amber-600' : 'text-emerald-600'">{{ sinZona }} sin zona</span></span>
          <span class="text-gray-500">Plano v{{ layout?.version }} · arrastra para pintar. Las butacas vendidas o reservadas no se pueden cambiar.</span>
        </div>

        <LienzoCeldas :celdas="celdas" :columnas="layout?.columnas || 1" etiqueta="Plano del evento"
          :estilo="estiloCelda" :clases="clasesCelda" :texto="textoCelda" :titulo="tituloCelda"
          @inicio="iniciarPintura" @pintar="pintar" @fin="terminarPintura" />

        <ul v-if="publicacion.errores.length" class="space-y-1" aria-label="Pendientes para publicar">
          <li v-for="e in publicacion.errores" :key="e" class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-1.5">⏳ {{ e }}</li>
        </ul>
        <p v-else class="text-xs text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2 font-medium">✅ Todas las butacas tienen zona con tarifa: el evento está listo para publicarse.</p>
        <p v-if="error" role="alert" class="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-3 py-2 font-medium">{{ error }}</p>
      </section>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { axios } from '../../composables/useAuth';
import LienzoCeldas from '../LienzoCeldas.vue';

const props = defineProps({ eventoId: { type: [Number, String], required: true } });
const emit = defineEmits(['actualizado']);

const PALETA = ['#8b5cf6', '#2563eb', '#059669', '#d97706', '#db2777', '#0891b2'];

const cargando = ref(true);
const errorCarga = ref('');
const error = ref('');
const ocupado = ref(false);
const creando = ref(false);

const layout = ref(null);
const celdas = ref([]);
const zonas = ref([]);
const publicacion = ref({ errores: [], detalle: {} });

const zonaActivaId = ref(null);
const modo = ref('pincel');
const nueva = ref({ nombre: '', color: PALETA[0], nivel: '3x', precio: null, comision: 0 });
const rango = ref({ desde: '', hasta: '' });

const pendientes = new Set();   // índices de celdas pintadas en el trazo actual

const zonaActiva = computed(() => zonas.value.find((z) => z.id === zonaActivaId.value) || null);
const zonaPorId = (id) => zonas.value.find((z) => z.id === id) || null;
const rotulos = computed(() => {
  const vistos = [];
  celdas.value.forEach((c) => { if (c.tipo === 'asiento' && !vistos.includes(c.rotulo_fila)) vistos.push(c.rotulo_fila); });
  return vistos;
});
const totalButacas = computed(() => celdas.value.filter((c) => c.tipo === 'asiento').length);
const sinZona = computed(() => celdas.value.filter((c) => c.tipo === 'asiento' && !c.zona_evento_id).length);

const mensaje = (e, defecto) => {
  const d = e.response?.data;
  if (!d) return 'Error de conexión con el servidor.';
  return d.errors ? Object.values(d.errors).flat()[0] : (d.message || defecto);
};

// ───────── Carga ─────────
const aplicarConfiguracion = (data) => {
  layout.value = data.layout;
  zonas.value = data.zonas;
  publicacion.value = { errores: data.publicacion.errores, detalle: data.publicacion.detalle };

  const mapa = {};
  data.celdas.forEach((c) => { mapa[`${c.fila}-${c.columna}`] = c; });
  const out = [];
  for (let f = 0; f < data.layout.filas; f++) {
    for (let c = 0; c < data.layout.columnas; c++) out.push(mapa[`${f}-${c}`] || { fila: f, columna: c, tipo: 'vacio' });
  }
  celdas.value = out;

  if (!zonaActivaId.value || !zonaPorId(zonaActivaId.value)) zonaActivaId.value = zonas.value[0]?.id ?? null;
  if (!rango.value.desde || !rotulos.value.includes(rango.value.desde)) rango.value.desde = rotulos.value[0] ?? '';
  if (!rango.value.hasta || !rotulos.value.includes(rango.value.hasta)) rango.value.hasta = rotulos.value[rotulos.value.length - 1] ?? '';
  nueva.value.color = PALETA[zonas.value.length % PALETA.length];
  emit('actualizado', data);
};

const cargar = async (silencioso = false) => {
  if (!silencioso) cargando.value = true;
  try {
    const { data } = await axios.get(`/api/organizador/eventos/${props.eventoId}/configuracion`);
    aplicarConfiguracion(data);
    errorCarga.value = '';
  } catch (e) {
    errorCarga.value = mensaje(e, 'No se pudo cargar la configuración del evento.');
  } finally {
    cargando.value = false;
  }
};

// ───────── Zonas ─────────
const elegirZona = (z) => { zonaActivaId.value = z.id; modo.value = 'pincel'; };

const crearZona = async () => {
  creando.value = true; error.value = '';
  try {
    const { data } = await axios.post(`/api/organizador/eventos/${props.eventoId}/zonas`, {
      nombre: nueva.value.nombre.trim(), color: nueva.value.color, nivel_proximidad: nueva.value.nivel, precio_base: nueva.value.precio,
      comision_unitaria: Number(nueva.value.comision) > 0 ? Number(nueva.value.comision) : 0,
    });
    nueva.value = { nombre: '', color: PALETA[(zonas.value.length + 1) % PALETA.length], nivel: nueva.value.nivel, precio: null, comision: 0 };
    await cargar(true);
    zonaActivaId.value = data.zona.id;
    modo.value = 'pincel';
  } catch (e) {
    error.value = mensaje(e, 'No se pudo crear la zona.');
  } finally {
    creando.value = false;
  }
};

const actualizarZona = async (z, cambios) => {
  error.value = '';
  try {
    await axios.put(`/api/organizador/zonas-evento/${z.id}`, cambios);
  } catch (e) {
    error.value = mensaje(e, 'No se pudo actualizar la zona.');
  }
  await cargar(true);
};

const cambiarPrecio = (z, ev) => {
  const v = Number(ev.target.value);
  if (!(v > 0)) { error.value = 'La tarifa debe ser mayor a 0.'; ev.target.value = z.precio_base; return; }
  actualizarZona(z, { precio_base: v });
};

const cambiarComision = (z, ev) => {
  const v = Number(ev.target.value || 0);
  if (v < 0 || Number.isNaN(v)) { error.value = 'La comisión no puede ser negativa.'; ev.target.value = z.comision_unitaria; return; }
  actualizarZona(z, { comision_unitaria: v });
};

const eliminarZona = async (z) => {
  if (!confirm(`¿Eliminar la zona «${z.nombre}»? Sus butacas quedarán sin zona.`)) return;
  error.value = '';
  try {
    await axios.delete(`/api/organizador/zonas-evento/${z.id}`);
  } catch (e) {
    error.value = mensaje(e, 'No se pudo eliminar la zona.');
  }
  await cargar(true);
};

// ───────── Asignación sobre el plano ─────────
const bloqueada = (c) => c.estado === 'reservado' || c.estado === 'vendido';

const iniciarPintura = () => { pendientes.clear(); error.value = ''; };

const pintar = (i) => {
  if (ocupado.value) return; // hay un guardado en curso: no se mezclan trazos
  const c = celdas.value[i];
  if (!c || c.tipo !== 'asiento' || bloqueada(c)) return;
  if (modo.value === 'pincel') {
    if (!zonaActivaId.value) { error.value = 'Crea o elige una zona antes de pintar.'; return; }
    if (c.zona_evento_id === zonaActivaId.value) return;
    c.zona_evento_id = zonaActivaId.value;
  } else {
    if (!c.zona_evento_id) return;
    c.zona_evento_id = null;
  }
  pendientes.add(i);
};

const enviar = async (asignaciones) => {
  ocupado.value = true;
  try {
    await axios.put(`/api/organizador/eventos/${props.eventoId}/zonas/asignacion`, { asignaciones });
    error.value = '';
  } catch (e) {
    error.value = mensaje(e, 'No se pudo guardar la asignación.');
  } finally {
    ocupado.value = false;
    await cargar(true);   // vuelve a la verdad del servidor (también revierte el dibujo optimista si falló)
  }
};

const terminarPintura = async () => {
  if (!pendientes.size) return;
  const ids = [...pendientes].map((i) => celdas.value[i].asiento_id);
  pendientes.clear();
  await enviar([{ zona_evento_id: modo.value === 'pincel' ? zonaActivaId.value : null, asiento_ids: ids }]);
};

const asignarRango = async () => {
  if (!zonaActiva.value) return;
  const a = rotulos.value.indexOf(rango.value.desde);
  const b = rotulos.value.indexOf(rango.value.hasta);
  if (a < 0 || b < 0) return;
  const filas = rotulos.value.slice(Math.min(a, b), Math.max(a, b) + 1);
  await enviar([{ zona_evento_id: zonaActiva.value.id, filas }]);
};

const asignarTodo = async () => {
  if (!zonaActiva.value) return;
  if (!confirm(`¿Asignar TODAS las butacas libres a «${zonaActiva.value.nombre}»?`)) return;
  await enviar([{ zona_evento_id: zonaActiva.value.id, filas: rotulos.value }]);
};

// ───────── Presentación ─────────
const estiloCelda = (c) => {
  if (c.tipo !== 'asiento') return {};
  const z = c.zona_evento_id ? zonaPorId(c.zona_evento_id) : null;
  return z ? { backgroundColor: z.color } : {};
};
const clasesCelda = (c) => {
  if (c.tipo === 'asiento') {
    if (bloqueada(c)) return 'text-white opacity-60 ring-2 ring-gray-900';
    return c.zona_evento_id ? 'text-white' : 'bg-gray-200 text-gray-500 border border-dashed border-gray-400';
  }
  return { escenario: 'bg-amber-500 text-gray-950', pasillo: 'bg-gray-100 border border-dashed border-gray-300 text-gray-400', vacio: 'bg-white border border-gray-100' }[c.tipo] || '';
};
const textoCelda = (c) => c.tipo === 'asiento' ? (c.codigo || '') : c.tipo === 'escenario' ? 'ESC' : c.tipo === 'pasillo' ? '·' : '';
const tituloCelda = (c) => {
  if (c.tipo !== 'asiento') return c.tipo;
  const z = c.zona_evento_id ? zonaPorId(c.zona_evento_id) : null;
  return `${c.codigo} · ${z ? `${z.nombre} ($${z.precio_base})` : 'sin zona'}${bloqueada(c) ? ` · ${c.estado}` : ''}`;
};

onMounted(() => cargar());
defineExpose({ recargar: () => cargar(true) });
</script>
