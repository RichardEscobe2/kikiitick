import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';

const api = { get: vi.fn(), post: vi.fn() };
const push = vi.fn();
const replace = vi.fn();
const ruta = vi.hoisted(() => ({ query: {} }));
const user = ref({ id: 1, rol: 'cliente' });
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('../../composables/useAuth', () => ({ useAuth: () => ({ user }) }));
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { id: '9' }, query: ruta.query }), useRouter: () => ({ push, replace }) }));

import { useSolicitudWizard } from '../../composables/useSolicitudWizard';
import { generarPlano } from '../../utils/plano';
import AceptacionCotizacion from '../../Components/solicitud/AceptacionCotizacion.vue';
import DocumentosSolicitud from '../../Components/solicitud/DocumentosSolicitud.vue';
import MiSolicitud from '../solicitud/MiSolicitud.vue';
import PasoDatosFiscales from '../solicitud/PasoDatosFiscales.vue';
import PasoRecintos from '../solicitud/PasoRecintos.vue';

const stubs = { RouterLink: { props: ['to'], template: '<a><slot /></a>' }, teleport: true };
const FISCALES = { razon_social: 'Eventos SA', rfc: 'EVE010101AB1', regimen_fiscal: '601', domicilio_fiscal: 'Calle 1', codigo_postal_fiscal: '06000', representante_legal: 'Ana Lopez', telefono_contacto: '5512345678', correo_facturacion: 'f@e.com', descripcion: '' };

beforeEach(() => {
    vi.clearAllMocks();
    useSolicitudWizard().reiniciar();
    user.value = { id: 1, rol: 'cliente' };
    api.get.mockResolvedValue({ regimenes_fiscales: [{ clave: '601', descripcion: 'General' }] });
});

describe('PasoDatosFiscales', () => {
    it('sin datos muestra un error por campo y no avanza', async () => {
        const w = mount(PasoDatosFiscales, { global: { stubs } });
        await flushPromises();
        await w.find('form').trigger('submit');
        expect(w.findAll('[role="alert"]').length).toBeGreaterThanOrEqual(7);
        expect(push).not.toHaveBeenCalled();
    });

    it('con datos válidos avanza a recintos y filtra teléfono/RFC mientras escribe', async () => {
        const w = mount(PasoDatosFiscales, { global: { stubs } });
        await flushPromises();
        const { estado } = useSolicitudWizard();
        Object.assign(estado.datos, FISCALES);
        await w.find('input[maxlength="10"]').setValue('55-12ab345678');
        expect(estado.datos.telefono_contacto).toBe('5512345678');
        await w.find('form').trigger('submit');
        expect(push).toHaveBeenCalledWith({ name: 'SolicitudRecintos' });
        expect(estado.datosListos).toBe(true);
    });

    it('un organizador con datos vigentes los ve en solo lectura y continúa sin capturarlos (RN-26)', async () => {
        user.value = { id: 1, rol: 'organizador' };
        api.get.mockImplementation(async (url) => (url.includes('datos-fiscales-vigentes') ? { data: { datos: { razon_social: 'Eventos SA', rfc: 'EVE010101AB1' }, origen: {} } } : { regimenes_fiscales: [] }));
        const w = mount(PasoDatosFiscales, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="datos-vigentes"]').text()).toContain('EVE010101AB1');
        expect(w.find('[data-testid="docs-heredados"]').text()).toContain('Documentos legales cubiertos');
        expect(w.find('input.field').exists()).toBe(false);
        await w.find('form').trigger('submit');
        expect(push).toHaveBeenCalledWith({ name: 'SolicitudRecintos' });
        expect(useSolicitudWizard().estado.hereda).toBe(true);
    });

    it('un organizador sin datos fiscales los captura (requeridos) y nunca llega al paso 2 vacío', async () => {
        user.value = { id: 1, rol: 'organizador' };
        api.get.mockImplementation(async (url) => (url.includes('datos-fiscales-vigentes') ? { data: null } : { regimenes_fiscales: [] }));
        const w = mount(PasoDatosFiscales, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="sin-datos-fiscales"]').text()).toContain('No encontramos tus datos fiscales');
        await w.find('form').trigger('submit');
        expect(push).not.toHaveBeenCalled();
        expect(w.text()).toContain('Escribe la razón social');
    });
});

