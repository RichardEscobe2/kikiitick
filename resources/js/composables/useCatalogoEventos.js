import { computed, ref, watch } from 'vue';

const LIMITES_FECHA = { hoy: 1, semana: 7, mes: 30 };

/**
 * Cartelera pública: carga de eventos y catálogo, filtros (texto, fecha, ciudad, categoría) y las listas
 * derivadas que pinta el Home (destacado, destacados y próximos). Es lógica pura sobre lo que entrega la API:
 * no inventa disponibilidad ni precios.
 *
 * @param {{ get: Function }} api   cliente de `useApi`
 * @param {{ ciudad?: import('vue').Ref<string> }} [opciones]   ref externa para compartir la ciudad elegida
 */
export function useCatalogoEventos(api, opciones = {}) {
  const eventos = ref([]);
  const categorias = ref([]); // catálogo oficial: GET /api/catalogos
  const cargando = ref(true);
  const error = ref('');

  const busqueda = ref('');
  const categoria = ref('');
  const fecha = ref('');
  const ciudad = opciones.ciudad ?? ref('');
  const mostrarTodos = ref(false);
  // Cambiar cualquier filtro devuelve la cartelera al resumen: «Ver menos» no tiene sentido sobre otra lista.
  watch([busqueda, categoria, fecha, ciudad], () => { mostrarTodos.value = false; });

  async function cargar() {
    cargando.value = true;
    error.value = '';
    try {
      eventos.value = (await api.get('/api/eventos', { silencioso: true })) || [];
    } catch {
      error.value = 'No se pudieron cargar los eventos. Intenta recargar la página.';
    } finally {
      cargando.value = false;
    }
    try {
      categorias.value = (await api.get('/api/catalogos', { silencioso: true })).categorias ?? [];
    } catch {
      categorias.value = []; // sin catálogo se usan las categorías que traen los propios eventos
    }
  }

  const etiquetaDe = (valor) => categorias.value.find((c) => c.valor === valor)?.etiqueta ?? valor;

  // Categorías del catálogo oficial que tienen al menos un evento, en el orden del catálogo.
  const categoriasDisponibles = computed(() => {
    const presentes = new Set(eventos.value.map((e) => e.categoria).filter(Boolean));
    const delCatalogo = categorias.value.filter((c) => presentes.has(c.valor));
    const sinCatalogo = [...presentes].filter((v) => !categorias.value.some((c) => c.valor === v)).map((v) => ({ valor: v, etiqueta: v }));

    return [...delCatalogo, ...sinCatalogo];
  });

  // Solo ciudades con eventos activos (no una lista fija).
  const ciudadesDisponibles = computed(() => [...new Set(eventos.value.map((e) => e.teatro_ciudad).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'es')));

  const dentroDelRango = (fechaHora) => {
    if (!fecha.value) return true;
    const f = new Date(fechaHora);
    const ahora = new Date();
    const tope = new Date(ahora);
    tope.setDate(tope.getDate() + (LIMITES_FECHA[fecha.value] ?? Infinity));

    return f >= ahora && f <= tope;
  };

  const filtrados = computed(() => {
    const q = busqueda.value.toLowerCase().trim();

    return eventos.value.filter((e) => {
      const coincideTexto = !q || [e.titulo, e.subtitulo, e.descripcion, e.teatro_nombre, e.teatro_ciudad].some((t) => t?.toLowerCase().includes(q));

      return coincideTexto
        && (!categoria.value || e.categoria === categoria.value)
        && (!ciudad.value || e.teatro_ciudad === ciudad.value)
        && dentroDelRango(e.fecha_hora);
    });
  });

  /** Fracción vendida o apartada (0–1); 0 si el evento no informa aforo. */
  const ocupacion = (e) => (e.butacas_totales > 0 ? 1 - e.butacas_disponibles / e.butacas_totales : 0);

  // Regla determinista (sin columna «destacado»): con imagen y precio, el de mayor ocupación; empate → el más próximo.
  const destacado = computed(() => {
    const candidatos = filtrados.value.filter((e) => e.precio_desde && e.imagen_url);

    return [...candidatos].sort((a, b) => ocupacion(b) - ocupacion(a) || new Date(a.fecha_hora) - new Date(b.fecha_hora))[0] ?? null;
  });

  // «Eventos destacados»: los siguientes por ocupación (o todos si se pide la cartelera completa).
  const resto = computed(() => filtrados.value.filter((e) => e.id !== destacado.value?.id));
  const destacados = computed(() => {
    const porOcupacion = [...resto.value].sort((a, b) => ocupacion(b) - ocupacion(a) || new Date(a.fecha_hora) - new Date(b.fecha_hora));

    return mostrarTodos.value ? resto.value : porOcupacion.slice(0, 3);
  });
  // «Próximos eventos»: el resto, por fecha; vacío si «Ver toda la cartelera» ya los mostró arriba.
  const proximos = computed(() => (mostrarTodos.value ? [] : resto.value.filter((e) => !destacados.value.includes(e))));

  /** ¿Hay más eventos que los del resumen? (destacado + 3 destacados). */
  const hayMas = computed(() => filtrados.value.length > 4);
  /** «Ver toda la cartelera» ↔ «Ver menos». */
  const alternarCartelera = () => { mostrarTodos.value = !mostrarTodos.value; };

  function limpiarFiltros() {
    busqueda.value = '';
    categoria.value = '';
    fecha.value = '';
    ciudad.value = '';
    mostrarTodos.value = false;
  }

  return {
    eventos, cargando, error, cargar, etiquetaDe,
    busqueda, categoria, fecha, ciudad, mostrarTodos, hayMas, alternarCartelera,
    categoriasDisponibles, ciudadesDisponibles, filtrados, destacado, destacados, proximos, limpiarFiltros,
  };
}
