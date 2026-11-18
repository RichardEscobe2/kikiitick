<template>
  <div class="min-h-screen bg-canvas py-10 px-4">
    <div class="max-w-6xl mx-auto">
      <div class="mb-6">
        <h1 class="text-3xl font-black tracking-tight text-gray-900">🎫 Mis boletos</h1>
        <p class="text-sm text-gray-500 mt-1">Órdenes con pago confirmado. Presenta el código QR de cada boleto en el acceso al evento.</p>
      </div>

      <!-- Cargando -->
      <div v-if="cargando" class="text-center py-20">
        <div class="inline-block animate-spin text-4xl mb-3">🎟️</div>
        <p class="text-sm font-medium text-gray-500">Cargando tus boletos...</p>
      </div>

      <!-- Error -->
      <div v-else-if="error" class="text-center py-16 bg-white rounded-3xl shadow-sm border border-rose-100 p-8">
        <div class="text-4xl mb-3">⚠️</div>
        <h3 class="text-lg font-bold text-gray-900 mb-1">No pudimos cargar tus boletos</h3>
        <p class="text-xs text-gray-500">{{ error }}</p>
      </div>

      <!-- Vacío -->
      <div v-else-if="ordenes.length === 0" class="text-center py-20 bg-white rounded-3xl shadow-sm border border-gray-100 p-8">
        <div class="text-4xl mb-3">🪑</div>
        <h3 class="text-lg font-bold text-gray-900 mb-1">Aún no tienes boletos confirmados</h3>
        <p class="text-xs text-gray-500 mb-4">Cuando completes una compra, tus boletos aparecerán aquí con su código QR.</p>
        <router-link to="/" class="btn-primary px-4 py-2 text-xs">
          Explorar Eventos
        </router-link>
      </div>

      <!-- ÓRDENES: pases tipo wallet -->
      <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <article v-for="orden in ordenes" :key="orden.id" class="rounded-3xl overflow-hidden bg-ink-950 text-white shadow-lift flex flex-col">
          <div class="relative h-36 shrink-0">
            <img v-if="orden.evento?.imagen_url" :src="orden.evento.imagen_url" alt="" class="absolute inset-0 w-full h-full object-cover opacity-60" />
            <div class="absolute inset-0 bg-gradient-to-t from-ink-950 via-ink-950/50 to-transparent"></div>
            <span class="absolute top-3 right-3 badge bg-emerald-500 text-white">✓ Pago confirmado</span>
            <div class="absolute bottom-3 left-5 right-5">
              <h2 class="text-lg font-black leading-tight line-clamp-1">{{ orden.evento?.titulo || 'Evento' }}</h2>
              <p class="text-xs text-gray-300">📅 {{ formatearFecha(orden.evento?.fecha_hora) }} · 📍 {{ orden.evento?.teatro?.nombre || 'Recinto' }}</p>
            </div>
          </div>

          <!-- Perforación del boleto -->
          <div class="relative h-0 border-t-2 border-dashed border-white/20 mx-5" aria-hidden="true">
            <span class="absolute -left-8 -top-3 w-6 h-6 rounded-full bg-canvas"></span>
            <span class="absolute -right-8 -top-3 w-6 h-6 rounded-full bg-canvas"></span>
          </div>

          <div class="p-5 flex-1 flex flex-col gap-2">
            <button v-for="boleto in orden.boletos" :key="boleto.numero_control" type="button" @click="abrirModal(orden, boleto)"
              :aria-label="`Ver QR del asiento ${boleto.numero_asiento}, fila ${boleto.fila_palco}`"
              class="w-full flex items-center justify-between gap-3 bg-white/5 hover:bg-white/10 border border-white/10 rounded-2xl px-4 py-3 text-left transition-colors cursor-pointer">
              <div class="min-w-0">
                <p class="text-[10px] uppercase tracking-widest text-indigo-300 font-bold truncate">{{ boleto.seccion_pasillo }}</p>
                <p class="text-sm font-bold">Fila {{ boleto.fila_palco }} <span class="text-gray-400">·</span> Asiento {{ boleto.numero_asiento }}</p>
              </div>
              <span class="shrink-0 flex items-center gap-2 text-xs font-bold text-white bg-indigo-600 rounded-lg px-3 py-1.5">▦ Ver QR</span>
            </button>
            <div class="mt-auto pt-3 flex items-center justify-between text-[11px] text-gray-400">
              <span class="font-mono">{{ orden.folio }}</span>
              <span class="font-bold text-gray-200">${{ formatearPrecio(orden.monto_total) }} MXN</span>
            </div>
          </div>
        </article>
      </div>
    </div>

    <!-- MODAL: QR DE ENTRADA -->
    <Teleport to="body">
      <div v-if="modalAbierto" class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Pase de entrada" @click.self="cerrarModal">
        <div class="w-full max-w-sm rounded-[2rem] overflow-hidden shadow-pop bg-white">
          <div class="bg-gradient-to-br from-indigo-600 to-violet-700 text-white px-6 pt-5 pb-6 relative">
            <button type="button" @click="cerrarModal" aria-label="Cerrar" class="absolute top-3 right-4 text-white/80 hover:text-white text-lg cursor-pointer">✕</button>
            <p class="text-[10px] uppercase tracking-[0.2em] text-indigo-200 font-bold">Pase de entrada</p>
            <h3 class="text-xl font-black leading-tight mt-1 pr-6">{{ ordenSeleccionada?.evento?.titulo }}</h3>
            <p class="text-xs text-indigo-100 mt-1">{{ formatearFecha(ordenSeleccionada?.evento?.fecha_hora) }}</p>
            <p class="text-xs text-indigo-100">📍 {{ ordenSeleccionada?.evento?.teatro?.nombre }}</p>
            <dl class="grid grid-cols-3 gap-3 mt-4 text-center bg-white/10 rounded-2xl py-3">
              <div><dt class="text-[9px] uppercase tracking-widest text-indigo-200">Zona</dt><dd class="text-sm font-black truncate px-1">{{ boletoSeleccionado?.seccion_pasillo }}</dd></div>
              <div><dt class="text-[9px] uppercase tracking-widest text-indigo-200">Fila</dt><dd class="text-sm font-black">{{ boletoSeleccionado?.fila_palco }}</dd></div>
              <div><dt class="text-[9px] uppercase tracking-widest text-indigo-200">Asiento</dt><dd class="text-sm font-black">{{ boletoSeleccionado?.numero_asiento }}</dd></div>
            </dl>
          </div>
          <div class="relative h-0 border-t-2 border-dashed border-gray-200 mx-6" aria-hidden="true">
            <span class="absolute -left-9 -top-3 w-6 h-6 rounded-full bg-black/70"></span>
            <span class="absolute -right-9 -top-3 w-6 h-6 rounded-full bg-black/70"></span>
          </div>
          <div class="px-6 py-6 text-center">
            <div v-if="qrCargando" class="py-14 text-3xl animate-spin">🎟️</div>
            <img v-else-if="qrModalUrl" :src="qrModalUrl" alt="Código QR de entrada" class="w-56 h-56 mx-auto" />
            <span class="badge-ok mt-3">✓ Válido para ingresar</span>
            <p class="mt-2 text-[10px] font-mono text-gray-500 break-all">Folio {{ boletoSeleccionado?.numero_control }}</p>
            <p class="mt-1 text-[11px] text-gray-500">Sube el brillo de tu pantalla al llegar a la puerta.</p>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import QRCode from 'qrcode';