describe('PasoRecintos', () => {
    const prepararRecinto = () => {
        const wz = useSolicitudWizard();
        Object.assign(wz.estado.datos, FISCALES);
        wz.estado.datosListos = true;
        wz.agregarRecinto();
        Object.assign(wz.estado.recintos[0], { nombre: 'Arena Norte', ubicacion: 'CDMX', capacidad_declarada: 100, plano: generarPlano({ tipo: 'frontal', filas: 5, asientosPorFila: 10 }) });
        return wz;
    };

    it('sin pasar por el paso 1 regresa a datos fiscales', async () => {
        mount(PasoRecintos, { global: { stubs } });
        await flushPromises();
        expect(replace).toHaveBeenCalledWith({ name: 'SolicitudNueva' });
    });

    it('cuenta el aforo del plano y avisa si supera lo declarado', async () => {
        const wz = prepararRecinto();
        wz.estado.recintos[0].capacidad_declarada = 20;
        const w = mount(PasoRecintos, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="aforo-total"]').text()).toContain('50');
        await w.find('form').trigger('submit');
        expect(w.text()).toMatch(/supera el aforo máximo/);
        expect(api.post).not.toHaveBeenCalled();
    });

    it('«Volver a datos fiscales» es un botón secundario con flecha, de la misma altura que «Enviar solicitud»', async () => {
        prepararRecinto();
        const w = mount(PasoRecintos, { global: { stubs } });
        await flushPromises();
        const volver = w.findAll('a').find((a) => a.text().includes('Volver a datos fiscales'));
        expect(volver.classes()).toContain('btn-secondary');
        expect(volver.classes()).not.toContain('btn-ghost');
        expect(volver.find('svg').exists()).toBe(true);
        const enviarBtn = w.find('button[type="submit"]');
        const py = (el) => el.classes().find((c) => /^py-/.test(c));
        expect(py(volver)).toBe(py(enviarBtn));
    });

    it('el aforo máximo se pide primero y el plano se redibuja al cambiar filas o asientos, sin pulsar botones', async () => {
        vi.useFakeTimers();
        try {
            prepararRecinto();
            const w = mount(PasoRecintos, { global: { stubs } });
            await flushPromises();
            const primero = w.find('[data-testid="recinto"] input');
            expect(primero.attributes('data-testid')).toBe('aforo-maximo');
            expect(w.find('[data-testid="aforo-recinto"]').text()).toBe('50 de 100 asientos');

            await w.find('input[max="26"]').setValue('4');     // filas
            await w.find('input[max="40"]').setValue('10');    // asientos por fila
            vi.advanceTimersByTime(300);
            await flushPromises();
            expect(w.find('[data-testid="aforo-recinto"]').text()).toBe('40 de 100 asientos');
        } finally {
            vi.useRealTimers();
        }
    });

    it('con ediciones manuales aparece el aviso (sin regenerar) y «Mantener plano actual» lo cierra', async () => {
        vi.useFakeTimers();
        try {
            const wz = prepararRecinto();
            wz.estado.recintos[0].editadoAMano = true;
            const w = mount(PasoRecintos, { global: { stubs } });
            await flushPromises();
            await w.find('input[max="26"]').setValue('3');
            vi.advanceTimersByTime(300);
            await flushPromises();
            expect(w.find('[data-testid="aviso-regenerar"]').text()).toContain('Regenerar descartará los cambios manuales');
            expect(w.find('[data-testid="aforo-recinto"]').text()).toBe('50 de 100 asientos');
            await w.find('[data-testid="mantener"]').trigger('click');
            expect(w.find('[data-testid="aviso-regenerar"]').exists()).toBe(false);
        } finally {
            vi.useRealTimers();
        }
    });

    it('si el plano excede el aforo muestra el exceso y «Ajustar al aforo» lo corrige y desbloquea el envío', async () => {
        const wz = prepararRecinto();
        wz.estado.recintos[0].capacidad_declarada = 20;
        const w = mount(PasoRecintos, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="aviso-excede"]').text()).toMatch(/50 asientos y el aforo máximo es 20/);
        await w.find('[data-testid="ajustar-aforo"]').trigger('click');
        expect(w.find('[data-testid="aforo-recinto"]').text()).toBe('20 de 20 asientos');
        expect(w.find('[data-testid="aviso-excede"]').exists()).toBe(false);
        expect(wz.estado.recintos[0].capacidad_declarada).toBe(20);
        expect(wz.estado.recintos[0].plano.filas).toBe(6);
    });

    it('envía la solicitud en JSON, sube los documentos aparte y va a Mi solicitud', async () => {
        const wz = prepararRecinto();
        wz.archivos.constancia_fiscal = new File(['x'], 'c.pdf', { type: 'application/pdf' });
        api.post.mockImplementation(async (url) => (url === '/api/solicitud-organizador' ? { solicitud: { id: 9 } } : {}));
        const w = mount(PasoRecintos, { global: { stubs } });
        await flushPromises();
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(api.post).not.toHaveBeenCalled();   // primero la confirmación con el resumen
        expect(w.find('[data-testid="n-recintos"]').text()).toBe('1 recinto');
        expect(w.find('[data-testid="total-asientos"]').text()).toBe('50');
        await w.find('[data-testid="confirmar-envio-si"]').trigger('click');
        await flushPromises();
        const [url, cuerpo] = api.post.mock.calls[0];
        expect(url).toBe('/api/solicitud-organizador');
        expect(cuerpo.rfc).toBe('EVE010101AB1');
        expect(cuerpo.recintos[0].layout_json).toHaveLength(60);
        expect(api.post.mock.calls[1][0]).toBe('/api/solicitudes-organizador/9/documentos');
        expect(api.post.mock.calls[1][1]).toBeInstanceOf(FormData);
        expect(push).toHaveBeenCalledWith({ name: 'MiSolicitud', params: { id: 9 }, query: {} });
        expect(useSolicitudWizard().estado.recintos).toHaveLength(0);
    });

    const enviarCon = async (archivos, alSubir) => {
        const wz = prepararRecinto();
        Object.assign(wz.archivos, archivos);
        api.post.mockImplementation(async (url, cuerpo) => (url === '/api/solicitud-organizador' ? { solicitud: { id: 9 } } : alSubir(cuerpo)));
        const w = mount(PasoRecintos, { global: { stubs } });
        await flushPromises();
        await w.find('form').trigger('submit');
        await flushPromises();
        await w.find('[data-testid="confirmar-envio-si"]').trigger('click');
        await flushPromises();

        return w;
    };
    const pdf = (nombre) => new File(['x'], nombre, { type: 'application/pdf' });
    const DOS = () => ({ constancia_fiscal: pdf('constancia.pdf'), identificacion_oficial: pdf('ine.pdf'), acta_constitutiva: pdf('acta.pdf') });
    const enviados = () => api.post.mock.calls.filter(([url]) => url.endsWith('/documentos')).map(([, fd]) => [fd.get('tipo'), fd.get('archivo').name]);
    const estados = (w) => w.findAll('[data-testid="fila-subida"]').map((f) => f.attributes('data-estado'));

    it('envía todos los documentos, cada uno con su propio archivo', async () => {
        await enviarCon(DOS(), async () => ({}));
        expect(enviados()).toEqual([['constancia_fiscal', 'constancia.pdf'], ['identificacion_oficial', 'ine.pdf'], ['acta_constitutiva', 'acta.pdf']]);
        expect(push).toHaveBeenCalledWith({ name: 'MiSolicitud', params: { id: 9 }, query: {} });
    });

    it('si alguno falla NO avanza: dice cuál y por qué, y «Reintentar» solo reenvía los fallidos', async () => {
        let falla = true;
        const w = await enviarCon(DOS(), async (fd) => {
            if (falla && fd.get('tipo') !== 'identificacion_oficial') throw Object.assign(new Error('x'), { status: 422, errores: { archivo: ['El servidor no recibió el archivo completo.'] } });

            return {};
        });
        expect(push).not.toHaveBeenCalled();
        expect(estados(w)).toEqual(['error', 'subido', 'error']);
        expect(w.text()).toContain('El servidor no recibió el archivo completo.');
        expect(w.find('[data-testid="subida-incompleta"]').text()).toContain('No se subieron 2 documentos');
        expect(w.text()).toContain('constancia.pdf');
        api.post.mockClear();
        falla = false;
        await w.find('[data-testid="reintentar-subida"]').trigger('click');
        await flushPromises();
        expect(enviados().map(([t]) => t)).toEqual(['constancia_fiscal', 'acta_constitutiva']);
        expect(push).toHaveBeenCalledWith({ name: 'MiSolicitud', params: { id: 9 }, query: {} });
    });

    it('continuar sin los fallidos es una decisión explícita y se avisa en la solicitud', async () => {
        const w = await enviarCon({ constancia_fiscal: pdf('c.pdf') }, async () => { throw new Error('Sin conexión.'); });
        expect(push).not.toHaveBeenCalled();
        await w.find('[data-testid="continuar-sin-documentos"]').trigger('click');
        expect(push).toHaveBeenCalledWith({ name: 'MiSolicitud', params: { id: 9 }, query: { docs: '1' } });
    });

    it('si el servidor rechaza, muestra su mensaje y conserva el borrador', async () => {
        prepararRecinto();
        api.post.mockRejectedValue(Object.assign(new Error('El RFC ya existe.'), { status: 422, errores: {} }));
        const w = mount(PasoRecintos, { global: { stubs } });
        await flushPromises();
        await w.find('form').trigger('submit');
        await flushPromises();
        await w.find('[data-testid="confirmar-envio-si"]').trigger('click');
        await flushPromises();
        expect(w.find('[role="alert"]').text()).toBe('El RFC ya existe.');
        expect(useSolicitudWizard().estado.recintos).toHaveLength(1);
    });
});

