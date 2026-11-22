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
    const REGLAS = { reglas: { comision_defecto: 6, comision_maxima: 12, contrato_meses_defecto: 12, contrato_meses_maximo: 30, pago: { banco: 'BBVA México', beneficiario: 'KikiiTick SA', clabe: '012180001234567899' } }, bancos: [{ clave: '012', descripcion: 'BBVA México' }, { clave: '072', descripcion: 'Banorte' }] };
    // Se vuelve a consultar el DOM en cada paso: el formulario se re-renderiza al teclear.
    const llenarRentas = async (w, valor = '1000') => { for (let i = 0; i < 2; i++) await w.findAll('[data-testid="renta"]')[i].setValue(valor); };
    const APROBADOS = () => SOL({ recintos: [REC(1, { estatus_revision: 'aprobado' }), REC(2, { estatus_revision: 'aprobado' })] });
    const abrir = async (sol = APROBADOS()) => {
        api.get.mockResolvedValue(REGLAS);
        const w = mount(CotizadorModal, { props: { modelValue: false, solicitud: sol }, global: { stubs }, attachTo: document.body });
        await w.setProps({ modelValue: true });
        await flushPromises();

        return w;
    };

    it('la renta lleva separador de miles, viaja como número y el IVA se calcula en vivo', async () => {
        const w = await abrir();
        await w.findAll('[data-testid="renta"]')[0].setValue('150000.5');
        await w.findAll('[data-testid="renta"]')[1].setValue('1000');
        await flushPromises();
        expect(w.findAll('[data-testid="renta"]')[0].element.value).toBe('150,000.5');
        expect(w.find('[data-testid="subtotal"]').text()).toBe('$151,000.50 MXN');
        expect(w.find('[data-testid="iva"]').text()).toBe('$24,160.08 MXN');
        api.put.mockResolvedValue({ message: 'Cotización enviada.' });
        await w.find('form').trigger('submit');
        await flushPromises();
        const [url, cuerpo] = api.put.mock.calls[0];
        expect(url).toBe('/api/admin/solicitudes-organizador/5/cotizar');
        expect(cuerpo.rentas_por_recinto).toEqual({ 1: 150000.5, 2: 1000 });
        expect(w.emitted('cotizada')).toBeTruthy();
    });

    it('comisión: 6 % por defecto, lista 6/8/10/12 y «Otro» con tope 12 %', async () => {
        const w = await abrir();
        const sel = w.find('[data-testid="comision"]');
        expect(sel.element.value).toBe('6');
        expect(sel.findAll('option').map((o) => o.text())).toEqual(['6 %', '8 %', '10 %', '12 %', 'Otro…']);
        await sel.setValue('otro');
        await w.find('[data-testid="comision-otro"]').setValue('12.5');
        await w.find('form').trigger('submit');
        expect(w.text()).toContain('La comisión no puede ser mayor a 12 %.');
        expect(api.put).not.toHaveBeenCalled();
        await w.find('[data-testid="comision-otro"]').setValue('7.5');
        await llenarRentas(w);
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(api.put.mock.calls[0][1].comision_porcentaje).toBe(7.5);
    });

    it('contrato: 12 meses por defecto, 1–12 y «Otra» hasta 30 meses', async () => {
        const w = await abrir();
        const sel = w.find('[data-testid="meses"]');
        expect(sel.element.value).toBe('12');
        expect(sel.findAll('option')).toHaveLength(13);
        await sel.setValue('otra');
        await w.find('[data-testid="meses-otra"]').setValue('36');
        await w.find('form').trigger('submit');
        expect(w.text()).toContain('La vigencia máxima del contrato es de 30 meses.');
        await w.find('[data-testid="meses-otra"]').setValue('30');
        await llenarRentas(w);
        api.put.mockResolvedValue({ message: 'ok' });
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(api.put.mock.calls[0][1].meses_contrato).toBe(30);
    });

    it('cuenta para el pago: CLABE con dígito verificador, banco sugerido y referencia automática', async () => {
        const w = await abrir();
        const clabe = w.find('[data-testid="clabe"]');
        expect(clabe.element.value).toBe('012 180 00123456789 9');
        expect(w.find('[data-testid="banco"]').element.value).toBe('BBVA México');
        expect(w.find('[data-testid="referencia"]').text()).toBe('KT-000005');
        await clabe.setValue('072180001234567890');   // dígito verificador incorrecto
        await w.find('form').trigger('submit');
        expect(w.text()).toContain('La CLABE debe tener 18 dígitos y un dígito verificador válido.');
        expect(api.put).not.toHaveBeenCalled();
        await clabe.setValue('0721 8000 1234 5678 91');   // válida (Banorte)
        await flushPromises();
        expect(w.find('[data-testid="banco"]').element.value).toBe('Banorte');
    });

    it('envía el cuerpo completo con la CLABE sin espacios', async () => {
        const w = await abrir();
        await llenarRentas(w);
        api.put.mockResolvedValue({ message: 'ok' });
        await w.find('form').trigger('submit');
        await flushPromises();
        expect(api.put.mock.calls[0][1]).toMatchObject({ comision_porcentaje: 6, meses_contrato: 12, vigencia_dias: 15, datos_bancarios: { banco: 'BBVA México', beneficiario: 'KikiiTick SA', clabe: '012180001234567899' } });
    });
});

