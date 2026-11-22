import { computed, ref } from 'vue';

/**
 * Campana de la plataforma (RF-25). Singleton de módulo: el Navbar la monta y consulta al iniciar sesión y cada 60 s
 * mientras la pestaña está visible. El servidor es la fuente de verdad del contador de no leídas.
 */
const items = ref([]);
const noLeidas = ref(0);
const cargando = ref(false);
const INTERVALO_MS = 60_000;
let temporizador = null;
let consumidores = 0;

export function useNotificaciones(api) {
  async function cargar() {
    cargando.value = true;
    try {
      const r = await api.get('/api/notificaciones', { silencioso: true });
      items.value = r.data ?? [];
      noLeidas.value = r.no_leidas ?? 0;
    } catch { /* la campana nunca interrumpe la pantalla */ } finally {
      cargando.value = false;
    }
  }

  async function marcarLeida(id) {
    const n = items.value.find((x) => x.id === id);
    if (n && !n.leida) { n.leida = true; noLeidas.value = Math.max(0, noLeidas.value - 1); }
    try { const r = await api.post(`/api/notificaciones/${id}/leida`, {}, { silencioso: true }); noLeidas.value = r.no_leidas ?? noLeidas.value; } catch { /* se corrige en la siguiente consulta */ }
  }

  async function marcarTodas() {
    items.value.forEach((n) => { n.leida = true; });
    noLeidas.value = 0;
    try { await api.post('/api/notificaciones/leer-todas', {}, { silencioso: true }); } catch { /* idem */ }
  }

  const alCambiarVisibilidad = () => { if (document.visibilityState === 'visible') cargar(); };

  /** Empieza a consultar (varios consumidores comparten un único temporizador). */
  function iniciar() {
    consumidores++;
    if (temporizador !== null) return;
    cargar();
    temporizador = setInterval(() => { if (document.visibilityState === 'visible') cargar(); }, INTERVALO_MS);
    document.addEventListener('visibilitychange', alCambiarVisibilidad);
  }

  function detener() {
    consumidores = Math.max(0, consumidores - 1);
    if (consumidores > 0) return;
    clearInterval(temporizador);
    temporizador = null;
    document.removeEventListener('visibilitychange', alCambiarVisibilidad);
    items.value = [];
    noLeidas.value = 0;
  }

  return { items, noLeidas, cargando, hayNoLeidas: computed(() => noLeidas.value > 0), cargar, marcarLeida, marcarTodas, iniciar, detener };
}
