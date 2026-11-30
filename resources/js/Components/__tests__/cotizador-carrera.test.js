import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';

let responder;
const api = { get: vi.fn(() => new Promise((r) => { responder = r; })), put: vi.fn() };
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));

import CotizadorModal from '../admin/CotizadorModal.vue';

describe('CotizadorModal: catálogos lentos', () => {
    it('no pisa lo que ya se escribió y deduce el banco al llegar la lista', async () => {
        const solicitud = { id: 1, recintos: [{ id: 5, nombre: 'Foro', aforo: 100, estatus_revision: 'aprobado' }] };
        const w = mount(CotizadorModal, { props: { modelValue: false, solicitud }, global: { stubs: { teleport: true } } });
        await w.setProps({ modelValue: true });
        await w.find('[data-testid="clabe"]').setValue('012180001234567899');
        await w.find('[data-testid="beneficiario"]').setValue('KikiiTick SA');

        responder({ reglas: { comision_defecto: 8, pago: { beneficiario: 'Otro' } }, bancos: [{ clave: '012', descripcion: 'BBVA México' }] });
        await flushPromises();

        expect(w.find('[data-testid="beneficiario"]').element.value).toBe('KikiiTick SA');
        expect(w.find('[data-testid="clabe"]').element.value.replace(/\s/g, '')).toBe('012180001234567899');
        expect(w.html()).toContain('BBVA México');
        expect([...w.findAll('input, select')].some((c) => c.element.value === 'BBVA México')).toBe(true);
    });
});
