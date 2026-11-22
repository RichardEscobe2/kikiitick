import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';

const api = { get: vi.fn(), post: vi.fn(), put: vi.fn(), del: vi.fn() };
const push = vi.fn();
const toast = { exito: vi.fn(), error: vi.fn() };
vi.mock('../../composables/useApi', () => ({ useApi: () => api }));
vi.mock('../../composables/useToast', () => ({ useToast: () => toast }));
const usuarioAuth = ref({ id: 1, rol: 'cliente' });
vi.mock('../../composables/useAuth', () => ({ useAuth: () => ({ user: usuarioAuth }) }));
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { id: '5' }, query: {} }), useRouter: () => ({ push }) }));

import AprobarRecintos from '../../Components/admin/AprobarRecintos.vue';
import CotizadorModal from '../../Components/admin/CotizadorModal.vue';
import Auditoria from '../admin/Auditoria.vue';
import Solicitudes from '../admin/Solicitudes.vue';
import SolicitudExpediente from '../admin/SolicitudExpediente.vue';
import Usuarios from '../admin/Usuarios.vue';
import MisSolicitudes from '../solicitud/MisSolicitudes.vue';

const stubs = { RouterLink: { props: ['to'], template: '<a><slot /></a>' }, teleport: true };
const REC = (id, extra = {}) => ({ id, nombre: `Recinto ${id}`, ubicacion: 'CDMX', capacidad_declarada: 100, tipo_escenario: 'frontal', columnas: 2, estatus_revision: 'pendiente', renta_anual_cotizada: null, layout_json: [{ fila: 0, columna: 0, tipo: 'escenario' }, { fila: 0, columna: 1, tipo: 'asiento' }], ...extra });
const SOL = (extra = {}) => ({ id: 5, estatus: 'pendiente_cotizacion', tipo_solicitud: 'alta_organizador', created_at: '2030-01-01T10:00:00Z', solicitante: { nombre: 'Ana', correo: 'a@e.com' }, razon_social: 'Eventos SA', rfc: 'EVE010101AB1', recintos: [REC(1), REC(2)], documentos: [], sla: { vence_en: '2099-01-01T00:00:00Z', vencido: false, horas_limite: 48 }, monto_anual_cotizado: null, ...extra });

beforeEach(() => { vi.clearAllMocks(); document.body.innerHTML = ''; });

describe('Admin · bandeja de solicitudes', () => {
    it('lista con SLA, filtra por estatus con la API real y abre el expediente', async () => {
        api.get.mockResolvedValue([SOL()]);
        const w = mount(Solicitudes, { global: { stubs } });
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/api/admin/solicitudes-organizador', { params: {}, silencioso: true });
        expect(w.find('[role="timer"]').exists()).toBe(true);
        expect(w.text()).toContain('Eventos SA');
        await w.find('#f-estatus').setValue('cotizada');
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith('/api/admin/solicitudes-organizador', { params: { estatus: 'cotizada' }, silencioso: true });
        await w.find('tbody tr').trigger('click');
        expect(push).toHaveBeenCalledWith({ name: 'AdminSolicitud', params: { id: 5 } });
    });
});

describe('MisSolicitudes', () => {
    it('lista las propias con enlace y estado; vacío invita a solicitar', async () => {
        api.get.mockResolvedValue([SOL({ estatus: 'cotizada' })]);
        let w = mount(MisSolicitudes, { global: { stubs } });
        await flushPromises();
        expect(w.findAll('[data-testid="solicitud"]')).toHaveLength(1);
        expect(w.text()).toContain('Cotizada');
        api.get.mockResolvedValue([]);
        w = mount(MisSolicitudes, { global: { stubs } });
        await flushPromises();
        expect(w.text()).toContain('Aún no has enviado solicitudes');
    });

    it('con una solicitud abierta oculta «Nueva solicitud» y enlaza a la abierta (RN-25)', async () => {
        api.get.mockResolvedValue([SOL({ estatus: 'cotizada' })]);
        const w = mount(MisSolicitudes, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="nueva-solicitud"]').exists()).toBe(false);
        expect(w.find('[data-testid="solicitud-en-proceso"]').text()).toContain('Ya tienes una solicitud en proceso');
        expect(w.find('[data-testid="solicitud-en-proceso"]').text()).toContain('#5');
    });

    it('sin abiertas (rechazada o aprobada) ofrece enviar otra; un organizador ve «Ampliar recintos»', async () => {
        api.get.mockResolvedValue([SOL({ estatus: 'rechazada' })]);
        let w = mount(MisSolicitudes, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="nueva-solicitud"]').text()).toBe('Nueva solicitud');
        expect(w.find('[data-testid="solicitud-en-proceso"]').exists()).toBe(false);

        usuarioAuth.value = { id: 1, rol: 'organizador' };
        api.get.mockResolvedValue([SOL({ estatus: 'aprobada' })]);
        w = mount(MisSolicitudes, { global: { stubs } });
        await flushPromises();
        expect(w.find('[data-testid="nueva-solicitud"]').text()).toBe('Ampliar recintos');
        usuarioAuth.value = { id: 1, rol: 'cliente' };
    });
});

