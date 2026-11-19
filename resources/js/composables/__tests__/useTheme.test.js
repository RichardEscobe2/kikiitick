import { beforeEach, describe, expect, it, vi } from 'vitest';

function simularSistema(oscuro) {
    const oyentes = new Set();
    const mq = {
        matches: oscuro,
        addEventListener: (_, fn) => oyentes.add(fn),
        removeEventListener: (_, fn) => oyentes.delete(fn),
    };
    window.matchMedia = vi.fn(() => mq);
    return { cambiar(v) { mq.matches = v; oyentes.forEach((fn) => fn({ matches: v })); } };
}

async function cargar() {
    vi.resetModules();
    return (await import('../useTheme')).useTheme();
}

describe('useTheme', () => {
    beforeEach(() => {
        localStorage.clear();
        document.documentElement.classList.remove('dark');
        simularSistema(false);
    });

    it('arranca en claro aunque el sistema sea oscuro (las vistas heredadas aún no soportan oscuro)', async () => {
        simularSistema(true);
        const t = await cargar();
        expect(t.modo.value).toBe('claro');
        expect(document.documentElement.classList.contains('dark')).toBe(false);
    });

    it('fijar("oscuro") aplica la clase dark, la persiste y alternar vuelve a claro', async () => {
        const t = await cargar();
        t.fijar('oscuro');
        expect(document.documentElement.classList.contains('dark')).toBe(true);
        expect(localStorage.getItem('kikiitick_tema')).toBe('oscuro');
        t.alternar();
        expect(t.modo.value).toBe('claro');
        expect(document.documentElement.classList.contains('dark')).toBe(false);
    });

    it('restaura el modo guardado', async () => {
        localStorage.setItem('kikiitick_tema', 'oscuro');
        const t = await cargar();
        expect(t.modo.value).toBe('oscuro');
        expect(document.documentElement.classList.contains('dark')).toBe(true);
    });

    it('en modo sistema sigue prefers-color-scheme en vivo', async () => {
        const sistema = simularSistema(false);
        const t = await cargar();
        t.fijar('sistema');
        expect(t.esOscuro.value).toBe(false);
        sistema.cambiar(true);
        expect(t.esOscuro.value).toBe(true);
        expect(document.documentElement.classList.contains('dark')).toBe(true);
    });

    it('alternar desde sistema invierte el modo efectivo', async () => {
        simularSistema(true);
        const t = await cargar();
        t.fijar('sistema');
        t.alternar();
        expect(t.modo.value).toBe('claro');
    });

    it('ignora valores inválidos guardados y funciona sin localStorage', async () => {
        localStorage.setItem('kikiitick_tema', 'neon');
        let t = await cargar();
        expect(t.modo.value).toBe('claro');

        const original = Storage.prototype.setItem;
        Storage.prototype.setItem = () => { throw new Error('bloqueado'); };
        t = await cargar();
        expect(() => t.fijar('oscuro')).not.toThrow();
        expect(t.modo.value).toBe('oscuro');
        Storage.prototype.setItem = original;
    });

    it('las pantallas heredadas fuerzan el modo claro sin perder la preferencia', async () => {
        const t = await cargar();
        t.fijar('oscuro');
        t.forzarClaro(true);
        expect(t.esOscuro.value).toBe(false);
        expect(t.modo.value).toBe('oscuro');
        expect(t.forzadoClaro.value).toBe(true);
        expect(document.documentElement.classList.contains('dark')).toBe(false);
        expect(localStorage.getItem('kikiitick_tema')).toBe('oscuro');

        t.forzarClaro(false);
        expect(t.esOscuro.value).toBe(true);
        expect(document.documentElement.classList.contains('dark')).toBe(true);
    });

    it('alternar mientras está forzado en claro no cambia nada visible ni la preferencia guardada', async () => {
        const t = await cargar();
        t.forzarClaro(true);
        t.alternar();
        expect(document.documentElement.classList.contains('dark')).toBe(false);
        expect(t.modo.value).toBe('claro');
    });

    it('rechaza modos desconocidos', async () => {
        const t = await cargar();
        t.fijar('neon');
        expect(t.modo.value).toBe('claro');
    });
});
