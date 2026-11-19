import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const api = { get: vi.fn() };
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('qrcode', () => ({ default: { toDataURL: vi.fn(async (t) => `data:image/png;base64,${t}`) } }));

import QRCode from 'qrcode';
import QrBoleto from '../../Components/QrBoleto.vue';
import MisBoletos from '../MisBoletos.vue';

const ORDENES = [{
    id: 1, folio: 'KT-000001', monto_total: 634, metodo_pago: 'tarjeta',
    evento: { id: 7, titulo: 'Torneo Estelar', imagen_url: 'x.jpg', fecha_hora: '2030-12-12T20:00:00', teatro: { nombre: 'Arena Neza' } },
    boletos: [
        { numero_control: 'KT-1', token_qr: 'tok-1', seccion_pasillo: 'Ring', fila_palco: 'A', numero_asiento: 1, estatus: 'pendiente' },
        { numero_control: 'KT-2', token_qr: 'tok-2', seccion_pasillo: 'Ring', fila_palco: 'A', numero_asiento: 2, estatus: 'validado' },
        { numero_control: 'KT-3', token_qr: 'tok-3', seccion_pasillo: 'Ring', fila_palco: 'A', numero_asiento: 3, estatus: 'revocado' },
    ],
}];

const stubs = { RouterLink: { props: ['to'], template: '<a><slot /></a>' }, teleport: true };
async function montar(datos = ORDENES) {
    api.get.mockResolvedValue(datos);
    const w = mount(MisBoletos, { global: { stubs }, attachTo: document.body });
    await flushPromises();

    return w;
}

describe('QrBoleto', () => {
    beforeEach(() => vi.clearAllMocks());

    it('dibuja el QR en el navegador con el token real, oscuro sobre blanco, y lo describe para lectores', async () => {
        const w = mount(QrBoleto, { props: { token: 'tok-hmac', etiqueta: 'KT-9', tamano: 100 } });
        await flushPromises();
        expect(QRCode.toDataURL).toHaveBeenCalledWith('tok-hmac', { width: 200, margin: 1, color: { dark: '#1e1b4b', light: '#ffffff' } });
        expect(w.find('img').attributes('alt')).toBe('Código QR del boleto KT-9');
        expect(w.find('img').attributes('src')).toContain('tok-hmac');
    });

    it('si falla la librería, ofrece el folio en vez de un hueco vacío', async () => {
        QRCode.toDataURL.mockRejectedValueOnce(new Error('x'));
        const w = mount(QrBoleto, { props: { token: 't', etiqueta: 'KT-9' } });
        await flushPromises();
        expect(w.find('[role="alert"]').text()).toContain('KT-9');
    });

    it('regenera el QR si cambia el token', async () => {
        const w = mount(QrBoleto, { props: { token: 'a', etiqueta: 'x' } });
        await flushPromises();
        await w.setProps({ token: 'b' });
        await flushPromises();
        expect(QRCode.toDataURL).toHaveBeenLastCalledWith('b', expect.any(Object));
    });
});

describe('MisBoletos', () => {
    beforeEach(() => { vi.clearAllMocks(); document.body.innerHTML = ''; });

    it('lista cada orden con su evento, un botón por boleto con su estado real y el total', async () => {
        const w = await montar();
        expect(w.findAll('[data-testid="orden"]')).toHaveLength(1);
        expect(w.text()).toContain('Torneo Estelar');
        expect(w.text()).toContain('$634.00 MXN');
        const botones = w.findAll('button[aria-label^="Ver QR"]');
        expect(botones).toHaveLength(3);
        expect(botones[0].text()).toContain('Vigente');
        expect(botones[1].text()).toContain('Validado');
        expect(botones[2].text()).toContain('Revocado');
    });

    it('abrir un boleto muestra su pase con el QR del token real y «Válido para ingresar» solo si está vigente', async () => {
        const w = await montar();
        await w.findAll('button[aria-label^="Ver QR"]')[0].trigger('click');
        await flushPromises();
        expect(w.find('[role="dialog"]').exists()).toBe(true);
        expect(QRCode.toDataURL).toHaveBeenCalledWith('tok-1', expect.any(Object));
        expect(w.find('[data-testid="valido"]').exists()).toBe(true);
    });

    it('un boleto ya usado o revocado NO se presenta como válido', async () => {
        const w = await montar();
        await w.findAll('button[aria-label^="Ver QR"]')[1].trigger('click');
        await flushPromises();
        expect(w.find('[data-testid="valido"]').exists()).toBe(false);
        expect(w.find('[data-testid="no-valido"]').text()).toMatch(/ya fue usado/);

        await w.find('[aria-label="Cerrar"]').trigger('click');
        await w.findAll('button[aria-label^="Ver QR"]')[2].trigger('click');
        await flushPromises();
        expect(w.find('[data-testid="no-valido"]').text()).toMatch(/revocado/);
    });

    it('sin boletos invita a explorar; con error lo anuncia', async () => {
        expect((await montar([])).text()).toContain('Aún no tienes boletos confirmados');
        api.get.mockRejectedValue(Object.assign(new Error('Sin conexión'), { status: 0 }));
        const w = mount(MisBoletos, { global: { stubs } });
        await flushPromises();
        expect(w.find('[role="alert"]').text()).toBe('Sin conexión');
    });

    it('no promete Wallet/NFC, QR rotativo ni transferencias', async () => {
        const w = await montar();
        await w.findAll('button[aria-label^="Ver QR"]')[0].trigger('click');
        await flushPromises();
        expect(w.text()).not.toMatch(/wallet|nfc|rota|transferir|safepass|cada \d+ ?s/i);
    });
});
