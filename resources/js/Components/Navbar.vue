<template>
  <header class="bg-surface/90 backdrop-blur border-b border-line/70 sticky top-0 z-40">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

      <!-- ============ DESKTOP (md+) ============ -->
      <div class="hidden md:flex items-center gap-6 h-16">
        <router-link to="/" class="flex items-center gap-2 shrink-0" aria-label="KikiiTick, inicio">
          <span class="w-8 h-8 rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white flex items-center justify-center text-base shadow-sm" aria-hidden="true">🎟</span>
          <span class="text-xl font-black tracking-tight text-ink-900">Kikii<span class="text-brand-text">Tick</span></span>
        </router-link>

        <!-- Buscador global -->
        <form @submit.prevent="buscar" role="search" class="flex-1 max-w-xl relative">
          <svg class="w-4 h-4 text-ink-muted absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
          <input v-model="busqueda" type="search" aria-label="Buscar eventos" placeholder="Buscar artistas, eventos o recintos"
            class="w-full pl-10 pr-4 py-2 bg-surface-low hover:bg-surface-low/70 border border-transparent focus:bg-surface focus:border-brand rounded-full text-sm placeholder:text-ink-muted transition-colors" />
        </form>

        <nav class="flex items-center gap-1 text-sm font-semibold ml-auto" aria-label="Principal">
          <router-link to="/" class="px-3 py-2 rounded-lg transition-colors"
            :class="$route.name === 'Home' ? 'text-brand-text bg-brand-soft' : 'text-ink-muted hover:text-ink hover:bg-surface-low'">Explorar</router-link>
          <router-link v-for="e in enlacesRol" :key="e.to" :to="e.to" class="px-3 py-2 rounded-lg transition-colors whitespace-nowrap"
            :class="$route.path === e.to ? 'text-brand-text bg-brand-soft' : 'text-ink-muted hover:text-ink hover:bg-surface-low'">{{ e.t }}</router-link>
          <button v-if="isAuthenticated && userRole === 'cliente'" type="button" @click="abrirSolicitudModal" class="px-3 py-2 rounded-lg text-ink-muted hover:text-ink hover:bg-surface-low cursor-pointer">Organizar</button>
          <router-link v-if="!isAuthenticated" to="/registro-organizador" class="px-3 py-2 rounded-lg text-ink-muted hover:text-ink hover:bg-surface-low">Organizar</router-link>
        </nav>

        <!-- Sin sesión: par Iniciar Sesión / Crear Cuenta -->
        <div v-if="!isAuthenticated" class="flex items-center gap-2 shrink-0">
          <router-link to="/login" class="btn-ghost px-4 py-2 text-sm rounded-full">Iniciar sesión</router-link>
          <router-link to="/registro" class="btn-primary px-4 py-2 text-sm rounded-full">Crear cuenta</router-link>
        </div>

        <!-- Con sesión: menú de perfil -->
        <div v-else class="relative shrink-0">
          <button
            @click="menuAbierto = !menuAbierto"
            aria-label="Menú de perfil" :aria-expanded="menuAbierto" aria-haspopup="menu"
            class="w-9 h-9 rounded-full bg-brand-soft text-brand-text font-bold flex items-center justify-center hover:bg-indigo-200 transition-colors cursor-pointer"
          >
            {{ inicialUsuario }}
          </button>

          <div
            v-if="menuAbierto"
            class="absolute right-0 mt-2 w-56 bg-surface text-ink rounded-xl shadow-xl border border-line/50 z-50 overflow-hidden"
          >
            <div class="p-3 border-b bg-surface-low flex items-center space-x-3">
              <div class="w-8 h-8 rounded-full bg-brand-soft text-brand-text flex items-center justify-center font-bold">
                {{ inicialUsuario }}
              </div>
              <div class="truncate">
                <p class="text-sm font-semibold truncate">{{ user?.nombre || 'Usuario' }}</p>
                <p class="text-xs text-ink-muted capitalize">{{ user?.rol }}</p>
              </div>
            </div>

            <div v-if="isVendedor" class="py-2">
              <div class="px-4 py-2 text-xs text-ink-muted">
                <p class="font-semibold text-ink">🏧 Cajero: {{ user?.nombre }}</p>
                <p>Caja: {{ user?.taquilla?.nombre || 'Sin asignar' }}</p>
              </div>
              <button @click="handleLogout" class="w-full text-left px-4 py-2 text-sm text-danger dark:text-rose-300 hover:bg-danger-soft border-t mt-1 transition font-medium cursor-pointer">
                🚪 Cerrar Sesión
              </button>
            </div>

            <div v-else class="py-2">
              <router-link to="/perfil" @click="menuAbierto = false" class="block px-4 py-2 text-sm hover:bg-brand-soft hover:text-brand-text transition">
                👤 Mi Perfil
              </router-link>
              <router-link to="/mis-boletos" @click="menuAbierto = false" class="block px-4 py-2 text-sm hover:bg-brand-soft hover:text-brand-text transition">
                🎫 Mis Boletos
              </router-link>
              <router-link
                v-if="userRole === 'admin'"
                to="/admin/solicitudes"
                @click="menuAbierto = false"
                class="block px-4 py-2 text-sm hover:bg-brand-soft hover:text-brand-text transition font-medium text-brand-text"
              >
                ⚙️ Panel de Administración
              </router-link>
              <router-link
                v-if="userRole === 'organizador'"
                to="/organizador/recintos"
                @click="menuAbierto = false"
                class="block px-4 py-2 text-sm hover:bg-brand-soft hover:text-brand-text transition font-medium text-brand-text"
              >
                🎪 Panel Organizador
              </router-link>
              <router-link
                v-if="['organizador', 'admin'].includes(userRole)"
                to="/organizador/dashboard"
                @click="menuAbierto = false"
                class="block px-4 py-2 text-sm hover:bg-brand-soft hover:text-brand-text transition font-medium text-brand-text"
              >
                📊 Dashboard de ventas
              </router-link>
              <router-link
                v-if="['acceso', 'organizador', 'admin'].includes(userRole)"
                to="/puerta"
                @click="menuAbierto = false"
                class="block px-4 py-2 text-sm hover:bg-brand-soft hover:text-brand-text transition font-medium text-brand-text"
              >
                🚪 Control de acceso
              </router-link>
              <router-link
                v-if="['organizador', 'admin'].includes(userRole)"
                to="/pos"
                @click="menuAbierto = false"
                class="block px-4 py-2 text-sm hover:bg-brand-soft hover:text-brand-text transition font-medium text-cta dark:text-emerald-300"
              >
                🏧 Taquilla (POS)
              </router-link>
              <button @click="handleLogout" class="w-full text-left px-4 py-2 text-sm text-danger dark:text-rose-300 hover:bg-danger-soft border-t mt-1 transition font-medium cursor-pointer">
                🚪 Cerrar Sesión
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- ============ MOBILE (<md): header simplificado ============ -->
      <!-- md:hidden es lo que evita que este bloque se apile encima del
           desktop (bug real detectado: se había perdido al reescribir este
           div a grid en la iteración anterior — sin esta clase, ambos
           bloques se mostraban a la vez desde 640px en adelante).
           Grid de 3 columnas (no flex justify-between) para que el logo quede
           realmente centrado aunque la columna derecha esté vacía — ver
           tailwind-best-practices sobre alineación de íconos: un flex con solo
           2 elementos habría empujado el logo hacia la derecha en vez de
           centrarlo. -->
      <div class="md:hidden grid grid-cols-3 items-center h-14">
        <div class="relative justify-self-start">
          <!-- Hamburguesa: abre un dropdown con los enlaces que en desktop
               viven en la barra de navegación (Organizar) — el header móvil
               no tiene espacio para mostrarlos sueltos. -->
          <button
            type="button"
            @click="menuMovilAbierto = !menuMovilAbierto"
            class="p-2 -ml-2 text-ink cursor-pointer"
            title="Menú"
          >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
          </button>

          <div
            v-if="menuMovilAbierto"
            class="absolute left-0 mt-2 w-48 bg-surface text-ink rounded-xl shadow-xl border border-line/50 z-50 overflow-hidden py-2"
          >
            <router-link
              v-if="enlaceOrganizar"
              :to="enlaceOrganizar"
              @click="menuMovilAbierto = false"
              class="block px-4 py-2 text-sm hover:bg-brand-soft hover:text-brand-text transition"
            >
              Organizar
            </router-link>
            <button
              v-else
              type="button"
              @click="handleOrganizarMovil"
              class="block w-full text-left px-4 py-2 text-sm hover:bg-brand-soft hover:text-brand-text transition cursor-pointer"
            >
              Organizar
            </button>
          </div>
        </div>

        <router-link to="/" class="justify-self-center text-lg font-black tracking-tight text-ink-900">Kikii<span class="text-brand-text">Tick</span></router-link>

        <!-- Con sesión: acceso directo a Perfil. Sin sesión: navega a la
             vista completa de Login (no abre el modal) — regla explícita de
             la iteración anterior: en mobile, cualquier acción de login lleva
             a /login, el modal queda reservado para flujos de perfil. -->
        <router-link v-if="isAuthenticated" to="/perfil" class="justify-self-end inline-flex p-2 -mr-2 text-ink" title="Mi perfil">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
          </svg>
        </router-link>
        <router-link v-else to="/login" class="justify-self-end inline-flex p-2 -mr-2 text-ink" title="Iniciar sesión">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
          </svg>
        </router-link>
      </div>

      <form @submit.prevent="buscar" role="search" class="md:hidden pb-3 relative">
        <svg class="w-4 h-4 text-ink-muted absolute left-3.5 top-[calc(50%-6px)] -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
        <input v-model="busqueda" type="search" aria-label="Buscar eventos" placeholder="Buscar eventos o recintos"
          class="w-full pl-10 pr-4 py-2 bg-surface-low border border-transparent focus:bg-surface focus:border-brand rounded-full text-sm placeholder:text-ink-muted" />
      </form>

    </div>
  </header>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuth } from '../composables/useAuth';
