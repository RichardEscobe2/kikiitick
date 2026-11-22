import { computed, ref } from 'vue';

/**
 * Estado y acciones de «Zonas y tarifas» de un evento (O-05): la configuración del servidor es la única fuente;
 * cobertura y mapa fila→zona son derivados (`computed`) y cada acción recarga tras guardar, así que la pantalla siempre
 * refleja el estado real.
 */
export function useConfiguracionZonas(api, eventoId) {
    const base = `/api/organizador/eventos/${eventoId}`;
    const cfg = ref(null);
    const cargando = ref(true);
    const trabajando = ref(false);
    const error = ref('');
    const errores = ref({});
    const aviso = ref('');   // texto para el aria-live («Fila F pasó de Platea a VIP»)

    const zonas = computed(() => cfg.value?.zonas ?? []);
    const zonaPorId = computed(() => new Map(zonas.value.map((z) => [z.id, z])));

    /** Filas (A, B, C…) con sus butacas y la zona que tienen: una, ninguna (`null`) o varias (`mixta`). */
    const filas = computed(() => {
        const m = new Map();
        for (const c of cfg.value?.celdas ?? []) {
            if (c.tipo !== 'asiento') continue;
            const f = m.get(c.rotulo_fila) ?? { rotulo: c.rotulo_fila, butacas: 0, pendientes: 0, zonas: new Set() };
            f.butacas++;
            if (c.zona_evento_id) f.zonas.add(c.zona_evento_id); else f.pendientes++;
            m.set(c.rotulo_fila, f);
        }

        return [...m.values()].map((f) => ({ rotulo: f.rotulo, butacas: f.butacas, pendientes: f.pendientes, zonaId: f.zonas.size === 1 && !f.pendientes ? [...f.zonas][0] : null, mixta: f.zonas.size > 1 || (f.zonas.size === 1 && f.pendientes > 0) }));
    });

    const cobertura = computed(() => {
        const total = filas.value.reduce((a, f) => a + f.butacas, 0);
        const pendientes = filas.value.reduce((a, f) => a + f.pendientes, 0);

        return { total, pendientes, asignadas: total - pendientes, completa: total > 0 && pendientes === 0 };
    });

    const cargar = async () => { cfg.value = await api.get(`${base}/configuracion`, { silencioso: true }); };

    const accion = async (fn, ok = '') => {
        error.value = '';
        errores.value = {};
        trabajando.value = true;
        try {
            await fn();
            await cargar();
            if (ok) aviso.value = ok;

            return true;
        } catch (e) {
            error.value = e.message;
            errores.value = e.errores ?? {};

            return false;
        } finally {
            trabajando.value = false;
        }
    };

    const iniciar = async () => {
        try { await cargar(); } catch (e) { error.value = e.message; } finally { cargando.value = false; }
    };

    const cuerpoZona = (d) => ({
        nombre: d.nombre.trim(), color: d.color, precio_base: Number(d.precio_base), orden: d.orden,
        comision_unitaria: d.comision_unitaria === '' || d.comision_unitaria === null || d.comision_unitaria === undefined ? undefined : Number(d.comision_unitaria),
    });
    const crear = (d) => accion(() => api.post(`${base}/zonas`, cuerpoZona(d), { silencioso: true }), 'Zona creada.');
    const actualizar = (id, d) => accion(() => api.put(`/api/organizador/zonas-evento/${id}`, { ...cuerpoZona(d), comision_unitaria: d.comision_unitaria === '' ? 0 : Number(d.comision_unitaria ?? 0) }, { silencioso: true }), 'Zona actualizada.');
    const eliminar = (z) => accion(() => api.del(`/api/organizador/zonas-evento/${z.id}`, { silencioso: true }), `Zona «${z.nombre}» eliminada.`);

    /** Pinta una fila con la zona activa (reasigna si ya tenía otra) y lo comunica. */
    const asignarFila = (rotulo, zonaId) => {
        const fila = filas.value.find((f) => f.rotulo === rotulo);
        const antes = fila?.zonaId ? zonaPorId.value.get(fila.zonaId)?.nombre : null;
        const destino = zonaPorId.value.get(zonaId)?.nombre ?? '';

        return accion(
            () => api.put(`${base}/zonas/asignacion`, { asignaciones: [{ zona_evento_id: zonaId, filas: [rotulo] }] }, { silencioso: true }),
            antes && antes !== destino ? `Fila ${rotulo} pasó de ${antes} a ${destino}.` : `Fila ${rotulo} asignada a ${destino}.`,
        );
    };
    const quitarFila = (rotulo) => accion(() => api.put(`${base}/zonas/asignacion`, { asignaciones: [{ zona_evento_id: null, filas: [rotulo] }] }, { silencioso: true }), `Fila ${rotulo} quedó pendiente por asignar.`);
    const asignarPendientes = (zonaId) => {
        const rotulos = filas.value.filter((f) => f.pendientes > 0).map((f) => f.rotulo);
        if (!rotulos.length) return Promise.resolve(true);

        return accion(() => api.put(`${base}/zonas/asignacion`, { asignaciones: [{ zona_evento_id: zonaId, filas: rotulos }] }, { silencioso: true }), `${rotulos.length === 1 ? 'La fila pendiente se asignó' : 'Las filas pendientes se asignaron'} a ${zonaPorId.value.get(zonaId)?.nombre}.`);
    };

    return { cfg, cargando, trabajando, error, errores, aviso, zonas, filas, cobertura, iniciar, crear, actualizar, eliminar, asignarFila, quitarFila, asignarPendientes };
}