import { axios } from '../composables/useAuth';

const cargando = ref(true);
const error = ref('');
const ordenes = ref([]);

const modalAbierto = ref(false);
const ordenSeleccionada = ref(null);
const boletoSeleccionado = ref(null);
const qrModalUrl = ref('');
const qrCargando = ref(false);

const formatearPrecio = (val) => {
  const num = Number(val);
  return isNaN(num) ? '0.00' : num.toFixed(2);
};

const formatearFecha = (fechaStr) => {
  if (!fechaStr) return '';
  return new Date(fechaStr).toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' });
};

// RF-12: QR generado 100% en el navegador a partir de Acceso.token_qr, igual que en
// ConfirmacionCompra.vue — nunca se envía a un tercero.
const abrirModal = async (orden, boleto) => {
  ordenSeleccionada.value = orden;
  boletoSeleccionado.value = boleto;
  modalAbierto.value = true;
  qrModalUrl.value = '';
  qrCargando.value = true;
  try {
    qrModalUrl.value = await QRCode.toDataURL(boleto.token_qr, {
      width: 320,
      margin: 1,
      color: { dark: '#1e1b4b', light: '#ffffff' },
    });
  } finally {
    qrCargando.value = false;
  }
};

const cerrarModal = () => {
  modalAbierto.value = false;
};

const cargarBoletos = async () => {
  cargando.value = true;
  error.value = '';
  try {
    const response = await axios.get('/api/mis-boletos');
    ordenes.value = response.data;
  } catch (err) {
    error.value = err.response
      ? (err.response.data?.message || 'No se pudieron cargar tus boletos.')
      : 'Error de conexión con el servidor.';
  } finally {
    cargando.value = false;
  }
};

onMounted(() => {
  cargarBoletos();
});
</script>