describe('MiSolicitud', () => {
    const SOL = (extra = {}) => ({
        id: 9, estatus: 'pendiente_cotizacion', created_at: '2030-01-01T10:00:00Z',
        recintos: [{ id: 1, nombre: 'Arena Norte', renta_anual_cotizada: 50000, estatus_revision: 'pendiente' }],
        documentos: [], sla: { horas_limite: 48, vence_en: '2099-01-03T10:00:00Z', vencido: false }, ...extra,
    });
    const montar = async (s) => { api.get.mockResolvedValue(s); const w = mount(MiSolicitud, { global: { stubs } }); await flushPromises(); return w; };

    it('ofrece «Volver al inicio» como botón secundario y un enlace a Mis solicitudes', async () => {
        const w = await montar(SOL());
        const volver = w.find('[data-testid="volver-inicio"]');
        expect(volver.text()).toBe('Volver al inicio');
        expect(volver.classes()).toContain('btn-secondary');
        expect(volver.find('svg').exists()).toBe(true);
        expect(w.text()).toContain('Mis solicitudes');
    });

    it('con ?aviso=en-proceso explica por qué no puede abrir otra solicitud', async () => {
        ruta.query = { aviso: 'en-proceso' };
        try {
            const w = await montar(SOL());
            expect(w.find('[data-testid="aviso-en-proceso"]').text()).toContain('Ya tienes una solicitud en proceso');
        } finally {
            ruta.query = {};
        }
        expect((await montar(SOL())).find('[data-testid="aviso-en-proceso"]').exists()).toBe(false);
    });

    it('muestra debajo del estado un resumen con datos fiscales, descripción, recintos con plano y documentos', async () => {
        const w = await montar(SOL({
            razon_social: 'Eventos SA', rfc: 'EVE010101AB1', regimen_fiscal: '601', domicilio_fiscal: 'Calle 1', codigo_postal_fiscal: '06000', representante_legal: 'Ana Lopez',
            telefono_contacto: '5512345678', correo_facturacion: 'f@e.com', descripcion: 'Conciertos de rock',
            recintos: [{ id: 1, nombre: 'Arena Norte', ubicacion: 'CDMX', ciudad: 'Ciudad de México', capacidad_declarada: 100, filas: 1, columnas: 2, tipo_escenario: 'frontal', estatus_revision: 'pendiente', layout_json: [{ fila: 0, columna: 0, tipo: 'escenario' }, { fila: 0, columna: 1, tipo: 'asiento' }] }],
            documentos: [{ id: 3, tipo: 'constancia_fiscal', nombre_original: 'constancia.pdf', tamano_bytes: 2048, verificado_at: null }],
        }));
        const resumen = w.find('[data-testid="resumen-solicitud"]');
        expect(resumen.text()).toContain('Eventos SA');
        expect(resumen.text()).toContain('EVE010101AB1');
        expect(resumen.find('[data-testid="resumen-descripcion"]').text()).toBe('Conciertos de rock');
        expect(resumen.findAll('[data-testid="resumen-recinto"]')).toHaveLength(1);
        expect(resumen.text()).toContain('Aforo 100 · 1 filas × 2 columnas · Frontal 2D');
        expect(resumen.find('details [role="grid"]').exists()).toBe(true);
        expect(resumen.find('[data-testid="resumen-documento"]').text()).toContain('Constancia fiscal');
        expect(resumen.find('[data-testid="resumen-documento"]').text()).toContain('En revisión');
        // el resumen va DESPUÉS del panel de estado
        expect(w.html().indexOf('data-testid="panel-pendiente"')).toBeLessThan(w.html().indexOf('data-testid="resumen-solicitud"'));
    });

    it('un organizador que amplió ve que se reutilizaron sus datos fiscales y sin descripción lo dice', async () => {
        const w = await montar(SOL({ rfc: null, descripcion: null }));
        expect(w.find('[data-testid="resumen-solicitud"]').text()).toContain('Se reutilizaron los datos fiscales');
        expect(w.find('[data-testid="resumen-descripcion"]').text()).toBe('No agregaste una descripción.');
    });

    it('pendiente de cotización: muestra el SLA real', async () => {
        const w = await montar(SOL());
        expect(w.find('[data-testid="panel-pendiente"]').exists()).toBe(true);
        expect(w.find('[role="timer"]').exists()).toBe(true);
        const v = await montar(SOL({ sla: { horas_limite: 48, vence_en: '2020-01-01T00:00:00Z', vencido: true } }));
        expect(v.find('[data-testid="sla-vencido"]').text()).toContain('48 horas');
    });

    it('cotizada: desglose por recinto, IVA y total; acepta con la API real', async () => {
        const w = await montar(SOL({ estatus: 'cotizada', monto_anual_cotizado: 50000, iva: 8000, total_con_iva: 58000, comision_por_boleto_cotizada: 10, cotizacion_vigente_hasta: '2099-01-01T00:00:00Z' }));
        expect(w.find('[data-testid="monto"]').text()).toBe('$50,000.00 MXN');
        expect(w.find('[data-testid="iva"]').text()).toBe('$8,000.00 MXN');
        expect(w.find('[data-testid="total"]').text()).toBe('$58,000.00 MXN');
        expect(w.text()).toContain('Arena Norte');
        // Aceptar ya no es un clic: abre la aceptación formal (términos + firma + identificación).
        await w.find('[data-testid="aceptar"]').trigger('click');
        const modal = w.findComponent(AceptacionCotizacion);
        expect(modal.props('modelValue')).toBe(true);
        expect(api.post).not.toHaveBeenCalled();
        modal.vm.$emit('aceptada', { message: 'Cotización aceptada.', solicitud: SOL({ estatus: 'en_espera_pago', total_con_iva: 58000 }) });
        await flushPromises();
        expect(w.find('[data-testid="panel-pago"]').exists()).toBe(true);
    });

    it('cotización vencida no se puede aceptar', async () => {
        const w = await montar(SOL({ estatus: 'cotizada', cotizacion_vencida: true, cotizacion_vigente_hasta: '2020-01-01T00:00:00Z' }));
        expect(w.find('[data-testid="vencida"]').exists()).toBe(true);
        expect(w.find('[data-testid="aceptar"]').attributes('disabled')).toBeDefined();
    });

    it('en espera de pago: datos bancarios, contrato por enlace firmado y aviso de transferencia', async () => {
        const w = await montar(SOL({ estatus: 'en_espera_pago', total_con_iva: 58000, datos_bancarios_pago: 'CLABE 0123', documentos: [{ id: 4, tipo: 'contrato' }] }));
        expect(w.find('[data-testid="bancarios"]').text()).toBe('CLABE 0123');
        const abrir = vi.spyOn(window, 'open').mockReturnValue(null);
        api.get.mockResolvedValue({ url: 'https://x/firmado' });
        await w.find('[data-testid="contrato"]').trigger('click');
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith('/api/solicitudes-organizador/9/documentos/4/enlace', { silencioso: true });
        expect(abrir).toHaveBeenCalledWith('https://x/firmado', '_blank', 'noopener');
        api.post.mockResolvedValue({ message: 'Aviso de pago registrado.', solicitud: SOL({ estatus: 'en_espera_pago', pago_reportado_at: '2030-02-01T10:00:00Z' }) });
        await w.find('[data-testid="reportar"]').trigger('submit');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/solicitudes-organizador/9/reportar-pago', { referencia: undefined }, { silencioso: true });
        expect(w.find('[data-testid="pago-reportado"]').exists()).toBe(true);
    });

    it('aprobada muestra el estatus por recinto; rechazada, el motivo', async () => {
        const a = await montar(SOL({ estatus: 'aprobada', recintos: [{ id: 1, nombre: 'Arena Norte', estatus_revision: 'aprobado' }, { id: 2, nombre: 'Foro', estatus_revision: 'rechazado', motivo_rechazo: 'Plano incompleto' }] }));
        expect(a.text()).toContain('Aprobado');
        expect(a.text()).toContain('Plano incompleto');
        const r = await montar(SOL({ estatus: 'rechazada', motivo_rechazo: 'Documentación ilegible', cerrada_por: 'admin' }));
        expect(r.find('[data-testid="motivo"]').text()).toBe('Motivo: Documentación ilegible');
    });

    it('cotizada muestra la comisión en porcentaje y la duración del contrato en meses', async () => {
        const w = await montar(SOL({ estatus: 'cotizada', monto_anual_cotizado: 50000, iva: 8000, total_con_iva: 58000, comision_porcentaje: 8, meses_contrato: 18, cotizacion_vigente_hasta: '2099-01-01T00:00:00Z' }));
        expect(w.find('[data-testid="comision"]').text()).toBe('8 % del precio');
        expect(w.find('[data-testid="meses"]').text()).toBe('18 meses');
    });

    it('en espera de pago: la cuenta estructurada con copiar por dato y la referencia', async () => {
        const w = await montar(SOL({ estatus: 'en_espera_pago', total_con_iva: 58000, referencia_pago: 'KT-000009', datos_bancarios: { banco: 'BBVA México', beneficiario: 'KikiiTick SA', clabe: '012180001234567899' } }));
        const cuenta = w.find('[data-testid="cuenta-pago"]');
        expect(cuenta.find('[data-testid="cuenta-clabe"]').text()).toContain('012 180 00123456789 9');
        expect(cuenta.find('[data-testid="cuenta-referencia"]').text()).toContain('KT-000009');
        expect(cuenta.findAll('button[aria-label^="Copiar"]').length).toBeGreaterThanOrEqual(5);   // 4 datos + «todo»
        expect(cuenta.text()).toContain('$58,000.00');
    });

    it('un documento devuelto muestra el motivo y deja volver a subirlo', async () => {
        const w = await montar(SOL({ documentos: [{ id: 3, tipo: 'constancia_fiscal', nombre_original: 'c.pdf', tamano_bytes: 2048, estatus: 'rechazado', motivo_rechazo: 'La constancia está cortada.' }] }));
        const caja = w.find('[data-testid="documento-devuelto"]');
        expect(caja.text()).toContain('constancia de situación fiscal fue devuelto');
        expect(caja.text()).toContain('La constancia está cortada.');
        expect(caja.find('[data-testid="resubir"]').attributes('disabled')).toBeDefined();
        expect(w.find('[data-testid="resumen-documento"]').text()).toContain('Devuelto');
    });

    it('la solicitud rechazada ofrece «Volver a aplicar» con el borrador precargado', async () => {
        const w = await montar(SOL({ estatus: 'rechazada', motivo_rechazo: 'Aforo no verificable', razon_social: 'Eventos SA', rfc: 'EVE010101AB1', recintos: [{ id: 1, nombre: 'Arena Norte', ubicacion: 'CDMX', capacidad_declarada: 100, filas: 6, columnas: 20, tipo_escenario: 'frontal', estatus_revision: 'rechazado', layout_json: [{ fila: 0, columna: 0, tipo: 'escenario' }, { fila: 1, columna: 0, tipo: 'asiento' }] }] }));
        await w.find('[data-testid="volver-a-aplicar"]').trigger('click');
        const { estado } = useSolicitudWizard();
        expect(push).toHaveBeenCalledWith({ name: 'SolicitudNueva' });
        expect(estado.datos.razon_social).toBe('Eventos SA');
        expect(estado.recintos[0]).toMatchObject({ nombre: 'Arena Norte', capacidad_declarada: 100, filas: 5, asientosPorFila: 20 });
        expect(estado.recintos[0].plano.celdas).toHaveLength(2);
    });

    it('error de carga se anuncia', async () => {
        api.get.mockRejectedValue(Object.assign(new Error('Solicitud no encontrada.'), { status: 404 }));
        const w = mount(MiSolicitud, { global: { stubs } });
        await flushPromises();
        expect(w.find('[role="alert"]').text()).toBe('Solicitud no encontrada.');
    });
});

