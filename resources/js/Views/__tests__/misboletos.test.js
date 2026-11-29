import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const api = { get: vi.fn() };
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('qrcode', () => ({ default: { toDataURL: vi.fn(async (t) => `data:image/png;base64,${t}`) } }));

import QRCode from 'qrcode';
import QrBoleto from '../../Components/QrBoleto.vue';
import MisBoletos from '../MisBoletos.vue';

const ORDENES = [{
    id: 1, folio: 'KT-000001', estatus_pago: 'pagado', monto_total: 634, metodo_pago: 'tarjeta',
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
        expect((await montar([])).text()).toContain('Aún no tienes boletos');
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

describe('MisBoletos · pestañas, pendientes y resumen', () => {
    beforeEach(() => { vi.clearAllMocks(); document.body.innerHTML = ''; });
    const manana = new Date(Date.now() + 86400000).toISOString();
    const ayer = new Date(Date.now() - 2 * 86400000).toISOString();
    const orden = (id, extra = {}) => ({ ...ORDENES[0], id, folio: `KT-00000${id}`, boletos: [ORDENES[0].boletos[0]], evento: { ...ORDENES[0].evento, titulo: `Evento ${id}`, fecha_hora: manana }, ...extra });
    const PENDIENTE = (id = 9) => ({ id, folio: `KT-00000${id}`, estatus_pago: 'pendiente', metodo_pago: 'oxxo', monto_total: 300, pago_expira_at: new Date(Date.now() + 5 * 3600000).toISOString(),
        evento: { ...ORDENES[0].evento, titulo: 'Evento OXXO', fecha_hora: manana, teatro: { nombre: 'Arena Neza', ciudad: 'Neza' } }, boletos: [{ seccion_pasillo: 'Ring', fila_palco: 'A', numero_asiento: 4 }] });

    it('separa próximos y pasados en pestañas y muestra el resumen de boletos activos y próximo evento', async () => {
        const w = await montar([orden(1), orden(2, { evento: { ...ORDENES[0].evento, titulo: 'Evento viejo', fecha_hora: ayer, teatro: { nombre: 'X' } } })]);
        const tabs = w.findAll('[role="tab"]').map((t) => t.text());
        expect(tabs).toEqual(['Próximos 1', 'Pasados 1']);
        expect(w.text()).toContain('Evento 1');
        expect(w.text()).not.toContain('Evento viejo');
        expect(w.find('[data-testid="activos"]').text()).toBe('1');
        expect(w.find('[data-testid="proximo"]').text()).toBe('Evento 1');
        await w.findAll('[role="tab"]')[1].trigger('click');
        expect(w.text()).toContain('Evento viejo');
        expect(w.findAll('[role="tab"]')[1].attributes('aria-selected')).toBe('true');
    });

    it('móvil: control segmentado con las tres opciones fijas, aunque alguna esté en cero', async () => {
        window.matchMedia = vi.fn(() => ({ matches: true }));
        const w = await montar([orden(1)]);
        delete window.matchMedia;
        expect(w.find('[data-testid="segmentado"]').classes()).toContain('grid-cols-3');
        expect(w.findAll('[role="tab"]').map((t) => t.text())).toEqual(['Próximos (1)', 'Pasados (0)', 'Pendientes (0)']);
        await w.findAll('[role="tab"]')[2].trigger('click');
        expect(w.findAll('[role="tab"]')[2].attributes('aria-selected')).toBe('true');
        expect(w.find('[data-testid="vacio"]').exists()).toBe(true);
    });

    it('una orden OXXO pendiente aparece en «Pendientes de pago» con cuenta regresiva y enlace a su ficha, sin QR', async () => {
        const w = await montar([PENDIENTE()]);
        expect(w.findAll('[role="tab"]').map((t) => t.text())).toContain('Pendientes de pago 1');
        const tarjeta = w.find('[data-testid="orden-pendiente"]');
        expect(tarjeta.exists()).toBe(true);
        expect(tarjeta.text()).toContain('Pendiente de pago');
        expect(tarjeta.text()).toContain('Ring · Fila A · Asiento 4');
        expect(tarjeta.find('[role="timer"]').exists()).toBe(true);
        expect(JSON.parse(tarjeta.find('a').attributes('data-to') ?? 'null')).toBeNull(); // el RouterLink de prueba no serializa; existe el enlace
        expect(w.findAll('button[aria-label^="Ver QR"]')).toHaveLength(0);
    });

    it('con pendientes y sin próximos abre directamente la pestaña de pendientes', async () => {
        const w = await montar([PENDIENTE()]);
        expect(w.find('[role="tab"][aria-selected="true"]').text()).toContain('Pendientes de pago');
    });

    it('un boleto validado muestra cuándo se usó y el pase ofrece copiar el número de control', async () => {
        const o = orden(1);
        o.boletos = [{ ...ORDENES[0].boletos[1], escaneado_at: '2030-12-12T20:15:00Z' }];
        const w = await montar([o]);
        expect(w.find('[data-testid="validado-en"]').text()).toContain('Validado en puerta el');
        await w.find('button[aria-label^="Ver QR"]').trigger('click');
        await flushPromises();
        expect(w.find('[data-testid="no-valido"]').text()).toContain('ya fue usado');
        expect(w.find('button[aria-label="Copiar número de control"]').exists()).toBe(true);
    });

    it('muestra la hora de apertura de puertas calculada y el recinto con ciudad', async () => {
        const o = orden(1, { evento: { ...ORDENES[0].evento, fecha_hora: new Date(Date.now() + 86400000).toISOString(), apertura_puertas_minutos: 60, teatro: { nombre: 'Arena Neza', ciudad: 'Nezahualcóyotl' } } });
        const w = await montar([o]);
        expect(w.find('[data-testid="puertas"]').text()).toMatch(/Puertas \d\d:\d\d hrs/);
        expect(w.text()).toContain('Arena Neza, Nezahualcóyotl');
    });
});

