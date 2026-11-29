import { DOMWrapper, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const api = { get: vi.fn(), post: vi.fn() };
const abrirEnlaceExterno = vi.fn();
vi.mock('../../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('../../../composables/useNativo', () => ({ useNativo: () => ({ abrirEnlaceExterno }) }));

import ExpedienteOrganizador from '../ExpedienteOrganizador.vue';

const doc = (id, solicitud_id, tipo, nombre, extra = {}) => ({ id, solicitud_id, tipo, etiqueta: tipo, nombre, estatus: 'verificado', reemplazable: solicitud_id === 9 && ['constancia_fiscal', 'identificacion_oficial', 'acta_constitutiva'].includes(tipo), ...extra });
const EXPEDIENTE = (extra = {}) => ({ data: {
    solicitud_id: 9,
    fiscales: { razon_social: 'Producciones SA', rfc: 'PMO010101AB1', regimen_fiscal: '601', domicilio_fiscal: 'Av. Uno 100', codigo_postal_fiscal: '06000', representante_legal: 'Ana López', correo_facturacion: 'f@pmo.mx' },
    documentos: [
        doc(1, 4, 'contrato', 'contrato_viejo.pdf'), doc(2, 9, 'identificacion_oficial', 'Screenshot_2026-11-29_ine.png'), doc(3, 9, 'constancia_fiscal', 'csf.pdf'),
        doc(4, 9, 'contrato', 'contrato.pdf'), doc(5, 12, 'contrato', 'contrato_ampliacion.pdf'), doc(6, 4, 'constancia_fiscal', 'csf_2024.pdf'),
    ],
    cambios: [], ...extra,
} });
let montado;
const montar = async (expediente = EXPEDIENTE(), otp = true) => {
    api.get.mockImplementation(async (url) => (url === '/api/perfil/expediente' ? expediente : url === '/api/perfil/seguridad' ? { otp_exigido: otp } : { url: 'https://x/firmado' }));
    montado = mount(ExpedienteOrganizador, { attachTo: document.body });
    await flushPromises();

    return montado;
};
const hoja = () => document.querySelector('[role="dialog"]');
const enHoja = () => new DOMWrapper(hoja());

describe('Expediente del organizador', () => {
    beforeEach(() => vi.clearAllMocks());
    afterEach(() => { montado?.unmount(); document.body.innerHTML = ''; });

    it('cabecera de estado, dos pestañas y ningún formulario abierto', async () => {
        const w = await montar();
        const cab = w.find('[data-testid="estado-expediente"]');
        expect(cab.text()).toContain('Expediente aprobado');
        expect(cab.text()).toContain('3 documentos verificados');
        expect(cab.text()).toContain('PMO010101AB1');
        expect(w.findAll('[role="tab"]').map((t) => [t.text(), t.attributes('aria-selected')])).toEqual([['Documentos', 'true'], ['Datos fiscales', 'false']]);
        expect(w.findAll('form, input')).toHaveLength(0);
        expect(hoja()).toBeNull();
    });

    it('una tarjeta por categoría oficial, en orden, con el vigente de la solicitud actual', async () => {
        const w = await montar();
        const tarjetas = w.findAll('[data-testid="documento-vigente"]');
        expect(tarjetas.map((t) => t.find('h3').text())).toEqual(['Constancia de situación fiscal', 'Identificación oficial', 'Contrato firmado']);
        expect(tarjetas[0].text()).toContain('csf.pdf');
        expect(tarjetas[1].text()).toContain('Imagen · Vigente');
        expect(tarjetas[2].text()).toContain('contrato.pdf');
        expect(tarjetas[0].find('[data-testid="estado-documento"]').text()).toBe('Verificado');
        expect(tarjetas.map((t) => t.find('[data-testid="actualizar-documento"]').exists())).toEqual([true, true, false]);
    });

    it('las versiones anteriores van en un historial cerrado', async () => {
        const w = await montar();
        const boton = w.find('[data-testid="ver-historial"]');
        expect(boton.text()).toBe('Historial de versiones anteriores (3)');
        expect(w.findAll('[data-testid="documento-anterior"]')).toHaveLength(0);
        await boton.trigger('click');
        expect(w.findAll('[data-testid="documento-anterior"]').map((d) => d.find('p').text())).toEqual(['Constancia de situación fiscal · Solicitud #4', 'Contrato firmado · Solicitud #12', 'Contrato firmado · Solicitud #4']);
    });

    it('«Ver» abre el enlace firmado', async () => {
        const w = await montar();
        await w.find('[data-testid="ver-documento"]').trigger('click');
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/api/solicitudes-organizador/9/documentos/3/enlace', { silencioso: true });
        expect(abrirEnlaceExterno).toHaveBeenCalledWith('https://x/firmado');
    });

    it('«Actualizar» abre una hoja con el código de seguridad y envía el archivo', async () => {
        api.post.mockResolvedValue({ message: 'Enviado. Tu cambio está en revisión.' });
        const w = await montar();
        await w.find('[data-testid="actualizar-documento"]').trigger('click');
        expect(enHoja().find('h2').text()).toBe('Actualizar Constancia de situación fiscal');
        expect(enHoja().find('[data-testid="codigo-seguridad"]').exists()).toBe(true);
        const enviar = enHoja().find('button[type="submit"]');
        expect([enviar.text(), enviar.attributes('disabled') !== undefined]).toEqual(['Guardar y enviar a revisión', true]);
        const input = enHoja().find('input[type="file"]');
        Object.defineProperty(input.element, 'files', { value: [new File(['x'], 'nueva.pdf', { type: 'application/pdf' })], configurable: true });
        await input.trigger('change');
        await enHoja().find('#otp-expediente').setValue('123456');
        await enHoja().find('#form-documento').trigger('submit');
        await flushPromises();
        const [url, d] = api.post.mock.calls[0];
        expect(url).toBe('/api/perfil/expediente/documento');
        expect([d.get('tipo'), d.get('archivo').name, d.get('codigo')]).toEqual(['constancia_fiscal', 'nueva.pdf', '123456']);
        expect(hoja()).toBeNull();
        expect(w.text()).toContain('Tu cambio está en revisión');
    });

    it('datos fiscales: ficha de lectura y edición bajo demanda con OTP', async () => {
        api.post.mockResolvedValue({ message: 'Enviado.' });
        const w = await montar();
        await w.find('[data-segmento="fiscales"]').trigger('click');
        const ficha = w.find('[data-testid="ficha-fiscal"]');
        expect(ficha.findAll('dt')).toHaveLength(7);
        expect(ficha.find('[data-campo="rfc"] dd').classes()).toContain('tabular');
        expect(w.findAll('form, input')).toHaveLength(0);
        await w.find('[data-testid="editar-expediente"]').trigger('click');
        expect(enHoja().find('h2').text()).toBe('Editar datos fiscales');
        expect(enHoja().findAll('input[name]')).toHaveLength(7);
        await enHoja().find('input[name="razon_social"]').setValue('Nueva Razón SA');
        await enHoja().find('#otp-expediente').setValue('654321');
        await enHoja().find('#form-fiscales-expediente').trigger('submit');
        await flushPromises();
        expect(api.post.mock.calls[0]).toEqual(['/api/perfil/expediente/fiscales', expect.objectContaining({ razon_social: 'Nueva Razón SA', rfc: 'PMO010101AB1', codigo: '654321' }), { silencioso: true }]);
        expect(hoja()).toBeNull();
    });

    it('el error del código se muestra en la hoja y no se cierra', async () => {
        api.post.mockRejectedValue(Object.assign(new Error('x'), { errores: { codigo: ['El código no es correcto.'] } }));
        const w = await montar();
        await w.find('[data-segmento="fiscales"]').trigger('click');
        await w.find('[data-testid="editar-expediente"]').trigger('click');
        await enHoja().find('#form-fiscales-expediente').trigger('submit');
        await flushPromises();
        expect(enHoja().text()).toContain('El código no es correcto.');
    });

    it('con un cambio pendiente dice «En revisión» y no permite pedir otro', async () => {
        const w = await montar(EXPEDIENTE({ cambios: [
            { id: 1, tipo: 'fiscales', documento_tipo: null, etiqueta: 'Datos fiscales', estatus: 'en_revision' },
            { id: 2, tipo: 'documento', documento_tipo: 'constancia_fiscal', etiqueta: 'Constancia', estatus: 'en_revision' },
        ] }));
        expect(w.find('[data-testid="estado-expediente"]').text()).toContain('Expediente en revisión');
        const csf = w.find('[data-tipo="constancia_fiscal"]');
        expect(csf.find('[data-testid="estado-documento"]').text()).toBe('En revisión');
        expect(csf.find('[data-testid="actualizar-documento"]').exists()).toBe(false);
        expect(w.find('[data-testid="estado-expediente"]').text()).toContain('2 documentos verificados');
        expect(w.find('[data-testid="cambios-recientes"]').text()).toContain('Constancia');
        await w.find('[data-segmento="fiscales"]').trigger('click');
        expect(w.find('[data-testid="editar-expediente"]').exists()).toBe(false);
        expect(w.find('[data-testid="cambios-recientes"]').text()).toContain('Datos fiscales');
    });

    it('sin expediente aprobado lo dice', async () => {
        const w = await montar({ data: null });
        expect(w.text()).toContain('Todavía no hay un expediente aprobado');
        expect(w.find('[role="tab"]').exists()).toBe(false);
    });
});
