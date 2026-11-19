import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';

const api = { get: vi.fn(), post: vi.fn() };
const push = vi.fn();
const replace = vi.fn();
const user = ref({ id: 1, rol: 'cliente' });
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('../../composables/useAuth', () => ({ useAuth: () => ({ user }) }));
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { id: '9' }, query: {} }), useRouter: () => ({ push, replace }) }));

import { useSolicitudWizard } from '../../composables/useSolicitudWizard';
import { generarPlano } from '../../utils/plano';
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

    it('un organizador que amplía puede continuar sin fiscales', async () => {
        user.value = { id: 1, rol: 'organizador' };
        const w = mount(PasoDatosFiscales, { global: { stubs } });
        await flushPromises();
        await w.find('form').trigger('submit');
        expect(push).toHaveBeenCalledWith({ name: 'SolicitudRecintos' });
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

    it('envía la solicitud en JSON, sube los documentos aparte y va a Mi solicitud', async () => {
        const wz = prepararRecinto();
        wz.archivos.constancia_fiscal = new File(['x'], 'c.pdf', { type: 'application/pdf' });
        api.post.mockImplementation(async (url) => (url === '/api/solicitud-organizador' ? { solicitud: { id: 9 } } : {}));
        const w = mount(PasoRecintos, { global: { stubs } });
        await flushPromises();
        await w.find('form').trigger('submit');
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

    it('si el servidor rechaza, muestra su mensaje y conserva el borrador', async () => {
        prepararRecinto();
        api.post.mockRejectedValue(Object.assign(new Error('El RFC ya existe.'), { status: 422, errores: {} }));
        const w = mount(PasoRecintos, { global: { stubs } });
        await flushPromises();
        await w.find('form').trigger('submit');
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
        api.post.mockResolvedValue({ message: 'Cotización aceptada.', solicitud: SOL({ estatus: 'en_espera_pago', total_con_iva: 58000 }) });
        await w.find('[data-testid="aceptar"]').trigger('click');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/solicitudes-organizador/9/aceptar-cotizacion', {}, { silencioso: true });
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
        expect(r.find('[data-testid="motivo"]').text()).toBe('Documentación ilegible');
    });

    it('error de carga se anuncia', async () => {
        api.get.mockRejectedValue(Object.assign(new Error('Solicitud no encontrada.'), { status: 404 }));
        const w = mount(MiSolicitud, { global: { stubs } });
        await flushPromises();
        expect(w.find('[role="alert"]').text()).toBe('Solicitud no encontrada.');
    });
});
