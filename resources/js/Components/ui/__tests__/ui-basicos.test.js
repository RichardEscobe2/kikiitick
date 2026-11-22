import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { Inbox } from 'lucide-vue-next';
import BentoGrid from '../BentoGrid.vue';
import BentoKpiCard from '../BentoKpiCard.vue';
import EmptyState from '../EmptyState.vue';
import MoneyText from '../MoneyText.vue';
import StatusBadge from '../StatusBadge.vue';
import StepperHorizontal from '../StepperHorizontal.vue';
import { estadoDe } from '../statusMap';

describe('StepperHorizontal', () => {
    const pasos = [{ clave: 'datos', label: 'Datos fiscales' }, { clave: 'recintos', label: 'Recintos y planos' }, { clave: 'cotizacion', label: 'Cotización y contrato' }];

    it('es una lista ordenada con nombre y marca completados, actual y pendientes', () => {
        const w = mount(StepperHorizontal, { props: { pasos, actual: 'recintos' } });
        expect(w.find('ol').attributes('aria-label')).toBe('Progreso');
        const estados = w.findAll('li').map((li) => li.attributes('data-estado'));
        expect(estados).toEqual(['completado', 'actual', 'pendiente']);
    });

    it('solo el paso actual lleva aria-current="step" y los completados lo dicen a lectores de pantalla', () => {
        const w = mount(StepperHorizontal, { props: { pasos, actual: 'recintos' } });
        const items = w.findAll('li');
        expect(items.filter((li) => li.attributes('aria-current') === 'step')).toHaveLength(1);
        expect(items[0].find('.sr-only').text()).toMatch(/completado/i);
        expect(items[1].find('.sr-only').text()).toMatch(/paso actual/i);
    });

    it('en pantallas chicas solo el paso actual muestra su nombre (los demás quedan para lectores de pantalla)', () => {
        const w = mount(StepperHorizontal, { props: { pasos, actual: 'recintos' } });
        const nombres = w.findAll('li .truncate');
        expect(nombres.map((n) => n.classes().includes('max-sm:sr-only'))).toEqual([true, false, true]);
    });

    it('una clave desconocida deja todo pendiente sin romper', () => {
        const w = mount(StepperHorizontal, { props: { pasos, actual: 'nada' } });
        expect(w.findAll('li').every((li) => li.attributes('data-estado') === 'pendiente')).toBe(true);
    });

    it('el último paso actual deja los anteriores completados', () => {
        const w = mount(StepperHorizontal, { props: { pasos, actual: 'cotizacion' } });
        expect(w.findAll('li').map((li) => li.attributes('data-estado'))).toEqual(['completado', 'completado', 'actual']);
    });
});

describe('statusMap / StatusBadge', () => {
    it('traduce cada estado de dominio a etiqueta en español y tono', () => {
        expect(estadoDe('solicitud', 'pendiente_cotizacion')).toEqual({ label: 'En revisión', tono: 'info' });
        expect(estadoDe('solicitud', 'en_espera_pago')).toEqual({ label: 'En espera de pago', tono: 'warn' });
        expect(estadoDe('solicitud', 'aprobada').tono).toBe('ok');
        expect(estadoDe('solicitud', 'rechazada').tono).toBe('danger');
        expect(estadoDe('evento', 'activo').label).toBe('En venta');
        expect(estadoDe('venta', 'fallido').tono).toBe('danger');
        expect(estadoDe('suscripcion', 'por_vencer').tono).toBe('warn');
        expect(estadoDe('nivel', 'CRIT').tono).toBe('danger');
        expect(estadoDe('acceso', 'validado').label).toBe('Validado');
    });

    it('un valor desconocido se muestra tal cual en tono neutro (nunca vacío)', () => {
        expect(estadoDe('solicitud', 'rara')).toEqual({ label: 'rara', tono: 'neutral' });
        expect(estadoDe('dominio_raro', 'x')).toEqual({ label: 'x', tono: 'neutral' });
        expect(estadoDe('solicitud', null)).toEqual({ label: '—', tono: 'neutral' });
    });

    it('StatusBadge pinta etiqueta y la clase del tono (no depende solo del color: lleva texto)', () => {
        const w = mount(StatusBadge, { props: { dominio: 'solicitud', valor: 'aprobada' } });
        expect(w.text()).toBe('Aprobada');
        expect(w.classes()).toContain('badge-ok');
        expect(mount(StatusBadge, { props: { dominio: 'evento', valor: 'borrador' } }).classes()).toContain('badge-neutral');
    });
});

