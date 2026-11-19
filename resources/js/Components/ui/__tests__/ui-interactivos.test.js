import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import ConfirmModal from '../ConfirmModal.vue';
import DataTable from '../DataTable.vue';
import ModalBase from '../ModalBase.vue';
import SlaCountdown from '../SlaCountdown.vue';
import ToastHost from '../ToastHost.vue';
import { useToast } from '../../../composables/useToast';

const conTeleportInline = { global: { stubs: { teleport: true } }, attachTo: document.body };

describe('SlaCountdown', () => {
    beforeEach(() => { vi.useFakeTimers(); vi.setSystemTime(new Date('2026-12-05T19:00:00Z')); });
    afterEach(() => { vi.useRealTimers(); });

    const en = (seg) => new Date(Date.now() + seg * 1000);

    it('cuenta hacia atrás en mm:ss y es un temporizador con nombre accesible', async () => {
        const w = mount(SlaCountdown, { props: { hasta: en(272), etiqueta: 'Tu reserva expira en' } });
        expect(w.attributes('role')).toBe('timer');
        expect(w.text()).toContain('04:32');
        expect(w.attributes('aria-label')).toContain('Tu reserva expira en');
        vi.advanceTimersByTime(2000);
        await nextTick();
        expect(w.text()).toContain('04:30');
    });

    it('cambia a tono urgente con menos de un minuto y avisa una sola vez al expirar', async () => {
        const w = mount(SlaCountdown, { props: { hasta: en(61) } });
        expect(w.attributes('data-urgente')).toBe('false');
        vi.advanceTimersByTime(2000);
        await nextTick();
        expect(w.attributes('data-urgente')).toBe('true');
        vi.advanceTimersByTime(70000);
        await nextTick();
        expect(w.text()).toContain('00:00');
        expect(w.emitted('expirado')).toHaveLength(1);
        vi.advanceTimersByTime(5000);
        expect(w.emitted('expirado')).toHaveLength(1);
    });

    it('con una fecha ya pasada expira de inmediato', async () => {
        const w = mount(SlaCountdown, { props: { hasta: en(-5) } });
        await nextTick();
        expect(w.text()).toContain('00:00');
        expect(w.emitted('expirado')).toHaveLength(1);
    });

    it('el formato largo muestra horas y minutos (SLA de cotización)', () => {
        const w = mount(SlaCountdown, { props: { hasta: en(3 * 3600 + 42 * 60 + 10), formato: 'largo', umbralUrgenteSeg: 3600 } });
        expect(w.text()).toContain('3 h 42 min');
    });

    it('limpia su temporizador al desmontar', () => {
        const w = mount(SlaCountdown, { props: { hasta: en(100) } });
        w.unmount();
        expect(vi.getTimerCount()).toBe(0);
    });

    it('acepta fechas ISO y marcas de tiempo', () => {
        const iso = mount(SlaCountdown, { props: { hasta: new Date(Date.now() + 90000).toISOString() } });
        expect(iso.text()).toContain('01:30');
        const ms = mount(SlaCountdown, { props: { hasta: Date.now() + 45000 } });
        expect(ms.text()).toContain('00:45');
    });
});