describe('AprobarRecintos', () => {
    const cot = (extra = {}) => SOL({ estatus: 'en_espera_pago', recintos: [REC(1, { renta_anual_cotizada: 1000, estatus_revision: 'aprobado' }), REC(2, { renta_anual_cotizada: 500, estatus_revision: 'aprobado' })], ...extra });

    it('exige el pago confirmado antes de aprobar', async () => {
        const w = mount(AprobarRecintos, { props: { solicitud: cot() }, global: { stubs } });
        expect(w.find('[data-testid="sin-pago"]').exists()).toBe(true);
        expect(w.find('[data-testid="aprobar"]').attributes('disabled')).toBeDefined();
    });

    it('solo cuenta los recintos aprobados en la revisión (RN-30) y envía la aprobación sin lista', async () => {
        api.put.mockResolvedValue({ message: 'ok' });
        const sol = cot({ pago_confirmado_at: '2030-02-01T00:00:00Z', recintos: [REC(1, { renta_anual_cotizada: 1000, estatus_revision: 'aprobado' }), REC(2, { renta_anual_cotizada: null, estatus_revision: 'rechazado', motivo_rechazo: 'Plano incompleto' })] });
        const w = mount(AprobarRecintos, { props: { solicitud: sol }, global: { stubs } });
        expect(w.find('[data-testid="total-aprobado"]').text()).toBe('$1,160.00 MXN');
        expect(w.text()).toContain('Plano incompleto');
        await w.find('[data-testid="aprobar"]').trigger('click');
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/admin/solicitudes-organizador/5/aprobar', {}, { silencioso: true });
        expect(w.emitted('aprobada')).toBeTruthy();
    });

    it('con recintos sin dictaminar no se puede aprobar', async () => {
        const w = mount(AprobarRecintos, { props: { solicitud: cot({ pago_confirmado_at: '2030-02-01T00:00:00Z', recintos: [REC(1, { estatus_revision: 'pendiente' })] }) }, global: { stubs } });
        expect(w.find('[data-testid="sin-dictamen"]').exists()).toBe(true);
        expect(w.find('[data-testid="aprobar"]').attributes('disabled')).toBeDefined();
    });
});