describe('CotizadorModal', () => {
    it('calcula en vivo renta + IVA 16 % y envía la renta por recinto', async () => {
        api.put.mockResolvedValue({ message: 'Cotización enviada.' });
        const w = mount(CotizadorModal, { props: { modelValue: false, solicitud: SOL() }, global: { stubs } , attachTo: document.body });
        await w.setProps({ modelValue: true });
        await flushPromises();
        const rentas = w.findAll('input[type="number"]');
        await rentas[0].setValue('1000');
        await rentas[1].setValue('500');
        expect(w.find('[data-testid="subtotal"]').text()).toBe('$1,500.00 MXN');
        expect(w.find('[data-testid="iva"]').text()).toBe('$240.00 MXN');
        expect(w.find('[data-testid="total"]').text()).toBe('$1,740.00 MXN');
        expect(w.find('[data-testid="enviar-cotizacion"]').attributes('disabled')).toBeDefined(); // falta comisión
        await rentas[2].setValue('12');
        await w.find('form').trigger('submit');
        await flushPromises();
        const [url, cuerpo] = api.put.mock.calls[0];
        expect(url).toBe('/api/admin/solicitudes-organizador/5/cotizar');
        expect(cuerpo.rentas_por_recinto).toEqual({ 1: 1000, 2: 500 });
        expect(cuerpo.comision_por_boleto_cotizada).toBe(12);
        expect(w.emitted('cotizada')).toBeTruthy();
    });
});

describe('AprobarRecintos', () => {
    const cot = (extra = {}) => SOL({ estatus: 'en_espera_pago', recintos: [REC(1, { renta_anual_cotizada: 1000 }), REC(2, { renta_anual_cotizada: 500 })], ...extra });

    it('exige el pago confirmado antes de aprobar', async () => {
        const w = mount(AprobarRecintos, { props: { solicitud: cot() }, global: { stubs } });
        expect(w.find('[data-testid="sin-pago"]').exists()).toBe(true);
        expect(w.find('[data-testid="aprobar"]').attributes('disabled')).toBeDefined();
    });

    it('rechazar un recinto exige motivo, recalcula el total y envía aprobados + motivos', async () => {
        api.put.mockResolvedValue({ message: 'ok' });
        const w = mount(AprobarRecintos, { props: { solicitud: cot({ pago_confirmado_at: '2030-02-01T00:00:00Z' }) }, global: { stubs } });
        expect(w.find('[data-testid="total-aprobado"]').text()).toBe('$1,740.00 MXN');
        await w.findAll('[role="radio"]')[3].trigger('click'); // rechazar recinto 2
        expect(w.find('[data-testid="total-aprobado"]').text()).toBe('$1,160.00 MXN');
        expect(w.find('[data-testid="aprobar"]').attributes('disabled')).toBeDefined(); // falta motivo
        await w.find('#m-2').setValue('Plano incompleto');
        await w.find('[data-testid="aprobar"]').trigger('click');
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/admin/solicitudes-organizador/5/aprobar', { recintos_aprobados: [1], motivos: { 2: 'Plano incompleto' } }, { silencioso: true });
        expect(w.emitted('aprobada')).toBeTruthy();
    });
});

describe('Expediente', () => {
    it('muestra fiscales, documentos con descarga firmada y planos; confirma pago', async () => {
        const s = SOL({ estatus: 'en_espera_pago', pago_reportado_at: '2030-02-01T00:00:00Z', documentos: [{ id: 3, tipo: 'constancia_fiscal', nombre_original: 'c.pdf', verificado_at: null }], recintos: [REC(1, { renta_anual_cotizada: 100 })], monto_anual_cotizado: 100, iva: 16, total_con_iva: 116 });
        api.get.mockResolvedValue(s);
        const w = mount(SolicitudExpediente, { global: { stubs } });
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/api/admin/solicitudes-organizador/5', { params: { plano: 1 }, silencioso: true });
        expect(w.find('[data-testid="fiscales"]').text()).toContain('EVE010101AB1');
        expect(w.find('[role="grid"]').exists()).toBe(true);
        const abrir = vi.spyOn(window, 'open').mockReturnValue(null);
        api.get.mockResolvedValue({ url: 'https://x/f' });
        await w.find('[data-testid="documento"] button[aria-label^="Descargar"]').trigger('click');
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/api/solicitudes-organizador/5/documentos/3/enlace', { silencioso: true });
        expect(abrir).toHaveBeenCalledWith('https://x/f', '_blank', 'noopener');
        api.get.mockResolvedValue({ ...s, pago_confirmado_at: '2030-02-02T00:00:00Z' });
        api.put.mockResolvedValue({ message: 'Pago confirmado.' });
        await w.find('[data-testid="confirmar-pago"]').trigger('click');
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/admin/solicitudes-organizador/5/confirmar-pago', {}, { silencioso: true });
        expect(w.find('[data-testid="pago-confirmado"]').exists()).toBe(true);
    });
});