describe('DocumentosSolicitud (subir o completar en el detalle)', () => {
    const solicitud = (documentos = []) => ({ id: 9, documentos });
    const montar = (documentos) => mount(DocumentosSolicitud, { props: { solicitud: solicitud(documentos) }, global: { stubs } });
    const elegir = async (w, tipo, f) => {
        const input = w.find(`[data-tipo="${tipo}"] input[type="file"]`);
        Object.defineProperty(input.element, 'files', { value: [f], configurable: true });
        await input.trigger('change');
        await flushPromises();
    };
    const pdf = (nombre) => new File(['x'], nombre, { type: 'application/pdf' });

    it('sube varios PDF por separado y avisa para refrescar la solicitud', async () => {
        api.post.mockResolvedValue({});
        const w = montar();
        await elegir(w, 'constancia_fiscal', pdf('c.pdf'));
        await elegir(w, 'acta_constitutiva', pdf('a.pdf'));
        expect(api.post.mock.calls.map(([url, fd]) => [url, fd.get('tipo'), fd.get('archivo').name])).toEqual([
            ['/api/solicitudes-organizador/9/documentos', 'constancia_fiscal', 'c.pdf'],
            ['/api/solicitudes-organizador/9/documentos', 'acta_constitutiva', 'a.pdf'],
        ]);
        expect(w.emitted('subido')).toHaveLength(2);
    });

    it('un fallo deja el archivo a la vista con su motivo y permite reintentar', async () => {
        api.post.mockRejectedValueOnce(Object.assign(new Error('x'), { errores: { archivo: ['El archivo no puede pesar más de 10 MB.'] } })).mockResolvedValue({});
        const w = montar();
        await elegir(w, 'constancia_fiscal', pdf('pesado.pdf'));
        expect(w.text()).toContain('pesado.pdf');
        expect(w.text()).toContain('El archivo no puede pesar más de 10 MB.');
        expect(w.emitted('subido')).toBeUndefined();
        await w.find('[data-testid="reintentar-documento"]').trigger('click');
        await flushPromises();
        expect(w.emitted('subido')).toHaveLength(1);
    });

    it('los verificados no se pueden cambiar y los devueltos se atienden en su propio aviso', () => {
        const w = montar([
            { tipo: 'identificacion_oficial', estatus: 'verificado', nombre_original: 'ine.jpg', tamano_bytes: 10 },
            { tipo: 'acta_constitutiva', estatus: 'rechazado', nombre_original: 'acta.pdf', tamano_bytes: 10 },
        ]);
        expect(w.find('[data-tipo="identificacion_oficial"] input').exists()).toBe(false);
        expect(w.find('[data-tipo="acta_constitutiva"]').exists()).toBe(false);
        expect(w.find('[data-tipo="constancia_fiscal"] input').exists()).toBe(true);
    });
});