describe('DataTable', () => {
    const columnas = [{ key: 'nombre', label: 'Nombre' }, { key: 'monto', label: 'Monto', align: 'right' }];
    const filas = [{ id: 1, nombre: 'Arena Neza', monto: 100 }, { id: 2, nombre: 'Metropólitan', monto: 200 }];

    it('es una tabla semántica con título accesible, cabeceras y filas', () => {
        const w = mount(DataTable, { props: { columnas, filas, titulo: 'Recintos' } });
        expect(w.find('caption').text()).toBe('Recintos');
        expect(w.findAll('th[scope="col"]').map((th) => th.text())).toEqual(['Nombre', 'Monto']);
        expect(w.findAll('tbody tr')).toHaveLength(2);
        expect(w.findAll('tbody tr')[0].text()).toContain('Arena Neza');
    });

    it('cada columna se puede personalizar con un slot de celda', () => {
        const w = mount(DataTable, { props: { columnas, filas, titulo: 'x' }, slots: { 'celda-monto': '<template #celda-monto="{ fila }"><b class="m">${{ fila.monto }}</b></template>' } });
        expect(w.findAll('.m').map((e) => e.text())).toEqual(['$100', '$200']);
    });

    it('cargando muestra filas esqueleto y marca la tabla como ocupada', () => {
        const w = mount(DataTable, { props: { columnas, filas: [], titulo: 'x', cargando: true } });
        expect(w.find('table').attributes('aria-busy')).toBe('true');
        expect(w.findAll('tbody tr').length).toBeGreaterThan(0);
        expect(w.find('[data-testid="vacio"]').exists()).toBe(false);
    });

    it('sin filas muestra el estado vacío con su mensaje', () => {
        const w = mount(DataTable, { props: { columnas, filas: [], titulo: 'x', vacioTitulo: 'Sin recintos', vacioDescripcion: 'Aparecerán al aprobar tu solicitud.' } });
        expect(w.find('[data-testid="vacio"]').text()).toContain('Sin recintos');
        expect(w.find('[data-testid="vacio"]').text()).toContain('al aprobar tu solicitud');
    });

    it('pagina: muestra el total, deshabilita los extremos y emite la página pedida', async () => {
        const w = mount(DataTable, { props: { columnas, filas, titulo: 'x', meta: { current_page: 1, last_page: 3, total: 61, per_page: 25 } } });
        expect(w.text()).toContain('61');
        const [ant, sig] = [w.find('[data-testid="anterior"]'), w.find('[data-testid="siguiente"]')];
        expect(ant.attributes('disabled')).toBeDefined();
        await sig.trigger('click');
        expect(w.emitted('pagina')[0]).toEqual([2]);
        await w.setProps({ meta: { current_page: 3, last_page: 3, total: 61, per_page: 25 } });
        expect(w.find('[data-testid="siguiente"]').attributes('disabled')).toBeDefined();
    });

    it('sin meta no dibuja paginación y las filas usan la clave indicada', () => {
        const w = mount(DataTable, { props: { columnas, filas, titulo: 'x', claveFila: 'id' } });
        expect(w.find('[data-testid="siguiente"]').exists()).toBe(false);
    });

    it('una fila clicable es navegable con teclado', async () => {
        const w = mount(DataTable, { props: { columnas, filas, titulo: 'x', filaClicable: true } });
        const fila = w.findAll('tbody tr')[0];
        expect(fila.attributes('tabindex')).toBe('0');
        await fila.trigger('keydown', { key: 'Enter' });
        await fila.trigger('click');
        expect(w.emitted('fila')).toHaveLength(2);
        expect(w.emitted('fila')[0][0]).toEqual(filas[0]);
    });
});

describe('ModalBase', () => {
    afterEach(() => { document.body.innerHTML = ''; document.body.style.overflow = ''; });

    const montar = (props = {}, slots = {}) => mount(ModalBase, {
        props: { modelValue: true, titulo: 'Cotizar solicitud', ...props },
        slots: { default: '<input id="a" /><button id="b">Aceptar</button>', ...slots },
        ...conTeleportInline,
    });

    it('es un diálogo modal con nombre accesible a partir de su título', () => {
        const w = montar();
        const d = w.find('[role="dialog"]');
        expect(d.attributes('aria-modal')).toBe('true');
        const id = d.attributes('aria-labelledby');
        expect(w.find(`#${id}`).text()).toBe('Cotizar solicitud');
    });

    it('cerrado no renderiza nada', () => {
        expect(montar({ modelValue: false }).find('[role="dialog"]').exists()).toBe(false);
    });

    it('Escape cierra y emite update:modelValue(false)', async () => {
        const w = montar();
        await w.find('[role="dialog"]').trigger('keydown', { key: 'Escape' });
        expect(w.emitted('update:modelValue')[0]).toEqual([false]);
    });

    it('un clic en el fondo cierra, salvo que se pida lo contrario; el clic dentro no cierra', async () => {
        const w = montar();
        await w.find('[data-testid="fondo"]').trigger('click');
        expect(w.emitted('update:modelValue')).toHaveLength(1);
        await w.find('[role="dialog"]').trigger('click');
        expect(w.emitted('update:modelValue')).toHaveLength(1);

        const fijo = montar({ cerrarAlClickFuera: false });
        await fijo.find('[data-testid="fondo"]').trigger('click');
        expect(fijo.emitted('update:modelValue')).toBeUndefined();
    });

    it('al abrir enfoca el primer control y bloquea el scroll del fondo; al cerrar los restaura', async () => {
        const previo = document.createElement('button');
        document.body.appendChild(previo);
        previo.focus();

        const w = montar({ modelValue: false });
        await w.setProps({ modelValue: true });
        await nextTick();
        expect(document.activeElement.id).toBe('a');
        expect(document.body.style.overflow).toBe('hidden');

        await w.setProps({ modelValue: false });
        await nextTick();
        expect(document.body.style.overflow).toBe('');
        expect(document.activeElement).toBe(previo);
    });

    it('Tab no escapa del diálogo: desde el último control vuelve al primero y Shift+Tab al revés', async () => {
        const w = montar();
        await nextTick();
        const d = w.find('[role="dialog"]');
        const botones = d.element.querySelectorAll('button, input');
        const primero = botones[0];
        const ultimo = botones[botones.length - 1];

        ultimo.focus();
        await d.trigger('keydown', { key: 'Tab' });
        expect(document.activeElement).toBe(primero);

        primero.focus();
        await d.trigger('keydown', { key: 'Tab', shiftKey: true });
        expect(document.activeElement).toBe(ultimo);
    });

    it('muestra el pie por slot y un botón de cerrar con nombre', () => {
        const w = montar({}, { footer: '<button id="pie">Guardar</button>' });
        expect(w.find('#pie').exists()).toBe(true);
        expect(w.find('[aria-label="Cerrar"]').exists()).toBe(true);
    });
});