import { useSolicitudOrganizadorModal } from '../composables/useSolicitudOrganizadorModal';

const { user, isAuthenticated, userRole, isVendedor, logout } = useAuth();
const { abrirSolicitudModal } = useSolicitudOrganizadorModal();
const route = useRoute();
const router = useRouter();
const menuAbierto = ref(false);
const busqueda = ref(String(route.query.q || ''));
watch(() => route.query.q, (q) => { busqueda.value = String(q || ''); });
// El buscador global lleva al catálogo con ?q= (Home filtra con ese valor).
const buscar = () => {
  const q = busqueda.value.trim();
  router.push({ name: 'Home', query: q ? { q } : {} });
};
// Navegación por rol: solo se muestra lo que el rol realmente puede usar.
const enlacesRol = computed(() => {
  const r = userRole.value;
  const l = [];
  if (!isAuthenticated.value) return l;
  if (r === 'cliente' || r === 'organizador' || r === 'admin') l.push({ to: '/mis-boletos', t: 'Mis boletos' });
  if (r === 'organizador') l.push({ to: '/organizador/recintos', t: 'Panel organizador' });
  if (r === 'organizador' || r === 'admin') l.push({ to: '/organizador/dashboard', t: 'Ventas' });
  if (r === 'vendedor' || r === 'organizador' || r === 'admin') l.push({ to: '/pos', t: 'Taquilla POS' });
  // R-02: la puerta la atiende el personal de acceso; el cajero (vendedor) solo vende.
  if (r === 'acceso' || r === 'organizador' || r === 'admin') l.push({ to: '/puerta', t: 'Control de acceso' });
  if (r === 'admin') l.push({ to: '/admin/solicitudes', t: 'Administración' });
  return l;
});
const menuMovilAbierto = ref(false);

