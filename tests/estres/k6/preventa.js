// Carga de preventa: cartelera, ficha, mapa y disputa de butacas.  ola3.sh k6 preventa.js -e VUS=200
import http from 'k6/http';
import { sleep } from 'k6';
import { Counter } from 'k6/metrics';
import { SharedArray } from 'k6/data';
import { BASE, contar, publico, conSesion, porNombre, resumen } from './comun.js';

const VUS = Number(__ENV.VUS || 200);
const SUBIDA = __ENV.SUBIDA || '45s';
const MESETA = __ENV.MESETA || '3m';
const datos = JSON.parse(open('/res/datos.json'));
const compradores = new SharedArray('compradores', () => JSON.parse(open('/res/datos.json')).compradores);
const eventos = ['preventa1', 'preventa2', 'preventa3', 'preventa4'].map((k) => datos.eventos[k]);

const reservasOk = new Counter('reservas_ok');
const conflictos = new Counter('reservas_conflicto');
const ordenes = new Counter('ordenes_creadas');

export const options = {
    insecureSkipTLSVerify: true,
    noConnectionReuse: false,
    summaryTrendStats: ['count', 'med', 'p(95)', 'p(99)', 'max'],
    scenarios: { preventa: { executor: 'ramping-vus', startVUs: 0, gracefulRampDown: '10s', stages: [{ duration: SUBIDA, target: VUS }, { duration: MESETA, target: VUS }] } },
    thresholds: porNombre(['pagina', 'cartelera', 'ficha', 'mapa', 'reserva_activa', 'reservar', 'comprar']),
};

const azar = (a, b) => a + Math.random() * (b - a);

export default function () {
    const yo = compradores[(__VU - 1) % compradores.length];
    const evento = eventos[Math.floor(Math.random() * eventos.length)];
    if (__ITER === 0) contar(http.get(`${BASE}/`, { tags: { name: 'pagina' } }));
    contar(http.get(`${BASE}/api/eventos`, publico('cartelera')));
    sleep(azar(2, 5));
    contar(http.get(`${BASE}/api/eventos/${evento}`, publico('ficha')));
    const mapa = contar(http.get(`${BASE}/api/eventos/${evento}/mapa`, publico('mapa')));
    if (mapa.status !== 200) { sleep(azar(3, 6)); return; }
    const libres = mapa.json('asientos').filter((a) => a.estatus === 'disponible');
    sleep(azar(3, 8)); // elegir butacas

    if (libres.length) {
        const cuantas = 1 + Math.floor(Math.random() * 3);
        // La mitad va a por las mejores butacas: ahí está la disputa real de una preventa.
        const zona = Math.random() < 0.5 ? libres.slice(0, 40) : libres;
        const ids = [...new Set(Array.from({ length: cuantas }, () => zona[Math.floor(Math.random() * zona.length)].id))];
        const r = contar(http.post(`${BASE}/api/boletos/reservar`, JSON.stringify({ evento_id: evento, asiento_ids: ids }), conSesion(yo, 'reservar', [200, 422])));
        if (r.status === 200) {
            reservasOk.add(1);
            contar(http.get(`${BASE}/api/boletos/reserva-activa`, conSesion(yo, 'reserva_activa')));
            sleep(azar(2, 6));
            if (Math.random() < 0.4) {
                const c = contar(http.post(`${BASE}/api/boletos/comprar`, JSON.stringify({ evento_id: evento, asiento_ids: ids, metodo_pago: 'tarjeta' }), conSesion(yo, 'comprar', [201, 422])));
                if (c.status === 201) ordenes.add(1);
            }
        } else if (r.status === 422) conflictos.add(1);
    }
    sleep(azar(4, 10));
}

export function handleSummary(data) {
    return resumen(__ENV.SALIDA || `preventa_${VUS}`, data);
}
