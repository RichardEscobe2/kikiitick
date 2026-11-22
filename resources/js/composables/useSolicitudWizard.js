import { computed, reactive } from 'vue';
import { MENSAJE_CORREO, PATRON_CORREO, PATRON_NOMBRE, PATRON_RFC, PATRON_TELEFONO } from './useSaneoFormulario';
import { validarPlano, contarCeldas } from '../utils/plano';

/**
 * Estado del alta de organizador (solicitud en 3 pasos), compartido entre «Datos fiscales» y «Recintos».
 * Singleton de módulo. El borrador (sin archivos) sobrevive a un refresco en sessionStorage.
 */
export const MAX_RECINTOS = 10;
export const TIPOS_DOCUMENTO = ['constancia_fiscal', 'identificacion_oficial', 'acta_constitutiva'];
const CLAVE = 'kikiitick_solicitud_borrador';

const datosVacios = () => ({
    razon_social: '', rfc: '', regimen_fiscal: '', domicilio_fiscal: '', codigo_postal_fiscal: '',
    representante_legal: '', telefono_contacto: '', correo_facturacion: '', descripcion: '',
});

// `hereda`: una ampliación con datos fiscales vigentes en el servidor (RN-26) no los captura ni los envía.
const estado = reactive({ datos: datosVacios(), recintos: [], datosListos: false, hereda: false });
const archivos = reactive({ constancia_fiscal: null, identificacion_oficial: null, acta_constitutiva: null });

const persistir = () => {
    try { sessionStorage.setItem(CLAVE, JSON.stringify({ datos: estado.datos, recintos: estado.recintos, datosListos: estado.datosListos, hereda: estado.hereda })); } catch { /* modo privado */ }
};
try {
    const previo = JSON.parse(sessionStorage.getItem(CLAVE) || 'null');
    if (previo?.datos) Object.assign(estado, { datos: { ...datosVacios(), ...previo.datos }, recintos: previo.recintos ?? [], datosListos: !!previo.datosListos, hereda: !!previo.hereda });
} catch { /* sin storage */ }

export function validarDatos(d, { exigirFiscales = true } = {}) {
    const e = {};
    if (!exigirFiscales) return e;
    if (!d.razon_social.trim()) e.razon_social = 'Escribe la razón social.';
    if (!d.rfc) e.rfc = 'Escribe el RFC.';
    else if (!PATRON_RFC.test(d.rfc)) e.rfc = 'El RFC debe tener 12 o 13 caracteres (letras mayúsculas y números).';
    if (!d.regimen_fiscal) e.regimen_fiscal = 'Elige el régimen fiscal.';
    if (!d.domicilio_fiscal.trim()) e.domicilio_fiscal = 'Escribe el domicilio fiscal.';
    if (!/^\d{5}$/.test(d.codigo_postal_fiscal)) e.codigo_postal_fiscal = 'El código postal debe tener 5 dígitos.';
    if (!d.representante_legal.trim()) e.representante_legal = 'Escribe el nombre del representante legal.';
    else if (!PATRON_NOMBRE.test(d.representante_legal)) e.representante_legal = 'Solo letras y espacios (sin números ni símbolos).';
    if (!PATRON_TELEFONO.test(d.telefono_contacto)) e.telefono_contacto = 'El teléfono debe tener exactamente 10 dígitos.';
    if (!PATRON_CORREO.test(d.correo_facturacion.trim())) e.correo_facturacion = MENSAJE_CORREO;

    return e;
}

export function validarRecinto(r) {
    const e = {};
    if (!r.nombre.trim()) e.nombre = 'Escribe el nombre del recinto.';
    else if (!PATRON_NOMBRE.test(r.nombre)) e.nombre = 'Solo letras y espacios (sin números ni símbolos).';
    if (!r.ubicacion.trim()) e.ubicacion = 'Escribe la ubicación.';
    const cap = Number(r.capacidad_declarada);
    if (!Number.isInteger(cap) || cap < 1 || cap > 100000) e.capacidad_declarada = 'El aforo debe ser un entero entre 1 y 100,000.';
    const errPlano = r.plano ? validarPlano({ ...r.plano, capacidad: cap }) : ['Genera el plano del recinto.'];
    if (errPlano.length) e.plano = errPlano[0];

    return e;
}

