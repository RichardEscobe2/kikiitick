import http from 'k6/http';
import { Counter } from 'k6/metrics';

export const BASE = 'https://ola3.kikiitick.test';
export const errores5xx = new Counter('respuestas_5xx');
export const limitadas = new Counter('respuestas_429');
export const sinRespuesta = new Counter('sin_respuesta');

export function contar(r) {
    if (r.status >= 500) errores5xx.add(1, { name: r.request.tags?.name || 'otra' });
    if (r.status === 429) limitadas.add(1);
    if (r.status === 0) sinRespuesta.add(1);
    return r;
}

export function publico(nombre) {
    return { headers: { Accept: 'application/json' }, tags: { name: nombre }, timeout: '30s' };
}

export function conSesion(s, nombre, esperados = [200, 201]) {
    http.cookieJar().clear(BASE);
    return {
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', Cookie: s.c, 'X-XSRF-TOKEN': s.x, Referer: BASE + '/', Origin: BASE },
        tags: { name: nombre }, timeout: '30s', responseCallback: http.expectedStatuses(...esperados),
    };
}

/** Un submétrico por nombre y estadística, para que aparezcan en el resumen. */
export function porNombre(nombres) {
    const t = {};
    for (const n of nombres) t[`http_req_duration{name:${n}}`] = ['max>=0'];
    return t;
}

export function resumen(archivo, data) {
    return { [`/res/${archivo}.json`]: JSON.stringify(data.metrics, null, 1), stdout: tabla(data) };
}

function tabla(data) {
    const f = (v) => (v === undefined ? '-' : v.toFixed(0));
    let s = 'petición                      n      p50     p95     p99     máx  (ms)\n';
    for (const [k, m] of Object.entries(data.metrics)) {
        const x = k.match(/^http_req_duration\{name:(.+)\}$/);
        if (x) s += `${x[1].padEnd(24)} ${String(m.values.count).padStart(7)} ${f(m.values.med).padStart(8)} ${f(m.values['p(95)']).padStart(7)} ${f(m.values['p(99)']).padStart(7)} ${f(m.values.max).padStart(7)}\n`;
    }
    for (const k of ['http_reqs', 'iterations', 'respuestas_5xx', 'respuestas_429', 'sin_respuesta', 'reservas_ok', 'reservas_conflicto', 'ordenes_creadas', 'admisiones', 'rechazos_ya_usado']) {
        const m = data.metrics[k];
        if (m) s += `${k}: ${m.values.count}${m.values.rate ? ` (${m.values.rate.toFixed(1)}/s)` : ''}\n`;
    }
    return s;
}
