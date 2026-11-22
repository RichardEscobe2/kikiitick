import { computed, reactive, ref } from 'vue';

/**
 * Reserva activa del usuario (asientos apartados + vencimiento), compartida por la pantalla del evento, el pago
 * y el banner global. Singleton de módulo, igual que `useAuth`.
 *
 * La VERDAD es el servidor (`GET /api/boletos/reserva-activa`, RN-05): `sincronizar()` la trae y la refleja, de
 * modo que una pestaña nueva, otro navegador o un inicio de sesión posterior ven la misma reserva.
 * `sessionStorage` solo es caché de arranque instantáneo. Un único temporizador de 1 s (compartido, y solo
 * mientras hay reserva) alimenta `vigentePara`/`segundosRestantes` y limpia la reserva vencida.
 */
const CLAVE = 'kikiitick_reserva_activa';
const DURACION_SEGUNDOS = 300;

const estado = reactive({ eventoId: null, eventoTitulo: '', asientos: [], expiraEn: 0 });
const ahora = ref(Date.now());
/** Marca de tiempo de la última reserva que VENCIÓ por tiempo (no la que se limpió a mano): el banner la usa para avisar. */
const expiradaEn = ref(0);
let ticker = null;

const guardar = () => {
  try { sessionStorage.setItem(CLAVE, JSON.stringify(estado)); } catch { /* modo privado */ }
};

const detenerTicker = () => { clearInterval(ticker); ticker = null; };

const limpiar = () => {
  estado.eventoId = null;
  estado.eventoTitulo = '';
  estado.asientos = [];
  estado.expiraEn = 0;
  detenerTicker();
  try { sessionStorage.removeItem(CLAVE); } catch { /* modo privado */ }
};

const arrancarTicker = () => {
  if (ticker !== null || estado.expiraEn <= Date.now()) return;
  ahora.value = Date.now();
  ticker = setInterval(() => {
    ahora.value = Date.now();
    if (estado.expiraEn <= ahora.value) { expiradaEn.value = Date.now(); limpiar(); }   // venció: el servidor ya liberó los asientos
  }, 1000);
};

try {
  const previo = JSON.parse(sessionStorage.getItem(CLAVE) || 'null');
  if (previo && previo.expiraEn > Date.now() && Array.isArray(previo.asientos)) {
    Object.assign(estado, { eventoTitulo: '', ...previo });
    arrancarTicker();
  } else if (previo) {
    sessionStorage.removeItem(CLAVE);
  }
} catch { /* sin storage: arranca vacío */ }

export function useReserva() {
  /** Reserva recién hecha por este cliente (el plazo es el contrato de 5 min; `sincronizar` lo afina con el servidor). */
  const iniciar = (eventoId, asientos, eventoTitulo = '') => {
    estado.eventoId = Number(eventoId);
    estado.eventoTitulo = eventoTitulo;
    estado.asientos = asientos.map((a) => ({ ...a }));
    estado.expiraEn = Date.now() + DURACION_SEGUNDOS * 1000;
    guardar();
    arrancarTicker();
  };

  /**
   * Trae la reserva vigente del servidor. Con `data: null` limpia; si la red falla conserva lo que haya
   * (el servidor sigue siendo quien decide al pagar).
   * @param {{ get: Function }} api cliente de `useApi`
   */
  const sincronizar = async (api) => {
    try {
      const { data } = await api.get('/api/boletos/reserva-activa', { silencioso: true });
      if (!data) { limpiar(); return null; }
      estado.eventoId = Number(data.evento_id);
      estado.eventoTitulo = data.evento_titulo ?? '';
      estado.asientos = data.asientos ?? [];
      // Los segundos restantes vienen del servidor: elimina el desfase entre el reloj del cliente y el del servidor.
      estado.expiraEn = Date.now() + Number(data.segundos_restantes) * 1000;
      guardar();
      arrancarTicker();

      return estado;
    } catch {
      return null;
    }
  };

  /** ¿Hay una reserva vigente para este evento? (reactivo con el reloj compartido) */
  const vigentePara = (eventoId) => {
    void ahora.value;

    return estado.eventoId === Number(eventoId) && estado.expiraEn > Date.now() && estado.asientos.length > 0;
  };

  const segundosRestantes = () => { void ahora.value; return Math.max(0, Math.ceil((estado.expiraEn - Date.now()) / 1000)); };

  /** Reserva vigente de cualquier evento (la usa el banner global). */
  const vigente = computed(() => { void ahora.value; return estado.eventoId !== null && estado.expiraEn > Date.now() && estado.asientos.length > 0; });

  return { reserva: estado, iniciar, sincronizar, limpiar, vigentePara, vigente, segundosRestantes, expiradaEn };
}