describe('Usuarios', () => {
    const RES = { total: 4, por_rol: { admin: 1, organizador: 1, cliente: 1, vendedor: 1, acceso: 0 }, organizadores: {}, recintos_activos: 2 };
    const U = { id: 9, nombre: 'Luis', correo: 'l@e.com', rol: 'cliente', estatus_organizador: 'ninguno' };
    const montar = async () => {
        api.get.mockImplementation(async (u) => (u.endsWith('resumen') ? RES : { data: [U], meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 } }));
        const w = mount(Usuarios, { global: { stubs }, attachTo: document.body });
        await flushPromises();
        return w;
    };

    it('muestra resumen y lista; cambia rol y restablece contraseña con validación', async () => {
        const w = await montar();
        expect(w.text()).toContain('Luis');
        expect(w.text()).toContain('Usuarios');
        api.put.mockResolvedValue({});
        await w.find('button[aria-label="Cambiar rol de Luis"]').trigger('click');
        await w.find('select.field:not(#f-rol):not(#f-org)').setValue('vendedor');
        await w.find('[data-testid="guardar-rol"]').trigger('click');
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/admin/usuarios/9/rol', { rol: 'vendedor' }, { silencioso: true });
        await w.find('button[aria-label="Restablecer contraseña de Luis"]').trigger('click');
        await w.find('input[type="password"]').setValue('debil');
        await w.find('[data-testid="guardar-pass"]').trigger('click');
        expect(w.text()).toContain('Mínimo 8 caracteres');
        await w.find('input[type="password"]').setValue('Segura1!x');
        await w.find('[data-testid="guardar-pass"]').trigger('click');
        await flushPromises();
        expect(api.put).toHaveBeenLastCalledWith('/api/admin/usuarios/9/contrasena', { contrasena: 'Segura1!x' }, { silencioso: true });
    });

    it('filtra por rol con la API y elimina tras confirmar', async () => {
        const w = await montar();
        await w.find('#f-rol').setValue('cliente');
        await flushPromises();
        expect(api.get).toHaveBeenCalledWith('/api/admin/usuarios', { params: { rol: 'cliente' }, silencioso: true });
        api.del.mockResolvedValue({});
        await w.find('button[aria-label="Eliminar a Luis"]').trigger('click');
        await flushPromises();
        const confirmar = [...document.querySelectorAll('button')].find((b) => b.textContent.trim() === 'Eliminar');
        confirmar.click();
        await flushPromises();
        expect(api.del).toHaveBeenCalledWith('/api/admin/usuarios/9', { silencioso: true });
    });
});

describe('Auditoría', () => {
    it('carga categorías del catálogo, filtra y el CSV lleva los mismos filtros', async () => {
        api.get.mockImplementation(async (u) => (u === '/api/catalogos'
            ? { categorias_auditoria: [{ valor: 'autenticacion', etiqueta: 'Autenticación' }] }
            : { data: [{ id: 1, ocurrido_en: '2030-01-01T10:00:00Z', nivel: 'WARN', categoria_etiqueta: 'Autenticación', accion: 'Login fallido', usuario: { correo: 'a@e.com' }, ip: '1.1.1.1' }], meta: { current_page: 1, last_page: 1, total: 1, per_page: 25 } }));
        const w = mount(Auditoria, { global: { stubs } });
        await flushPromises();
        expect(w.text()).toContain('Login fallido');
        expect(w.text()).toContain('Aviso');
        await w.find('#a-cat').setValue('autenticacion');
        await w.find('#a-niv').setValue('WARN');
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(api.get).toHaveBeenLastCalledWith('/api/admin/auditoria', { params: { categoria: 'autenticacion', nivel: 'WARN', page: 1 }, silencioso: true });
        expect(w.find('[data-testid="csv"]').attributes('href')).toBe('/api/admin/auditoria/export?categoria=autenticacion&nivel=WARN');
    });

    it('rechaza un rango de fechas invertido sin llamar a la API', async () => {
        api.get.mockResolvedValue({ categorias_auditoria: [], data: [], meta: null });
        const w = mount(Auditoria, { global: { stubs } });
        await flushPromises();
        api.get.mockClear();
        await w.find('#a-des').setValue('2030-02-10');
        await w.find('#a-has').setValue('2030-02-01');
        await w.find('form').trigger('submit');
        expect(w.find('[role="alert"]').text()).toContain('no puede ser anterior');
        expect(api.get).not.toHaveBeenCalled();
    });
});