const inicialUsuario = computed(() => (user.value?.nombre || 'U').trim().charAt(0).toUpperCase());

// "Organizar" depende de la sesión y el rol — nunca debe ser un enlace muerto:
// - Invitado: formulario público de registro de organizador (crea cuenta + Teatro).
// - organizador aprobado / admin: directo a su panel real (no hay rutas
//   /organizador/dashboard ni /admin/dashboard en este proyecto — son
//   /organizador y /admin/usuarios).
// - cliente (y cualquier otro rol autenticado, ej. vendedor): null → no navega,
//   abre el modal de solicitud (botón desktop llama abrirSolicitudModal
//   directo; mobile pasa por handleOrganizarMovil para cerrar el dropdown antes).
//   Antes de este fix, cualquier usuario autenticado no-organizador caía en
//   '/registro-organizador', que tiene meta:{guestOnly:true} — el guard del
//   router lo rebotaba a Home en silencio.
const enlaceOrganizar = computed(() => {
  if (!isAuthenticated.value) return '/registro-organizador';
  if (userRole.value === 'organizador') return '/organizador';
  if (userRole.value === 'admin') return '/admin/usuarios';
  return null;
});

const handleOrganizarMovil = () => {
  menuMovilAbierto.value = false;
  abrirSolicitudModal();
};

const handleLogout = () => {
  menuAbierto.value = false;
  logout();
};
</script>