describe('Expediente · revisión de documentos y cotizador (RN-27)', () => {
    const REQ = (a, b, c) => [{ tipo: 'constancia_fiscal', presente: true, estatus: a }, { tipo: 'identificacion_oficial', presente: true, estatus: b }, { tipo: 'acta_constitutiva', presente: c !== 'faltante', estatus: c }];
    const DOCS = [
        { id: 3, tipo: 'constancia_fiscal', nombre_original: 'c.pdf', estatus: 'verificado' },
        { id: 4, tipo: 'identificacion_oficial', nombre_original: 'ine.pdf', estatus: 'pendiente' },
        { id: 5, tipo: 'acta_constitutiva', nombre_original: 'acta.pdf', estatus: 'rechazado', motivo_rechazo: 'Está incompleta.' },
    ];
    const montar = async (extra = {}) => {
        const s = SOL({ documentos: DOCS, documentos_requeridos: REQ('verificado', 'pendiente', 'rechazado'), puede_cotizar: false, ...extra });
        api.get.mockResolvedValue(s);
        const w = mount(SolicitudExpediente, { global: { stubs }, attachTo: document.body });
        await flushPromises();

        return { w, s };
    };

    it('con documentos sin verificar no se puede cotizar: contador, motivo visible y botón bloqueado', async () => {
        const { w } = await montar();
        expect(w.find('[data-testid="contador-requisitos"]').text()).toBe('1 de 3');
        const boton = w.find('[data-testid="cotizar"]');
        expect(boton.attributes('disabled')).toBeDefined();
        expect(boton.attributes('aria-describedby')).toBe('motivo-cotizar');
        expect(w.find('#motivo-cotizar').text()).toContain('verifica los 3 documentos');
    });

    it('con los requeridos verificados habilita Cotizar', async () => {
        const { w } = await montar({ puede_cotizar: true, documentos_requeridos: REQ('verificado', 'verificado', 'verificado') });
        expect(w.find('[data-testid="cotizar"]').attributes('disabled')).toBeUndefined();
        expect(w.find('[data-testid="motivo-cotizar"]').exists()).toBe(false);
    });

    it('cada documento muestra su estatus con texto y el motivo de un rechazo', async () => {
        const { w } = await montar();
        const filas = w.findAll('[data-testid="documento"]');
        expect(filas.map((f) => f.find('[data-testid="estatus-documento"]').text())).toEqual(['Verificado', 'Pendiente', 'Devuelto / Rechazado']);
        expect(filas[2].find('[data-testid="motivo-documento"]').text()).toContain('Está incompleta.');
        expect(filas[0].find('[data-testid="verificar"]').exists()).toBe(false);
        expect(filas[1].find('[data-testid="verificar"]').exists()).toBe(true);
        expect(filas[2].find('[data-testid="rechazar"]').exists()).toBe(false);
    });

    it('rechazar un documento: contador N / 10, botón bloqueado hasta 10 caracteres, 422 bajo el textarea y estado «Devuelto / Rechazado»', async () => {
        const { w } = await montar();
        await w.findAll('[data-testid="documento"]')[1].find('[data-testid="rechazar"]').trigger('click');
        // El diálogo se vuelve a pintar al teclear: se consulta de nuevo en cada paso.
        const dialogo = () => document.querySelector('[role="dialog"]');
        const confirmarBtn = () => [...dialogo().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Rechazar documento');
        const contador = () => dialogo().querySelector('[data-testid="contador-motivo"]').textContent;
        expect(dialogo().textContent).toContain('¿Rechazar este documento?');
        const escribir = async (t) => { const c = dialogo().querySelector('textarea'); c.value = t; c.dispatchEvent(new Event('input')); await flushPromises(); };
        expect(contador()).toBe('0 / 10 caracteres mínimos');
        expect(confirmarBtn().disabled).toBe(true);
        await escribir('Vencida');
        expect(contador()).toBe('7 / 10 caracteres mínimos');
        expect(confirmarBtn().disabled).toBe(true);
        confirmarBtn().click();
        expect(api.put).not.toHaveBeenCalled();

        await escribir('La identificación está vencida.');
        expect(confirmarBtn().disabled).toBe(false);
        api.put.mockRejectedValueOnce(Object.assign(new Error('El motivo debe tener al menos 10 caracteres.'), { status: 422, errores: { motivo: ['El motivo no es válido para el servidor.'] } }));
        confirmarBtn().click();
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/admin/solicitud-documentos/4/rechazar', { motivo: 'La identificación está vencida.' }, { silencioso: true });
        expect(document.querySelector('[role="dialog"]')).not.toBeNull();   // sigue abierto
        expect(dialogo().querySelector('[data-testid="error-motivo"]').textContent).toBe('El motivo no es válido para el servidor.');

        api.put.mockResolvedValueOnce({ message: 'Documento rechazado.' });
        api.get.mockResolvedValue(SOL({ documentos: DOCS.map((d) => (d.id === 4 ? { ...d, estatus: 'rechazado', motivo_rechazo: 'La identificación está vencida.' } : d)), documentos_requeridos: REQ('verificado', 'rechazado', 'rechazado'), puede_cotizar: false }));
        confirmarBtn().click();
        await flushPromises();
        const fila = w.findAll('[data-testid="documento"]')[1];
        expect(fila.find('[data-testid="estatus-documento"]').text()).toBe('Devuelto / Rechazado');
        expect(fila.find('[data-testid="motivo-documento"]').text()).toContain('La identificación está vencida.');
    });

    it('RN-30: aprobar/rechazar un recinto actualiza la pantalla al instante y habilita Cotizar', async () => {
        const { w } = await montar({ documentos_heredados: true, documentos_requeridos: [], recintos: [REC(1), REC(2)], puede_cotizar: false, recintos_sin_dictamen: 2 });
        expect(w.find('[data-testid="documentos-heredados"]').text()).toContain('Documentos legales cubiertos por alta de organizador aprobada');
        expect(w.find('#motivo-cotizar').text()).toContain('aprueba o rechaza los 2 recintos pendientes');
        api.put.mockResolvedValue({ solicitud: { recintos: [{ id: 1, estatus_revision: 'aprobado', motivo_rechazo: null, renta_anual_cotizada: null }, { id: 2, estatus_revision: 'pendiente' }], puede_cotizar: false, recintos_sin_dictamen: 1 } });
        await w.findAll('[data-testid="aprobar-recinto"]')[0].trigger('click');
        await flushPromises();
        expect(api.put).toHaveBeenCalledWith('/api/admin/solicitudes-organizador/5/recintos/1/dictamen', { decision: 'aprobado', motivo: undefined }, { silencioso: true });
        expect(w.findAll('[data-testid="aprobar-recinto"]')[0].attributes('aria-pressed')).toBe('true');
        expect(w.find('[data-testid="contador-dictamen"]').text()).toBe('1 de 2 dictaminados');
    });

    it('una solicitud cerrada solo permite descargar', async () => {
        const { w } = await montar({ estatus: 'rechazada' });
        const fila = w.findAll('[data-testid="documento"]')[1];
        expect(fila.find('[data-testid="verificar"]').exists()).toBe(false);
        expect(fila.find('[data-testid="rechazar"]').exists()).toBe(false);
        expect(fila.find('button[aria-label^="Descargar"]').exists()).toBe(true);
    });

    it('muestra la aceptación formal con la evidencia (huella, versión, IP) y la firma', async () => {
        api.get.mockImplementation(async (u) => (u.includes('/enlace') ? { url: 'https://x/firma.png' } : SOL({ estatus: 'en_espera_pago', documentos: [{ id: 8, tipo: 'firma_digital', nombre_original: 'firma.png', estatus: 'pendiente' }], aceptacion: { terminos_version: '2026-11', aceptada_en: '2030-03-01T10:00:00Z', huella: 'abcdef0123456789', ip: '10.0.0.7' }, comision_porcentaje: 8, meses_contrato: 18, monto_anual_cotizado: 100, iva: 16, total_con_iva: 116, referencia_pago: 'KT-000005', datos_bancarios: { banco: 'BBVA México', beneficiario: 'KikiiTick', clabe: '012180001234567899' } })));
        const w = mount(SolicitudExpediente, { global: { stubs }, attachTo: document.body });
        await flushPromises();
        const caja = w.find('[data-testid="aceptacion"]');
        expect(caja.text()).toContain('2026-11');
        expect(caja.text()).toContain('abcdef0123456789');
        expect(caja.text()).toContain('10.0.0.7');
        expect(caja.find('[data-testid="firma-previa"]').attributes('src')).toBe('https://x/firma.png');
        expect(w.find('[data-testid="comision-cotizada"]').text()).toBe('8 % del precio');
        expect(w.find('[data-testid="meses-cotizados"]').text()).toBe('18 meses');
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

    it('RN-23: una cuenta de administrador protegida no ofrece cambiar rol, restablecer ni eliminar', async () => {
        api.get.mockImplementation(async (u) => (u.endsWith('resumen') ? RES : { data: [{ id: 1, nombre: 'Admin Uno', correo: 'a@e.com', rol: 'admin', estatus_organizador: 'ninguno', protegido: true }, { ...U, protegido: false }], meta: { current_page: 1, last_page: 1, total: 2, per_page: 25 } }));
        const w = mount(Usuarios, { global: { stubs }, attachTo: document.body });
        await flushPromises();
        const filas = w.findAll('tbody tr');
        expect(filas[0].find('[data-testid="cuenta-protegida"]').exists()).toBe(true);
        expect(filas[0].find('[data-testid="cuenta-protegida"]').attributes('aria-label')).toContain('no se puede degradar, eliminar ni restablecer');
        expect(filas[0].findAll('button')).toHaveLength(0);
        expect(w.find('button[aria-label="Cambiar rol de Admin Uno"]').exists()).toBe(false);
        expect(w.find('button[aria-label="Eliminar a Admin Uno"]').exists()).toBe(false);
        expect(filas[1].findAll('button')).toHaveLength(3);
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