describe('MoneyText', () => {
    it('muestra el importe con la moneda', () => {
        const w = mount(MoneyText, { props: { valor: 2677.5 } });
        expect(w.text()).toBe('$2,677.50 MXN');
        expect(w.find('.tabular').exists()).toBe(true);
    });

    it('puede ocultar la moneda y mostrar guion sin valor', () => {
        expect(mount(MoneyText, { props: { valor: 100, mostrarMoneda: false } }).text()).toBe('$100.00');
        expect(mount(MoneyText, { props: { valor: null } }).text()).toBe('—');
    });
});

describe('BentoKpiCard / BentoGrid', () => {
    it('O-02: la tarjeta y la rejilla pueden encogerse (min-w-0) para no desbordar la página', () => {
        const w = mount(BentoKpiCard, { props: { etiqueta: 'Ingresos', valor: '$12,345,678.90' } });
        expect(w.classes()).toContain('min-w-0');
        expect(w.find('p').classes()).toContain('break-words');
    });

    it('muestra etiqueta, valor y ayuda dentro de un artículo con nombre', () => {
        const w = mount(BentoKpiCard, { props: { etiqueta: 'Ingresos brutos', valor: '$320.00', ayuda: '2 órdenes' } });
        expect(w.find('article').attributes('aria-label')).toBe('Ingresos brutos');
        expect(w.text()).toContain('$320.00');
        expect(w.text()).toContain('2 órdenes');
    });

    it('el delta positivo y negativo lleva signo, texto para lectores y no solo color', () => {
        const sube = mount(BentoKpiCard, { props: { etiqueta: 'A', valor: '1', delta: 14.2, deltaEtiqueta: 'vs periodo anterior' } });
        expect(sube.text()).toContain('+14.2 %');
        expect(sube.find('.sr-only').text()).toMatch(/aumentó/i);
        const baja = mount(BentoKpiCard, { props: { etiqueta: 'A', valor: '1', delta: -3 } });
        expect(baja.text()).toContain('-3 %');
        expect(baja.find('.sr-only').text()).toMatch(/disminuyó/i);
        expect(mount(BentoKpiCard, { props: { etiqueta: 'A', valor: '1', delta: 0 } }).find('.sr-only').text()).toMatch(/sin cambio/i);
    });

    it('cargando muestra un esqueleto accesible y oculta el valor', () => {
        const w = mount(BentoKpiCard, { props: { etiqueta: 'A', valor: '999', cargando: true } });
        expect(w.attributes('aria-busy')).toBe('true');
        expect(w.text()).not.toContain('999');
    });

    it('acepta ícono y el grid agrupa tarjetas con span opcional', () => {
        const w = mount(BentoGrid, { slots: { default: '<div class="x">1</div>' } });
        expect(w.find('.x').exists()).toBe(true);
        const k = mount(BentoKpiCard, { props: { etiqueta: 'A', valor: '1', icono: Inbox, ancho: 2 } });
        expect(k.classes().join(' ')).toContain('min-[480px]:col-span-2');
        expect(k.find('svg').exists()).toBe(true);
    });
});

describe('EmptyState', () => {
    it('explica qué pasa y ofrece la acción por slot', () => {
        const w = mount(EmptyState, { props: { titulo: 'Aún no hay solicitudes', descripcion: 'Cuando alguien solicite acceso aparecerá aquí.', icono: Inbox }, slots: { acciones: '<button>Crear</button>' } });
        expect(w.find('h3').text()).toBe('Aún no hay solicitudes');
        expect(w.text()).toContain('aparecerá aquí');
        expect(w.find('button').exists()).toBe(true);
        expect(w.find('svg').attributes('aria-hidden')).toBe('true');
    });
});
