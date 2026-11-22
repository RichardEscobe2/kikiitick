import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const api = { get: vi.fn(), post: vi.fn() };
vi.mock('../../../composables/useApi', () => ({ useApi: () => api }));

import AceptacionCotizacion from '../AceptacionCotizacion.vue';
import AclaracionesPanel from '../AclaracionesPanel.vue';
import CuentaPagoCard from '../CuentaPagoCard.vue';

const FirmaStub = { name: 'FirmaCanvas', emits: ['cambio'], template: '<div data-testid="firma-stub" />', methods: { exportarPng: () => Promise.resolve(new Blob(['x'], { type: 'image/png' })) } };
const stubs = { RouterLink: { props: ['to'], template: '<a :href="to"><slot /></a>' }, teleport: true, FirmaCanvas: FirmaStub };
const SOL = (extra = {}) => ({ id: 9, comision_porcentaje: 8, meses_contrato: 18, total_con_iva: 55680, recintos: [{ id: 1, nombre: 'Arena Norte', renta_anual_cotizada: 48000 }], documentos: [], ...extra });

describe('AceptacionCotizacion (RN-28)', () => {
    beforeEach(() => { vi.clearAllMocks(); document.body.innerHTML = ''; });

    const abrir = async (sol = SOL()) => {
        const w = mount(AceptacionCotizacion, { props: { modelValue: false, solicitud: sol, terminosVersion: '2026-11' }, global: { stubs }, attachTo: document.body });
        await w.setProps({ modelValue: true });
        await flushPromises();

        return w;
    };
    const siguiente = (w) => w.find('[data-testid="aceptacion-siguiente"]');

    it('paso 1: resume lo que se acepta y exige los términos para continuar', async () => {
        const w = await abrir();
        const resumen = w.find('[data-testid="resumen-aceptacion"]').text();
        expect(resumen).toContain('Arena Norte');
        expect(resumen).toContain('8 % del precio');
        expect(resumen).toContain('18 meses');
        expect(resumen).toContain('$55,680.00');
        expect(w.find('[data-testid="texto-contrato"]').text()).toContain('Comisión por boleto');   // el contrato se lee aquí mismo
        expect(w.text()).toContain('Al continuar podrás firmar el contrato');
        expect(w.text()).toContain('versión 2026-11');
        expect(siguiente(w).attributes('disabled')).toBeDefined();
        await w.find('[data-testid="acepto-terminos"]').setValue(true);
        expect(siguiente(w).attributes('disabled')).toBeUndefined();
    });

    it('sin identificación verificada hay 3 pasos y se envía todo en UNA petición multipart', async () => {
        const w = await abrir();
        expect(w.findAll('ol[aria-label="Progreso"] li')).toHaveLength(3);
        await w.find('[data-testid="acepto-terminos"]').setValue(true);
        await siguiente(w).trigger('click');
        expect(siguiente(w).attributes('disabled')).toBeDefined();   // falta la firma
        w.findComponent(FirmaStub).vm.$emit('cambio', true);
        await flushPromises();
        await siguiente(w).trigger('click');
        expect(siguiente(w).text()).toContain('Confirmar y aceptar');
        expect(siguiente(w).attributes('disabled')).toBeDefined();   // falta la identificación
        const input = w.find('input[type="file"]');
        Object.defineProperty(input.element, 'files', { value: [new File(['i'], 'ine.pdf', { type: 'application/pdf' })], configurable: true });
        await input.trigger('change');
        await flushPromises();
        api.post.mockResolvedValue({ message: 'Cotización aceptada.', solicitud: SOL() });
        await siguiente(w).trigger('click');
        await flushPromises();

        expect(api.post).toHaveBeenCalledTimes(1);
        const [url, fd, opc] = api.post.mock.calls[0];
        expect(url).toBe('/api/solicitudes-organizador/9/aceptar-cotizacion');
        expect(fd).toBeInstanceOf(FormData);
        expect(fd.get('acepta_terminos')).toBe('1');
        expect(fd.get('firma').type).toBe('image/png');
        expect(fd.get('identificacion').name).toBe('ine.pdf');
        expect(opc).toEqual({ silencioso: true });
        expect(w.emitted('aceptada')).toBeTruthy();
        expect(w.emitted('update:modelValue').at(-1)).toEqual([false]);
    });

    it('con la identificación ya verificada se omite ese paso', async () => {
        const w = await abrir(SOL({ documentos: [{ id: 1, tipo: 'identificacion_oficial', estatus: 'verificado' }] }));
        expect(w.findAll('ol[aria-label="Progreso"] li')).toHaveLength(2);
        expect(w.text()).toContain('ya está verificada');
        await w.find('[data-testid="acepto-terminos"]').setValue(true);
        await siguiente(w).trigger('click');
        w.findComponent(FirmaStub).vm.$emit('cambio', true);
        await flushPromises();
        expect(siguiente(w).text()).toContain('Confirmar y aceptar');
        api.post.mockResolvedValue({ solicitud: SOL() });
        await siguiente(w).trigger('click');
        await flushPromises();
        expect(api.post.mock.calls[0][1].get('identificacion')).toBeNull();
    });

    it('si el servidor rechaza la firma vuelve al paso de la firma con el error', async () => {
        const w = await abrir(SOL({ documentos: [{ id: 1, tipo: 'identificacion_oficial', estatus: 'verificado' }] }));
        await w.find('[data-testid="acepto-terminos"]').setValue(true);
        await siguiente(w).trigger('click');
        w.findComponent(FirmaStub).vm.$emit('cambio', true);
        await flushPromises();
        api.post.mockRejectedValue(Object.assign(new Error('Revisa los datos.'), { status: 422, errores: { firma: ['La firma no es una imagen PNG válida.'] } }));
        await siguiente(w).trigger('click');
        await flushPromises();
        expect(w.text()).toContain('La firma no es una imagen PNG válida.');
        expect(w.emitted('aceptada')).toBeUndefined();
    });

    it('el texto de aceptación enlaza Términos (pestaña nueva) y el contrato; en una ampliación, el de ampliación', async () => {
        let w = await abrir();
        expect(w.find('a[href="/terminos"]').attributes('target')).toBe('_blank');
        expect(w.find('[data-testid="enlace-contrato"]').attributes('href')).toBe('/contrato-organizadores');
        w = await abrir(SOL({ tipo_solicitud: 'ampliacion_recintos' }));
        expect(w.find('[data-testid="enlace-contrato"]').attributes('href')).toBe('/contrato-ampliacion');
        expect(w.find('[data-testid="texto-contrato"]').text()).toContain('Naturaleza de la adenda');
    });
});

