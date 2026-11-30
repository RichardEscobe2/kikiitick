import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const api = { get: vi.fn(), post: vi.fn(), patch: vi.fn(), del: vi.fn() };
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { id: '7' }, query: {} }), useRouter: () => ({ push: vi.fn(), replace: vi.fn() }) }));
vi.mock('qrcode', () => ({ default: { toDataURL: vi.fn(async () => 'data:image/png;base64,x') } }));

import EventoCard from '../../Components/organizador/EventoCard.vue';
import { useReserva } from '../../composables/useReserva';
import { clasificarOrdenes } from '../../utils/boletos';
import EventoCheckout from '../EventoCheckout.vue';
import MisBoletos from '../MisBoletos.vue';

const stubs = { RouterLink: { props: ['to'], template: '<a :data-to="typeof to === \'string\' ? to : \'\'"><slot /></a>' }, teleport: true };

describe('Pago: efectivo según el servidor', () => {
    beforeEach(() => {
        vi.clearAllMocks();
        sessionStorage.clear();
        useReserva().limpiar();
        useReserva().iniciar(7, [{ id: 1, etiqueta: 'A1', nombre_zona: 'Ring', precio_base: 300, comision: 17 }]);
    });
    const montar = async (efectivo) => {
        api.get.mockImplementation(async (url) => {
            if (url === '/api/boletos/reserva-activa') return { data: { efectivo } };

            return url.endsWith('/mapa') ? { evento: { id: 7, titulo: 'T' }, teatro: {} } : { data: null };
        });
        const w = mount(EventoCheckout, { global: { stubs } });
        await flushPromises();

        return w;
    };

    it('sin teléfono verificado OXXO queda desactivado, dice por qué y lleva a verificarlo', async () => {
        const w = await montar({ disponible: false, codigo: 'telefono_no_verificado', motivo: 'Verifica tu teléfono.', horas: 12 });
        expect(w.find('[data-metodo="oxxo"]').attributes('disabled')).toBeDefined();
        expect(w.find('[data-metodo="tarjeta"]').attributes('disabled')).toBeUndefined();
        expect(w.find('[data-testid="motivo-efectivo"]').text()).toContain('Verifica tu teléfono.');
        expect(w.find('[data-testid="motivo-efectivo"] a').attributes('data-to')).toBe('/perfil/datos');
    });

    it('disponible: muestra las horas que informa el servidor', async () => {
        const w = await montar({ disponible: true, codigo: null, motivo: null, horas: 12 });
        expect(w.find('[data-metodo="oxxo"]').attributes('disabled')).toBeUndefined();
        expect(w.find('[data-testid="motivo-efectivo"]').exists()).toBe(false);
        await w.find('[data-metodo="oxxo"]').trigger('click');
        expect(w.text()).toContain('apartados 12 horas');
    });
});

describe('Órdenes devueltas', () => {
    const devuelta = { id: 9, folio: 'KT-000009', estatus_pago: 'reembolsado', monto_total: 300, evento: { id: 7, titulo: 'Función cancelada', fecha_hora: '2030-01-01T20:00:00', teatro: {} }, boletos: [{ seccion_pasillo: 'A' }] };

    it('no cuentan como próximas ni pasadas y se muestran sin QR', async () => {
        const g = clasificarOrdenes([devuelta]);
        expect([g.devueltas.length, g.proximas.length, g.pasadas.length, g.pendientes.length]).toEqual([1, 0, 0, 0]);
        api.get.mockResolvedValue([devuelta]);
        const w = mount(MisBoletos, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="orden-devuelta"]').text()).toContain('Reembolsada');
        expect(w.findAll('button[aria-label^="Ver QR"]')).toHaveLength(0);
    });
});

describe('Cancelar evento', () => {
    const evento = (extra) => ({ id: 1, titulo: 'Gala', estatus: 'activo', fecha_hora: '2030-01-01T20:00:00', teatro: { nombre: 'Foro' }, resumen: { butacas: 10, zonas: 1, butacas_sin_zona: 0, butacas_comprometidas: 0 }, ...extra });
    const montar = (extra) => mount(EventoCard, { props: { evento: evento(extra) }, global: { stubs } });

    it('se ofrece en un evento a la venta y avisa al listado', async () => {
        const w = montar({});
        await w.find('[data-testid="cancelar-evento"]').trigger('click');
        expect(w.emitted('cancelar')[0][0].id).toBe(1);
    });

    it('un evento cancelado no se edita ni se vuelve a cancelar', () => {
        const w = montar({ estatus: 'cancelado' });
        expect(w.find('[data-testid="cancelar-evento"]').exists()).toBe(false);
        expect(w.find('[aria-label="Editar Gala"]').exists()).toBe(false);
        expect(w.text()).toContain('Cancelado');
    });

    it('no se ofrece en un borrador sin ventas', () => {
        expect(montar({ estatus: 'borrador' }).find('[data-testid="cancelar-evento"]').exists()).toBe(false);
    });
});