/** Cuerpo JSON del alta. Las celdas viajan en JSON (no multipart) para no chocar con `max_input_vars`. */
export function armarPayload(datos, recintos, { incluirFiscales = true } = {}) {
    const fiscales = incluirFiscales ? Object.fromEntries(Object.entries(datos).map(([k, v]) => [k, typeof v === 'string' ? v.trim() : v])) : {};

    return {
        ...fiscales,
        recintos: recintos.map((r) => ({
            nombre: r.nombre.trim(),
            ubicacion: r.ubicacion.trim(),
            ciudad: r.ciudad?.trim() || null,
            capacidad_declarada: Number(r.capacidad_declarada),
            tipo_escenario: r.plano.tipo_escenario,
            filas: r.plano.filas,
            columnas: r.plano.columnas,
            layout_json: r.plano.celdas,
        })),
    };
}

export function nuevoRecinto() {
    return { uid: Math.random().toString(36).slice(2, 9), nombre: '', ubicacion: '', ciudad: '', capacidad_declarada: '', filas: 10, asientosPorFila: 20, pasillos: '', plano: null, editadoAMano: false, dimensionesTocadas: false };
}

export function useSolicitudWizard() {
    const totalAforo = computed(() => estado.recintos.reduce((a, r) => a + (r.plano ? contarCeldas(r.plano.celdas).asiento : 0), 0));

    return {
        estado,
        archivos,
        totalAforo,
        guardar: persistir,
        agregarRecinto: () => { if (estado.recintos.length < MAX_RECINTOS) { estado.recintos.push({ ...nuevoRecinto(), tipo: 'frontal' }); persistir(); } },
        quitarRecinto: (uid) => { estado.recintos = estado.recintos.filter((r) => r.uid !== uid); persistir(); },
        /**
         * «Volver a aplicar» tras un rechazo: copia datos fiscales, descripción y recintos (con su plano) de la solicitud
         * cerrada al borrador, para corregir lo observado en lugar de capturar todo de nuevo. Los archivos se suben otra vez.
         */
        precargarDesde: (solicitud) => {
            estado.datos = { ...datosVacios(), ...Object.fromEntries(Object.keys(datosVacios()).map((k) => [k, solicitud[k] ?? ''])) };
            estado.datosListos = !!solicitud.rfc;
            estado.hereda = false;
            estado.recintos = (solicitud.recintos ?? []).slice(0, MAX_RECINTOS).map((r) => ({
                ...nuevoRecinto(),
                tipo: r.tipo_escenario ?? 'frontal',
                nombre: r.nombre ?? '', ubicacion: r.ubicacion ?? '', ciudad: r.ciudad ?? '', capacidad_declarada: r.capacidad_declarada ?? '',
                filas: Math.max(1, (r.filas ?? 2) - (r.tipo_escenario === 'centro' ? 0 : 1)), asientosPorFila: r.columnas ?? 20,
                dimensionesTocadas: true,
                plano: r.layout_json?.length ? { filas: r.filas, columnas: r.columnas, tipo_escenario: r.tipo_escenario, celdas: r.layout_json.map((c) => ({ fila: c.fila, columna: c.columna, tipo: c.tipo })) } : null,
                editadoAMano: true,
            }));
            for (const k of TIPOS_DOCUMENTO) archivos[k] = null;
            persistir();
        },
        reiniciar: () => {
            estado.datos = datosVacios(); estado.recintos = []; estado.datosListos = false; estado.hereda = false;
            for (const k of TIPOS_DOCUMENTO) archivos[k] = null;
            try { sessionStorage.removeItem(CLAVE); } catch { /* */ }
        },
    };
}