describe('CuentaPagoCard', () => {
    it('cada dato tiene su botón de copiar y hay «copiar todo»', () => {
        const w = mount(CuentaPagoCard, { props: { cuenta: { banco: 'BBVA México', beneficiario: 'KikiiTick SA', clabe: '012180001234567899' }, referencia: 'KT-000009', total: '$55,680.00' } });
        expect(w.find('[data-testid="cuenta-clabe"]').text()).toContain('012 180 00123456789 9');
        expect(w.findAll('button[aria-label^="Copiar"]').map((b) => b.attributes('aria-label'))).toEqual(['Copiar banco', 'Copiar beneficiario', 'Copiar clabe', 'Copiar referencia de pago', 'Copiar todos los datos de la cuenta']);
        expect(w.text()).toContain('Transfiere $55,680.00');
    });
});

describe('AclaracionesPanel', () => {
    beforeEach(() => { vi.clearAllMocks(); });
    const HILO = { data: [{ id: 1, rol_autor: 'solicitante', autor: 'Ana', cuerpo: '¿Incluye IVA?', creado_en: '2030-03-01T10:00:00Z' }, { id: 2, rol_autor: 'admin', autor: 'KikiiTick', cuerpo: 'No, se suma.', creado_en: '2030-03-01T11:00:00Z' }], abierta: true };

    it('el solicitante lee el hilo, distingue sus mensajes y escribe', async () => {
        api.get.mockResolvedValue(HILO);
        const w = mount(AclaracionesPanel, { props: { solicitudId: 9, autor: 'solicitante' } });
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/api/solicitudes-organizador/9/comentarios', { silencioso: true });
        const m = w.findAll('[data-testid="mensaje"]');
        expect(m.map((x) => x.attributes('data-autor'))).toEqual(['solicitante', 'admin']);
        expect(m[0].text()).toContain('Tú');
        expect(m[1].text()).toContain('KikiiTick');
        expect(w.find('[data-testid="enviar-mensaje"]').attributes('disabled')).toBeDefined();
        await w.find('[data-testid="mensaje-texto"]').setValue('Gracias, entendido.');
        expect(w.text()).toContain('19 / 1000');
        api.post.mockResolvedValue({});
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(api.post).toHaveBeenCalledWith('/api/solicitudes-organizador/9/comentarios', { cuerpo: 'Gracias, entendido.' }, { silencioso: true });
        expect(w.find('[data-testid="mensaje-texto"]').element.value).toBe('');
    });

    it('el admin usa sus rutas y una solicitud cerrada deja el hilo solo de consulta', async () => {
        api.get.mockResolvedValue({ ...HILO, abierta: false });
        const w = mount(AclaracionesPanel, { props: { solicitudId: 9, autor: 'admin' } });
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/api/admin/solicitudes-organizador/9/comentarios', { silencioso: true });
        expect(w.find('form').exists()).toBe(false);
        expect(w.text()).toContain('ya está cerrada');
    });

    it('sin mensajes invita a escribir', async () => {
        api.get.mockResolvedValue({ data: [], abierta: true });
        const w = mount(AclaracionesPanel, { props: { solicitudId: 9 } });
        await flushPromises();
        expect(w.find('[data-testid="sin-mensajes"]').text()).toContain('escríbela aquí');
    });
});
