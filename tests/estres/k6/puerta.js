// Puerta: (1) varios dispositivos leen A LA VEZ el mismo boleto; (2) lectura continua de boletos distintos.
// Cada dispositivo es una cuenta de acceso con su propia dirección.   ola3.sh k6 puerta.js
import http from 'k6/http';
import exec from 'k6/execution';
import { Counter } from 'k6/metrics';
import { BASE, contar, conSesion, porNombre, resumen } from './comun.js';

const datos = JSON.parse(open('/res/datos.json'));
const POR_BOLETO = Number(__ENV.POR_BOLETO || 6);
const REPETIDOS = Number(__ENV.REPETIDOS || 150);   // boletos disputados
const CONTINUOS = Number(__ENV.CONTINUOS || 1200);  // boletos distintos
const admisiones = new Counter('admisiones');
const yaUsado = new Counter('rechazos_ya_usado');

export const options = {
    insecureSkipTLSVerify: true,
    summaryTrendStats: ['count', 'med', 'p(95)', 'p(99)', 'max'],
    scenarios: {
        carrera: { executor: 'constant-arrival-rate', exec: 'carrera', rate: 24, timeUnit: '1s', duration: `${Math.ceil((REPETIDOS * POR_BOLETO) / 24)}s`, preAllocatedVUs: 30, maxVUs: 30 },
        continua: { executor: 'constant-arrival-rate', exec: 'continua', rate: 25, timeUnit: '1s', duration: `${Math.ceil(CONTINUOS / 25)}s`, preAllocatedVUs: 30, maxVUs: 30, startTime: `${Math.ceil((REPETIDOS * POR_BOLETO) / 24) + 65}s` },
    },
    thresholds: porNombre(['validar_disputado', 'validar_continuo']),
};

function leer(boleto, nombre) {
    const yo = datos.escaneres[(__VU - 1) % datos.escaneres.length];
    const r = contar(http.post(`${BASE}/api/accesos/validar`, JSON.stringify({ codigo: boleto.t, evento_id: boleto.e }), conSesion(yo, nombre, [200, 409])));
    if (r.status === 200) admisiones.add(1);
    if (r.status === 409 && r.json('resultado') === 'ya_utilizado') yaUsado.add(1);
}

export function carrera() {
    const i = Math.floor(exec.scenario.iterationInTest / POR_BOLETO);
    if (i < REPETIDOS) leer(datos.boletos[i], 'validar_disputado');
}

export function continua() {
    const i = REPETIDOS + exec.scenario.iterationInTest;
    if (i < REPETIDOS + CONTINUOS && i < datos.boletos.length) leer(datos.boletos[i], 'validar_continuo');
}

export function handleSummary(data) {
    return resumen('puerta', data);
}
