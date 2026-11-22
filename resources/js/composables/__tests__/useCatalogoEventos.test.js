import { beforeEach, describe, expect, it, vi } from 'vitest';
import { useCatalogoEventos } from '../useCatalogoEventos';

const ev = (id, extra = {}) => ({ id, titulo: `E${id}`, categoria: 'Teatro', teatro_nombre: 'Foro', teatro_ciudad: 'CDMX', fecha_hora: `2031-01-${String(id).padStart(2, '0')}T20:00:00`, precio_desde: 100, imagen_url: 'x.jpg', butacas_totales: 10, butacas_disponibles: 10, ...extra });
const api = { get: vi.fn() };

async function cargado(eventos, route = { query: {} }) {
    api.get.mockImplementation(async (url) => (url === '/api/catalogos' ? { categorias: [{ valor: 'Teatro', etiqueta: 'Teatro' }] } : eventos));
    const c = useCatalogoEventos(api, route);
    await c.cargar();

    return c;
}

describe('useCatalogoEventos', () => {
    beforeEach(() => api.get.mockReset());

    it('destaca el evento más ocupado y, a igual ocupación, el más próximo', async () => {
        const c = await cargado([ev(3), ev(2, { butacas_disponibles: 2 }), ev(1)]);
        expect(c.destacado.value.id).toBe(2);
        const d = await cargado([ev(3), ev(1)]);
        expect(d.destacado.value.id).toBe(1);
    });

    it('el destacado exige imagen y precio', async () => {
        const c = await cargado([ev(1, { imagen_url: null }), ev(2, { precio_desde: null })]);
        expect(c.destacado.value).toBeNull();
    });

    it('reparte el resto entre destacados (3) y próximos, sin repetir', async () => {
        const c = await cargado([1, 2, 3, 4, 5, 6].map((n) => ev(n)));
        const ids = [c.destacado.value, ...c.destacados.value, ...c.proximos.value].map((e) => e.id);
        expect(ids).toHaveLength(6);
        expect(new Set(ids).size).toBe(6);
        expect(c.destacados.value).toHaveLength(3);
    });

    it('filtra por texto (título, subtítulo, recinto o ciudad), ciudad y fecha', async () => {
        const c = await cargado([ev(1, { subtitulo: 'Gira mundial' }), ev(2, { teatro_ciudad: 'Puebla', teatro_nombre: 'Teatro Principal' })]);
        c.busqueda.value = 'gira';
        expect(c.filtrados.value.map((e) => e.id)).toEqual([1]);
        c.busqueda.value = 'puebla';
        expect(c.filtrados.value.map((e) => e.id)).toEqual([2]);
        c.limpiarFiltros();
        c.ciudad.value = 'Puebla';
        expect(c.filtrados.value.map((e) => e.id)).toEqual([2]);
        c.limpiarFiltros();
        c.fecha.value = 'hoy';
        expect(c.filtrados.value).toEqual([]);
    });

    it('las ciudades salen solo de eventos existentes y ordenadas', async () => {
        const c = await cargado([ev(1, { teatro_ciudad: 'Texcoco' }), ev(2, { teatro_ciudad: 'CDMX' }), ev(3, { teatro_ciudad: null })]);
        expect(c.ciudadesDisponibles.value).toEqual(['CDMX', 'Texcoco']);
    });

    it('ya no depende de la ruta: la búsqueda empieza vacía (el buscador vive en el Hero)', async () => {
        const c = await cargado([ev(1)]);
        expect(c.busqueda.value).toBe('');
    });

    it('alternarCartelera expande y contrae; hayMas solo con más de 4 eventos', async () => {
        const c = await cargado([1, 2, 3, 4, 5, 6].map((n) => ev(n)));
        expect(c.hayMas.value).toBe(true);
        expect(c.mostrarTodos.value).toBe(false);
        c.alternarCartelera();
        expect(c.mostrarTodos.value).toBe(true);
        expect(c.proximos.value).toHaveLength(0);
        c.alternarCartelera();
        expect(c.mostrarTodos.value).toBe(false);
        expect(c.destacados.value).toHaveLength(3);

        const pocos = await cargado([1, 2, 3, 4].map((n) => ev(n)));
        expect(pocos.hayMas.value).toBe(false);
    });

    it('cambiar cualquier filtro contrae la cartelera', async () => {
        const c = await cargado([1, 2, 3, 4, 5, 6].map((n) => ev(n)));
        for (const [campo, valor] of [['categoria', 'Teatro'], ['ciudad', 'CDMX'], ['fecha', 'mes'], ['busqueda', 'E']]) {
            c.mostrarTodos.value = true;
            c[campo].value = valor;
            await Promise.resolve();
            expect(c.mostrarTodos.value, campo).toBe(false);
        }
    });

    it('un fallo de la API deja el mensaje de error y la lista vacía', async () => {
        const falla = { get: vi.fn(async () => { throw new Error('x'); }) };
        const c = useCatalogoEventos(falla, { query: {} });
        await c.cargar();
        expect(c.error.value).toMatch(/no se pudieron cargar/i);
        expect(c.cargando.value).toBe(false);
        expect(c.filtrados.value).toEqual([]);
    });
});
