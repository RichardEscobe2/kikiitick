import { reactive, readonly } from 'vue';
import router from '../router';

/**
 * Guía interactiva de 6 pasos para el organizador: solo recorre y explica, nunca crea ni cambia nada. Cada paso
 * señala un elemento real de la interfaz (ver `data-tour` en las vistas) y puede llevar a otra ruta.
 */
export const PASOS_TOUR_ORGANIZADOR = [
  {
    ruta: 'DashboardOrganizador',
    selector: '[data-tour="kpis"]',
    titulo: 'Dashboard y KPIs',
    texto: 'Aquí ves en tiempo real tus ingresos brutos y netos (ya sin comisiones de la plataforma), la ocupación por evento y el desempeño por canal: en línea frente a taquilla.',
  },
  {
    ruta: 'OrganizadorRecintos',
    selector: '[data-tour="recintos-lista"]',
    titulo: 'Mis recintos',
    texto: 'Aquí administras los recintos aprobados en tu suscripción. Puedes editar la distribución del plano (butacas, pasillos y escenario 2D o 360°) antes de publicar un evento.',
  },
  {
    ruta: 'OrganizadorRecintos',
    selector: '[data-tour="solicitar-ampliacion"], [data-testid="accion-barra"]',
    titulo: 'Solicitar ampliación',
    texto: 'Tus datos fiscales y tu expediente ya están verificados: no repites el registro. Solo envías el plano del recinto nuevo para una cotización rápida.',
  },
  {
    ruta: 'OrganizadorEventos',
    selector: '[data-tour="eventos-lista"]',
    titulo: 'Eventos, zonas y tarifas',
    texto: 'Aquí creas funciones sobre tus recintos aprobados, delimitas zonas con tarifas diferenciadas, controlas el aforo y publicas la venta al público.',
  },
  {
    ruta: 'OrganizadorTaquillas',
    selector: '[data-tour="taquillas"], [data-testid="taquillas-movil"]',
    titulo: 'Taquillas, cajeros y corte de caja',
    texto: 'Da de alta cajas físicas, asigna cajeros para la venta presencial sin cargo por servicio y haz el corte de caja diario, conciliando el efectivo contra lo registrado en el sistema.',
  },
  {
    ruta: 'OrganizadorPersonalAcceso',
    selector: '[data-tour="personal-acceso"]',
    titulo: 'Personal de acceso (QR)',
    texto: 'Aquí asignas cuentas exclusivas de escaneo QR para validar boletos de un solo uso en la entrada del recinto, sin permisos de venta ni de edición.',
  },
];

// Estado de módulo: un único tour activo sin importar cuántos componentes lo consulten (mismo patrón que useAuth).
const estado = reactive({ activo: false, paso: 0 });

const clave = (idUsuario) => `kikiitick_tour_organizador_seen_${idUsuario}`;

function yaVisto(idUsuario) {
  try {
    return localStorage.getItem(clave(idUsuario)) === '1';
  } catch {
    return true; // sin localStorage (modo privado, etc.): no se interrumpe la demo con un tour que no se puede recordar
  }
}

function marcarVisto(idUsuario) {
  try {
    localStorage.setItem(clave(idUsuario), '1');
  } catch {
    /* no hay dónde recordarlo: el tour simplemente no se repite dentro de esta misma sesión */
  }
}

async function irAPaso(indice) {
  const destino = PASOS_TOUR_ORGANIZADOR[indice]?.ruta;
  if (destino && router.currentRoute.value.name !== destino) await router.push({ name: destino });
}

export function useOrganizadorTour() {
  const iniciar = async () => {
    estado.paso = 0;
    estado.activo = true;
    await irAPaso(0);
  };

  // Al terminar (Finalizar u Omitir) siempre se regresa al Dashboard, el punto de partida natural del panel.
  const cerrar = async (idUsuario) => {
    estado.activo = false;
    if (idUsuario) marcarVisto(idUsuario);
    if (router.currentRoute.value.name !== 'DashboardOrganizador') await router.push({ name: 'DashboardOrganizador' });
  };

  const siguiente = async (idUsuario) => {
    if (estado.paso >= PASOS_TOUR_ORGANIZADOR.length - 1) {
      await cerrar(idUsuario);

      return;
    }
    estado.paso += 1;
    await irAPaso(estado.paso);
  };

  const atras = async () => {
    if (estado.paso <= 0) return;
    estado.paso -= 1;
    await irAPaso(estado.paso);
  };

  /** Se llama al resolver la sesión: abre el tour solo la primera vez de cada organizador, nunca en pruebas automatizadas. */
  const autoiniciar = (idUsuario) => {
    if (!idUsuario || yaVisto(idUsuario)) return;
    if (typeof navigator !== 'undefined' && navigator.webdriver) return;
    iniciar();
  };

  return { estado: readonly(estado), pasos: PASOS_TOUR_ORGANIZADOR, iniciar, cerrar, siguiente, atras, autoiniciar };
}
