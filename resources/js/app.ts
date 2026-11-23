import { createApp, h } from 'vue'
import { createInertiaApp } from '@inertiajs/vue3'
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers'
import axios from 'axios'

// Set axios defaults for Laravel CSRF
axios.defaults.withCredentials = true
const token = document.head.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null
if (token) {
  axios.defaults.headers.common['X-CSRF-TOKEN'] = token.content
}

createInertiaApp({
  title: (title) => `${title} – GMF Competency Matrix`,
  resolve: (name) =>
    resolvePageComponent(
      `./Pages/${name}.vue`,
      import.meta.glob('./Pages/**/*.vue')
    ),
  setup({ el, App, props, plugin }) {
    createApp({ render: () => h(App, props) })
      .use(plugin)
      .mount(el)
  },
  progress: {
    color: '#1E3A5F',
    showSpinner: true,
  },
})
