import { createApp } from 'vue';
import './bootstrap';
import App from './App.vue'; // 👈 Importamos App.vue en vez de MainLayout
import router from './router';
import { esApp } from './composables/useDispositivo';
import '../css/app.css';
// La app Android fuerza la interfaz móvil (variante CSS «escritorio»).
document.documentElement.classList.toggle('app-android', esApp());
// Creamos un componente raíz mínimo que renderice la ruta activa
createApp(App)
    .use(router)
    .mount('#app');