describe('ConfirmModal', () => {
    afterEach(() => { document.body.innerHTML = ''; });

    const montar = (props = {}) => mount(ConfirmModal, { props: { modelValue: true, titulo: 'Rechazar solicitud', mensaje: 'Se notificará al solicitante.', ...props }, ...conTeleportInline });

    it('confirmar emite confirm y cancelar emite cancel y cierra', async () => {
        const w = montar({ confirmar: 'Rechazar', cancelar: 'Volver' });
        expect(w.text()).toContain('Se notificará al solicitante.');
        expect(w.find('[data-testid="confirmar"]').text()).toBe('Rechazar');
        expect(w.find('[data-testid="cancelar"]').text()).toBe('Volver');
        await w.find('[data-testid="confirmar"]').trigger('click');
        expect(w.emitted('confirm')).toHaveLength(1);
        await w.find('[data-testid="cancelar"]').trigger('click');
        expect(w.emitted('cancel')).toHaveLength(1);
        expect(w.emitted('update:modelValue').at(-1)).toEqual([false]);
    });

    it('con motivo requerido bloquea la confirmación vacía, avisa y luego envía el motivo', async () => {
        const w = montar({ pedirMotivo: true, motivoRequerido: true, motivoEtiqueta: 'Motivo del rechazo' });
        await w.find('[data-testid="confirmar"]').trigger('click');
        expect(w.emitted('confirm')).toBeUndefined();
        expect(w.find('[role="alert"]').text()).toMatch(/motivo/i);

        await w.find('textarea').setValue('Aforo no conforme');
        await w.find('[data-testid="confirmar"]').trigger('click');
        expect(w.emitted('confirm')[0]).toEqual(['Aforo no conforme']);
    });

    it('el motivo opcional puede ir vacío', async () => {
        const w = montar({ pedirMotivo: true });
        await w.find('[data-testid="confirmar"]').trigger('click');
        expect(w.emitted('confirm')[0]).toEqual(['']);
    });

    it('cargando deshabilita ambos botones para evitar dobles envíos', () => {
        const w = montar({ cargando: true });
        expect(w.find('[data-testid="confirmar"]').attributes('disabled')).toBeDefined();
        expect(w.find('[data-testid="cancelar"]').attributes('disabled')).toBeDefined();
    });

    it('el tono peligroso usa el botón de peligro', () => {
        expect(montar({ tono: 'danger' }).find('[data-testid="confirmar"]').classes()).toContain('btn-danger');
        expect(montar().find('[data-testid="confirmar"]').classes()).toContain('btn-primary');
    });
});

describe('ToastHost', () => {
    beforeEach(() => { useToast().limpiar(); });
    afterEach(() => { useToast().limpiar(); });

    it('anuncia los avisos: los errores como alerta y el resto como estado', async () => {
        const t = useToast();
        const w = mount(ToastHost);
        t.exito('Guardado');
        t.error('No se pudo guardar');
        await nextTick();
        expect(w.find('[aria-label="Notificaciones"]').exists()).toBe(true);
        expect(w.find('[role="status"]').text()).toContain('Guardado');
        expect(w.find('[role="alert"]').text()).toContain('No se pudo guardar');
    });

    it('cada aviso se puede cerrar', async () => {
        const t = useToast();
        const w = mount(ToastHost);
        t.info('Hola', { duracion: 0 });
        await nextTick();
        await w.find('[aria-label="Cerrar aviso"]').trigger('click');
        expect(t.toasts.value).toHaveLength(0);
    });
});
