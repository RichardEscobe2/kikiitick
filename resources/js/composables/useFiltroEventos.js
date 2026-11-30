import { computed, ref, watch } from 'vue';

/**
 * Búsqueda, filtro de estatus, vista (lista/cuadrícula) y agrupación por recinto de la lista de eventos (O-06).
 * Puro y sin DOM: `query`/`reemplazar` vienen del router (búsqueda y estatus viven en la URL) y la vista se recuerda
 * en localStorage. «En venta» es el estatus interno `activo`.
 */
import { permitePreferencias } from './useConsentimiento';
export const CLAVE_VISTA = 'kikiitick_org_events_view';
const CLAVE_ANTERIOR = 'kikiitick.eventos.vista';
export const ESTATUS_FILTRO = [['', 'Todos'], ['borrador', 'Borrador'], ['activo', 'En venta'], ['finalizado', 'Finalizado'], ['cancelado', 'Cancelado']];

const normalizar = (t) => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
const leerVista = () => { try { return (localStorage.getItem(CLAVE_VISTA) ?? localStorage.getItem(CLAVE_ANTERIOR)) === 'cuadricula' ? 'cuadricula' : 'lista'; } catch { return 'lista'; } };

export function useFiltroEventos(eventos, { query = {}, reemplazar = () => {} } = {}) {
    const q = ref(String(query.q ?? ''));
    const estatus = ref(ESTATUS_FILTRO.some(([v]) => v === query.estatus) ? String(query.estatus ?? '') : '');
    const vista = ref(leerVista());

    watch(vista, (v) => { if (!permitePreferencias()) return; try { localStorage.setItem(CLAVE_VISTA, v); } catch { /* modo privado */ } });
    watch([q, estatus], () => reemplazar({ ...(q.value.trim() ? { q: q.value.trim() } : {}), ...(estatus.value ? { estatus: estatus.value } : {}) }));

    const filtrados = computed(() => {
        const t = normalizar(q.value);

        return eventos.value.filter((e) => (!estatus.value || e.estatus === estatus.value) && (!t || normalizar(e.titulo).includes(t) || normalizar(e.teatro?.nombre).includes(t)));
    });

    /** Secciones por recinto (orden alfabético); dentro, por fecha ascendente; finalizados y cancelados al final. */
    const grupos = computed(() => {
        const mapa = new Map();
        for (const e of filtrados.value) {
            const nombre = e.teatro?.nombre ?? 'Sin recinto';
            if (!mapa.has(nombre)) mapa.set(nombre, []);
            mapa.get(nombre).push(e);
        }
        const rango = (e) => ({ finalizado: 1, cancelado: 2 }[e.estatus] ?? 0);

        return [...mapa.entries()]
            .sort(([a], [b]) => a.localeCompare(b, 'es'))
            .map(([recinto, lista]) => ({ recinto, eventos: [...lista].sort((a, b) => rango(a) - rango(b) || new Date(a.fecha_hora) - new Date(b.fecha_hora)) }));
    });

    const hayFiltros = computed(() => !!q.value.trim() || !!estatus.value);
    const limpiar = () => { q.value = ''; estatus.value = ''; };

    return { q, estatus, vista, filtrados, grupos, hayFiltros, limpiar };
}
