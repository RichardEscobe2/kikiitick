import { reactive } from 'vue';

// Estado de la reserva activa (asientos apartados + vencimiento) compartido entre la
// pantalla del evento y la de pago. Singleton a nivel de módulo, igual que useAuth.
// Se respalda en sessionStorage para sobrevivir a un refresco; el backend sigue siendo
// la fuente de verdad (la reserva expira a los 5 min aunque aquí no se limpie).
const CLAVE = 'kikiitick_reserva_activa';
const DURACION_SEGUNDOS = 300;

const estado = reactive({ eventoId: null, asientos: [], expiraEn: 0 });

const guardar = () => {
  try { sessionStorage.setItem(CLAVE, JSON.stringify(estado)); } catch { /* modo privado */ }
};

const limpiar = () => {
  estado.eventoId = null;
  estado.asientos = [];
  estado.expiraEn = 0;
  try { sessionStorage.removeItem(CLAVE); } catch { /* modo privado */ }
};

try {
  const previo = JSON.parse(sessionStorage.getItem(CLAVE) || 'null');
  if (previo && previo.expiraEn > Date.now() && Array.isArray(previo.asientos)) {
    Object.assign(estado, previo);
  } else if (previo) {
    sessionStorage.removeItem(CLAVE);
  }
} catch { /* sin storage: arranca vacío */ }

export function useReserva() {
  const iniciar = (eventoId, asientos) => {
    estado.eventoId = Number(eventoId);
    estado.asientos = asientos.map((a) => ({ ...a }));
    estado.expiraEn = Date.now() + DURACION_SEGUNDOS * 1000;
    guardar();
  };

  /** ¿Hay una reserva vigente para este evento? */
  const vigentePara = (eventoId) =>
    estado.eventoId === Number(eventoId) && estado.expiraEn > Date.now() && estado.asientos.length > 0;

  const segundosRestantes = () => Math.max(0, Math.ceil((estado.expiraEn - Date.now()) / 1000));

  return { reserva: estado, iniciar, limpiar, vigentePara, segundosRestantes };
}
